<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ExtractInvoiceOcrJob;
use App\Models\Invoice;
use App\Models\Station;
use App\Models\User;
use App\Services\InvoiceKeywordExtractor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Invoice::with('station:id,name,email')->latest();

        if (! $this->isPrivileged($request)) {
            $query->where('station_id', $this->resolveStationId($request));
        } elseif ($request->filled('station_id')) {
            $query->where('station_id', (int) $request->station_id);
        }

        if ($request->filled('input_type') && in_array($request->input_type, ['image', 'text'], true)) {
            $query->where('input_type', $request->input_type);
        }

        if ($request->filled('payment_status') && in_array($request->payment_status, ['pending', 'paid'], true)) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('invoice_number', 'like', $term)
                  ->orWhere('text_content', 'like', $term)
                  ->orWhere('ocr_text', 'like', $term)
                  ->orWhere('extracted_keywords', 'like', $term)
                  ->orWhere('original_filename', 'like', $term);
            });
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request, InvoiceKeywordExtractor $extractor): JsonResponse
    {
        $stationId = $this->resolveStationId($request);

        $validated = $request->validate([
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'input_type'     => ['required', 'in:image,text'],
            'text_content'   => ['required_if:input_type,text', 'nullable', 'string', 'max:50000'],
            'invoice_image'  => [
                'required_if:input_type,image',
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,pdf',
                'max:10240',
            ],
        ]);

        $fileData = [
            'file_path'          => null,
            'original_filename'  => null,
            'mime_type'          => null,
            'file_size'          => null,
            'ocr_status'         => 'not_applicable',
            'extracted_keywords' => null,
        ];

        if ($validated['input_type'] === 'image' && $request->hasFile('invoice_image')) {
            $file = $request->file('invoice_image');
            $path = $file->store("invoices/station-{$stationId}", 'local');

            $fileData = [
                'file_path'          => $path,
                'original_filename'  => $file->getClientOriginalName(),
                'mime_type'          => $file->getClientMimeType(),
                'file_size'          => $file->getSize(),
                'ocr_status'         => 'pending',
                'extracted_keywords' => null,
            ];
        } else {
            $fileData['extracted_keywords'] = $extractor->extract($validated['text_content'] ?? '');
        }

        $resolvedInvoiceNumber = trim((string) ($validated['invoice_number'] ?? ''));
        if ($resolvedInvoiceNumber === '' && ! empty($fileData['extracted_keywords']['invoice_number'])) {
            $resolvedInvoiceNumber = $fileData['extracted_keywords']['invoice_number'];
        }

        $invoice = Invoice::create([
            'station_id'     => $stationId,
            'invoice_number' => $resolvedInvoiceNumber !== '' ? $resolvedInvoiceNumber : null,
            'input_type'     => $validated['input_type'],
            'text_content'   => $validated['input_type'] === 'text' ? $validated['text_content'] : null,
            'payment_status' => 'pending',
            ...$fileData,
        ]);

        if ($invoice->input_type === 'image') {
            ExtractInvoiceOcrJob::dispatch($invoice);
        }

        return response()->json([
            'message' => 'Invoice stored successfully.',
            'data'    => $invoice->load('station:id,name,email'),
        ], 201);
    }

    public function markAsPaid(Request $request): JsonResponse
    {
        abort_unless($this->isPrivileged($request), 403, 'Only administrators can mark invoices as paid.');

        $validated = $request->validate([
            'invoice_ids'     => ['required', 'array', 'min:1'],
            'invoice_ids.*'   => ['integer', 'exists:invoices,id'],
            'payment_message' => ['required', 'string', 'max:5000'],
        ]);

        $updatedCount = Invoice::whereIn('id', $validated['invoice_ids'])
            ->update([
                'payment_status'  => 'paid',
                'payment_message' => trim($validated['payment_message']),
                'paid_at'         => now(),
                'paid_by'         => $request->user()?->id,
            ]);

        return response()->json([
            'message' => "{$updatedCount} invoice(s) marked as paid.",
            'updated' => $updatedCount,
        ]);
    }

    public function file(Request $request, string $invoice): BinaryFileResponse
    {
        $model = $this->resolveInvoice($invoice, includeTrashed: false);
        abort_if(! $model, 404, 'Invoice not found.');

        if (! $this->isPrivileged($request)) {
            abort_unless((int) $model->station_id === $this->resolveStationId($request), 403);
        }

        abort_unless($model->file_path && Storage::disk('local')->exists($model->file_path), 404);

        $filename = addslashes($model->original_filename ?? basename($model->file_path));

        return response()->file(
            Storage::disk('local')->path($model->file_path),
            [
                'Content-Type'        => $model->mime_type ?? 'application/octet-stream',
                'Content-Disposition' => "inline; filename=\"{$filename}\"",
            ]
        );
    }

    public function destroy(Request $request, string $invoice): JsonResponse
    {
        $forceDelete = $request->boolean('force') && $this->isPrivileged($request);
        $model = $this->resolveInvoice($invoice, includeTrashed: $forceDelete);
        abort_if(! $model, 404, 'Invoice not found.');

        if (! $this->isPrivileged($request)) {
            abort_unless((int) $model->station_id === $this->resolveStationId($request), 403);
        }

        $filePath = $model->file_path;

        if ($forceDelete) {
            if (method_exists($model, 'forceDelete')) {
                $model->forceDelete();
            } else {
                $model->delete();
            }

            if ($filePath && Storage::disk('local')->exists($filePath)) {
                Storage::disk('local')->delete($filePath);
            }
        } else {
            $model->delete();
        }

        return response()->json([
            'message' => $forceDelete
                ? 'Invoice permanently deleted.'
                : 'Invoice moved to deleted records archive.',
        ]);
    }

    private function resolveInvoice(string $key, bool $includeTrashed = false): ?Invoice
    {
        $query = Invoice::query();
        if ($includeTrashed && method_exists(Invoice::class, 'withTrashed')) {
            $query = $query->withTrashed();
        }

        if (ctype_digit($key)) {
            $byId = (clone $query)->whereKey((int) $key)->first();
            if ($byId) {
                return $byId;
            }
        }

        $instance = new Invoice();
        if (method_exists($instance, 'resolveRouteBinding')) {
            $bound = $instance->resolveRouteBinding($key);
            if ($bound instanceof Invoice) {
                return $bound;
            }
        }

        return null;
    }

    private function isPrivileged(Request $request): bool
    {
        $operator = $request->user();

        return $operator !== null && in_array($operator->role ?? null, ['admin', 'superadmin'], true);
    }

    private function resolveStationId(Request $request): int
    {
        $operator = $request->user();

        $stationId = $operator instanceof User
            ? $operator->current_station_id
            : ($operator instanceof Station ? $operator->id : null);

        abort_unless($stationId, 403, 'No active station assigned to this session.');

        return (int) $stationId;
    }
}