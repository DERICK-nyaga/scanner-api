<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ApplicationStatusMail;
use App\Models\DocumentSignature;
use App\Models\JobApplication;
use App\Support\IdMasker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class JobApplicationAdminController extends Controller
{
    public function index()
    {
        $applications = JobApplication::latest()->paginate(20);

        return view('admin.applications.index', compact('applications'));
    }

    public function show(JobApplication $application)
    {
        $application->loadMissing(['signature', 'receiver', 'reviewer']);

        return view('admin.applications.show', compact('application'));
    }

    /**
     * Admin action: mark as received with reason.
     */
    public function markReceived(Request $request, JobApplication $application)
    {
        $request->validate(['reason' => 'required|string|max:1000']);

        if ($application->status !== 'pending') {
            return back()->with('error', 'This application has already been processed.');
        }

        $application->update([
            'status'       => 'received',
            'admin_reason' => $request->reason,
            'received_by'  => Auth::id(),
            'received_at'  => now(),
        ]);

        Mail::to($application->email)->send(new ApplicationStatusMail($application));

        return back()->with('success', 'Application marked as received and applicant notified.');
    }

    /**
     * Superadmin action: mark as received / approved / rejected with reason.
     */
    public function review(Request $request, JobApplication $application)
    {
        $actor = Auth::user();
        if (!$actor || $actor->role !== 'superadmin') {
            abort(403, 'Only a superadmin can perform final application review.');
        }

        $validated = $request->validate([
            'status'       => 'required|in:received,approved,rejected',
            'reason'       => 'required|string|max:1000',
            'signer_name'  => 'nullable|string|max:120',
            'signer_title' => 'nullable|string|max:120',
            'signer_style' => 'nullable|in:scribble,hash_scramble,stamp_image',
        ]);

        if ($application->status === 'pending' && $validated['status'] !== 'received') {
            return back()->withErrors(['status' => 'Application must be marked as received first.']);
        }

        if ($application->status === 'approved' && $validated['status'] === 'approved') {
            return back()->with('error', 'This application is already approved and its acceptance letter has been issued.');
        }

        if ($validated['status'] === 'approved') {
            $this->assertPdfRendererAvailable();
        }

        $signerMeta = [
            'signer_name'  => trim((string) ($validated['signer_name'] ?? '')) ?: (Auth::user()?->name ?? 'Authorized Signatory'),
            'signer_title' => trim((string) ($validated['signer_title'] ?? '')) ?: 'Management',
            'signer_style' => $validated['signer_style'] ?? 'scribble',
        ];

        $pdfPath = null;

        DB::transaction(function () use ($validated, $application, $signerMeta, &$pdfPath): void {
            $application->update([
                'status'       => $validated['status'],
                'admin_reason' => $validated['reason'],
                'reviewed_by'  => Auth::id(),
                'reviewed_at'  => now(),
            ]);

            if ($validated['status'] === 'approved') {
                $pdfPath = $this->generateAcceptanceLetter($application, $signerMeta);
                $application->update(['acceptance_letter_path' => $pdfPath]);
            }
        });

        Mail::to($application->email)->send(new ApplicationStatusMail($application, $pdfPath));

        return back()->with('success', "Application marked as {$validated['status']} and applicant notified.");
    }

    /**
     * @param  array{signer_name?: string, signer_title?: string, signer_style?: string}  $signerMeta
     */
    protected function generateAcceptanceLetter(JobApplication $application, array $signerMeta = []): string
    {
        $signatureUid = 'SIG-' . now()->format('Y') . '-' . strtoupper(Str::random(8));
        $maskedSigUid = $this->encodeSignatureToken($application->id, $signatureUid);

        $maskedId = substr($application->id_number, 0, 2) . '****' . substr($application->id_number, -2);
        $verifyUrl = route('documents.verify', ['maskedUid' => $maskedSigUid]);

        $issuedAt = now();
        $expiresAt = $issuedAt->copy()->addYear();

        $signerName = $signerMeta['signer_name'] ?? (Auth::user()?->name ?? 'Authorized Signatory');
        $signerTitle = $signerMeta['signer_title'] ?? 'Management';
        $signerStyle = $signerMeta['signer_style'] ?? 'scribble';

        $normalizedSignerName = mb_strtolower(trim($signerName));
        $normalizedSignerTitle = mb_strtolower(trim($signerTitle));

        $sigMark = strtoupper(substr(hash_hmac(
            'sha256',
            implode('|', [$signatureUid, $normalizedSignerName, $normalizedSignerTitle]),
            (string) config('app.key')
        ), 0, 14));

        $signerHash = hash_hmac(
            'sha256',
            implode('|', [
                $signatureUid,
                $normalizedSignerName,
                $normalizedSignerTitle,
                $issuedAt->toIso8601String(),
            ]),
            (string) config('app.key')
        );

        $sigRecord = DocumentSignature::create([
            'job_application_id'  => $application->id,
            'signature_uid'       => $signatureUid,
            'masked_uid'          => $maskedSigUid,
            'sig_mark'            => $sigMark,
            'document_type'       => 'acceptance_letter',
            'document_hash'       => hash('sha256', $application->application_uid . $application->id_number . $signatureUid),
            'recipient_name'      => $application->full_name,
            'recipient_id_masked' => $maskedId,
            'signed_by'           => Auth::id(),
            'signer_name'         => $signerName,
            'signer_title'        => $signerTitle,
            'signer_style'        => $signerStyle,
            'signer_hash'         => $signerHash,
            'status'              => 'valid',
            'issued_at'           => $issuedAt,
            'expires_at'          => $expiresAt,
        ]);

        $pdfBinary = $this->renderAcceptancePdfBinary([
            'application'  => $application,
            'signature'    => $sigRecord,
            'verifyUrl'    => $verifyUrl,
            'expiresAt'    => $expiresAt,
            'signerName'   => $signerName,
            'signerTitle'  => $signerTitle,
            'signerStyle'  => $signerStyle,
            'sigMark'      => $sigMark,
        ]);

        $path = 'applications/acceptance_letters/' . $application->application_uid . '_acceptance.pdf';
        Storage::disk('local')->put($path, $pdfBinary);

        return $path;
    }

    public function previewLetter(Request $request, JobApplication $application)
    {
        $application->loadMissing('signature');

        $signerName = trim((string) $request->query('signer_name', ''))
            ?: ($application->signature->signer_name ?? Auth::user()?->name ?? 'Authorized Signatory');
        $signerTitle = trim((string) $request->query('signer_title', ''))
            ?: ($application->signature->signer_title ?? 'Management');
        $signerStyle = in_array($request->query('signer_style'), ['scribble', 'hash_scramble', 'stamp_image'], true)
            ? (string) $request->query('signer_style')
            : ($application->signature->signer_style ?? 'scribble');

        $signature = $application->signature ?? (object) [
            'signature_uid' => 'PREVIEW-ONLY',
            'sig_mark'      => null,
            'document_hash' => hash('sha256', 'preview-' . $application->application_uid),
            'signer_name'   => $signerName,
            'signer_title'  => $signerTitle,
            'signer_style'  => $signerStyle,
            'expires_at'    => now()->addYear(),
        ];

        $sigMark = $signature->sig_mark
            ?? strtoupper(substr(hash_hmac(
                'sha256',
                implode('|', [
                    (string) ($signature->signature_uid ?? 'PREVIEW-ONLY'),
                    mb_strtolower(trim($signerName)),
                    mb_strtolower(trim($signerTitle)),
                ]),
                (string) config('app.key')
            ), 0, 14));

        $verifyUrl = $application->signature
            ? route('documents.verify', ['maskedUid' => $application->signature->masked_uid])
            : route('documents.verify');

        $pdfBinary = $this->renderAcceptancePdfBinary([
            'application'  => $application,
            'signature'    => $signature,
            'verifyUrl'    => $verifyUrl,
            'expiresAt'    => $signature->expires_at ?? now()->addYear(),
            'signerName'   => $signerName,
            'signerTitle'  => $signerTitle,
            'signerStyle'  => $signerStyle,
            'sigMark'      => $sigMark,
        ]);

        return response($pdfBinary, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Preview_Acceptance_Letter_' . $application->application_uid . '.pdf"',
        ]);
    }

    public function downloadDocument(JobApplication $application, string $type): BinaryFileResponse
    {
        $path = match ($type) {
            'application_letter'    => $application->application_letter_path,
            'cv'                    => $application->cv_path,
            'id_passport_doc'       => $application->id_passport_doc_path,
            'kra_pin_doc'           => $application->kra_pin_doc_path,
            'recommendation_letter' => $application->recommendation_letter_path,
            'acceptance_letter'     => $application->acceptance_letter_path,
            default => str_starts_with($type, 'other_')
                ? ($application->other_docs_paths[(int) str_replace('other_', '', $type)] ?? null)
                : null,
        };

        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404, 'Document not found.');

        $fullPath = $disk->path($path);

        return response()->download($fullPath, basename($fullPath));
    }

    protected function encodeMaskedId(string|int $value): string
    {
        return IdMasker::encode($value);
    }

    protected function encodeSignatureToken(int|string $applicationId, string $signatureUid): string
    {
        $key = (string) config('app.key', 'fallback-key');
        $hmac = substr(hash_hmac('sha256', $applicationId . '|' . $signatureUid . '|' . microtime(true), $key), 0, 16);

        return rtrim(strtr(base64_encode($applicationId . ':' . $hmac), '+/', '-_'), '=');
    }

    protected function assertPdfRendererAvailable(): void
    {
        $pdfFacade = 'Barryvdh\\DomPDF\\Facade\\Pdf';
        if (!app()->bound('dompdf.wrapper') && !(class_exists($pdfFacade) && is_callable([$pdfFacade, 'loadView']))) {
            throw new RuntimeException('Install barryvdh/laravel-dompdf to generate acceptance letter PDFs.');
        }
    }

    protected function renderAcceptancePdfBinary(array $data): string
    {
        if (app()->bound('dompdf.wrapper')) {
            $dompdf = app('dompdf.wrapper');
            $dompdf->loadView('pdf.acceptance_letter', $data)->setPaper('a4', 'portrait');

            return $dompdf->output();
        }

        $pdfFacade = 'Barryvdh\\DomPDF\\Facade\\Pdf';
        if (class_exists($pdfFacade) && is_callable([$pdfFacade, 'loadView'])) {
            $pdf = $pdfFacade::loadView('pdf.acceptance_letter', $data)->setPaper('a4', 'portrait');

            return $pdf->output();
        }

        throw new RuntimeException('Install barryvdh/laravel-dompdf to generate acceptance letter PDFs.');
    }
}