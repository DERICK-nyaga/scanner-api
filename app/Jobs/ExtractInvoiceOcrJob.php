<?php

namespace App\Jobs;

use App\Models\Invoice;
use App\Services\InvoiceKeywordExtractor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ExtractInvoiceOcrJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public Invoice $invoice) {}

    public function handle(InvoiceKeywordExtractor $extractor): void
    {
        if (! $this->invoice->file_path || ! Storage::disk('local')->exists($this->invoice->file_path)) {
            $this->invoice->update(['ocr_status' => 'failed']);
            return;
        }

        $apiKey = config('services.ocr_space.key');
        if (! $apiKey) {
            Log::warning("OCR skipped for Invoice #{$this->invoice->id}: OCR_SPACE_API_KEY not configured.");
            $this->invoice->update(['ocr_status' => 'failed']);
            return;
        }

        $fullPath = Storage::disk('local')->path($this->invoice->file_path);

        try {
            $response = Http::timeout(30)
                ->withHeaders(['apikey' => $apiKey])
                ->attach('file', fopen($fullPath, 'r'), $this->invoice->original_filename ?? basename($fullPath))
                ->post('https://api.ocr.space/parse/image', [
                    'language'          => 'eng',
                    'isOverlayRequired' => 'false',
                    'OCREngine'         => '2',
                ]);

            if (! $response->successful() || $response->json('IsErroredOnProcessing')) {
                throw new \RuntimeException($response->json('ErrorMessage.0') ?? 'OCR API request failed.');
            }

            $parsedText = collect($response->json('ParsedResults', []))
                ->pluck('ParsedText')
                ->implode("\n");

            $text = trim($parsedText);
            $keywords = $extractor->extract($text);

            $resolvedInvoiceNumber = trim((string) ($this->invoice->invoice_number ?? ''));
            if ($resolvedInvoiceNumber === '' && ! empty($keywords['invoice_number'])) {
                $resolvedInvoiceNumber = $keywords['invoice_number'];
            }

            $this->invoice->update([
                'invoice_number'     => $resolvedInvoiceNumber !== '' ? $resolvedInvoiceNumber : null,
                'ocr_text'           => $text !== '' ? $text : null,
                'extracted_keywords' => $keywords,
                'ocr_status'         => 'completed',
            ]);
        } catch (Throwable $e) {
            Log::error("OCR failed for Invoice #{$this->invoice->id}: {$e->getMessage()}");
            $this->invoice->update(['ocr_status' => 'failed']);
        }
    }
}