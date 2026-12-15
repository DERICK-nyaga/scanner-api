<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SimpleXMLElement;

class StationPaymentParserService
{
    /**
     * Derives list title from uploaded filename, e.g.:
     * "01ST TO 31ST NOV - SECONDARY STATIONS DELIVERIES.xlsx"
     * -> "01ST TO 31ST NOV - SECONDARY STATIONS DELIVERIES"
     */
    public function deriveTitleFromFilename(string $originalFilename): string
    {
        $base = pathinfo($originalFilename, PATHINFO_FILENAME);
        $clean = trim(preg_replace('/[_]+/', ' ', $base));
        $clean = trim(preg_replace('/\s+/', ' ', $clean));

        return $clean !== '' ? $clean : 'Station Payment Breakdown';
    }

    /**
     * Infers the target monthly bucket (YYYY-MM-01) from the title if a month is mentioned
     * (e.g. "NOV" / "November"), otherwise defaults to the current upload month.
     */
    public function resolveListMonth(string $title, \DateTimeInterface $uploadedAt): string
    {
        $monthMap = [
            'jan' => '01', 'january' => '01',
            'feb' => '02', 'february' => '02',
            'mar' => '03', 'march' => '03',
            'apr' => '04', 'april' => '04',
            'may' => '05',
            'jun' => '06', 'june' => '06',
            'jul' => '07', 'july' => '07',
            'aug' => '08', 'august' => '08',
            'sep' => '09', 'sept' => '09', 'september' => '09',
            'oct' => '10', 'october' => '10',
            'nov' => '11', 'november' => '11',
            'dec' => '12', 'december' => '12',
        ];

        $year = $uploadedAt->format('Y');
        if (preg_match('/\b(20\d{2})\b/', $title, $ym)) {
            $year = $ym[1];
        }

        if (preg_match('/\b(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:t|tember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)\b/i', $title, $mm)) {
            $key = strtolower($mm[1]);
            if (isset($monthMap[$key])) {
                return "{$year}-{$monthMap[$key]}-01";
            }
        }

        return $uploadedAt->format('Y-m-01');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseUploadedFile(UploadedFile $file, string $sourceType): array
    {
        return match ($sourceType) {
            'csv'   => $this->parseCsv($file->getRealPath()),
            'xlsx'  => $this->parseXlsx($file->getRealPath()),
            'pdf',
            'image' => $this->parseOcrText($this->extractTextViaOcr($file)),
            default => throw new RuntimeException("Unsupported file type: {$sourceType}"),
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseXlsx(string $path): array
    {
        $entries = $this->readZipEntries($path);

        $sharedStrings = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $sx = new SimpleXMLElement($entries['xl/sharedStrings.xml']);
            foreach ($sx->si as $si) {
                $text = (string) ($si->t ?? '');
                foreach ($si->r as $run) {
                    $text .= (string) ($run->t ?? '');
                }
                $sharedStrings[] = $text;
            }
        }

        $sheetXml = $entries['xl/worksheets/sheet1.xml'] ?? null;
        if ($sheetXml === null) {
            foreach ($entries as $name => $content) {
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                    $sheetXml = $content;
                    break;
                }
            }
        }

        if ($sheetXml === null) {
            throw new RuntimeException('Could not locate worksheet XML inside the .xlsx file.');
        }

        $sheet = new SimpleXMLElement($sheetXml);
        $grid = [];

        if (isset($sheet->sheetData->row)) {
            foreach ($sheet->sheetData->row as $row) {
                $rowNum = (int) ($row['r'] ?? 0);
                if ($rowNum <= 0) {
                    continue;
                }

                foreach ($row->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    if (! preg_match('/^([A-Z]+)(\d+)$/i', $ref, $m)) {
                        continue;
                    }

                    $colIndex = $this->columnLettersToIndex(strtoupper($m[1]));
                    $type = (string) ($cell['t'] ?? '');

                    if ($type === 's') {
                        $idx = (int) ($cell->v ?? -1);
                        $rawValue = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $rawValue = (string) ($cell->is->t ?? '');
                    } else {
                        $rawValue = (string) ($cell->v ?? '');
                    }

                    $grid[$rowNum][$colIndex] = trim($rawValue);
                }
            }
        }

        ksort($grid);
        $records = [];

        foreach ($grid as $cells) {
            $nodeName = trim((string) ($cells[0] ?? ''));
            if ($nodeName === '' || $this->isHeaderOrGrandTotal($nodeName)) {
                continue;
            }

            $hasAnyNumber = false;
            for ($c = 1; $c <= 10; $c++) {
                if (isset($cells[$c]) && is_numeric(preg_replace('/[^0-9.-]/', '', $cells[$c]))) {
                    $hasAnyNumber = true;
                    break;
                }
            }
            if (! $hasAnyNumber) {
                continue;
            }

            $records[] = $this->normalizeRecord($nodeName, [
                'reverse_large'              => $cells[1] ?? 0,
                'reverse_medium'             => $cells[2] ?? 0,
                'reverse_small'              => $cells[3] ?? 0,
                'postpayment_forward_large'  => $cells[4] ?? 0,
                'postpayment_forward_medium' => $cells[5] ?? 0,
                'postpayment_forward_small'  => $cells[6] ?? 0,
                'prepayment_forward_large'   => $cells[7] ?? 0,
                'prepayment_forward_medium'  => $cells[8] ?? 0,
                'prepayment_forward_small'   => $cells[9] ?? 0,
                'grand_total'                => $cells[10] ?? null,
            ]);
        }

        return $records;
    }

    /**
     * Parses a separate contacts spreadsheet (.xlsx, .xls, or .csv) into normalized contact records.
     *
     * @return array<int, array<string, mixed>>
     */
    public function parseContactsFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
        $rows = [];

        if (in_array($ext, ['xlsx', 'xls'], true)) {
            $entries = $this->readZipEntries($file->getRealPath());

            $sharedStrings = [];
            if (isset($entries['xl/sharedStrings.xml'])) {
                $sx = new SimpleXMLElement($entries['xl/sharedStrings.xml']);
                foreach ($sx->si as $si) {
                    $text = (string) ($si->t ?? '');
                    foreach ($si->r as $run) {
                        $text .= (string) ($run->t ?? '');
                    }
                    $sharedStrings[] = $text;
                }
            }

            $sheetXml = $entries['xl/worksheets/sheet1.xml'] ?? null;
            if ($sheetXml === null) {
                foreach ($entries as $name => $content) {
                    if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                        $sheetXml = $content;
                        break;
                    }
                }
            }

            if ($sheetXml === null) {
                throw new RuntimeException('Could not locate worksheet XML inside the contacts .xlsx file.');
            }

            $sheet = new SimpleXMLElement($sheetXml);
            $grid = [];

            if (isset($sheet->sheetData->row)) {
                foreach ($sheet->sheetData->row as $row) {
                    $rowNum = (int) ($row['r'] ?? 0);
                    if ($rowNum <= 0) {
                        continue;
                    }

                    foreach ($row->c as $cell) {
                        $ref = (string) ($cell['r'] ?? '');
                        if (! preg_match('/^([A-Z]+)(\d+)$/i', $ref, $m)) {
                            continue;
                        }

                        $colIndex = $this->columnLettersToIndex(strtoupper($m[1]));
                        $type = (string) ($cell['t'] ?? '');

                        if ($type === 's') {
                            $rawValue = $sharedStrings[(int) ($cell->v ?? -1)] ?? '';
                        } elseif ($type === 'inlineStr') {
                            $rawValue = (string) ($cell->is->t ?? '');
                        } else {
                            $rawValue = (string) ($cell->v ?? '');
                        }

                        $grid[$rowNum][$colIndex] = trim($rawValue);
                    }
                }
            }

            ksort($grid);
            foreach ($grid as $cells) {
                ksort($cells);
                $maxCol = empty($cells) ? -1 : max(array_keys($cells));
                $line = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $line[] = $cells[$i] ?? '';
                }
                $rows[] = $line;
            }
        } elseif (in_array($ext, ['csv', 'txt'], true)) {
            $handle = fopen($file->getRealPath(), 'r');
            if (! $handle) {
                throw new RuntimeException('Unable to read uploaded contacts CSV file.');
            }

            try {
                while (($line = fgetcsv($handle)) !== false) {
                    $rows[] = array_map(static fn ($v) => trim((string) $v), $line);
                }
            } finally {
                fclose($handle);
            }
        } else {
            throw new RuntimeException('Contacts file must be .xlsx, .xls, or .csv.');
        }

        if (empty($rows)) {
            return [];
        }

        $colMap = [
            'node_name'         => 0,
            'phone_number'      => 1,
            'contact_person'    => 2,
            'payment_method'    => 3,
            'account_reference' => 4,
            'region'            => 5,
            'notes'             => 6,
        ];

        $firstRow = $rows[0];
        $hasHeader = false;

        foreach ($firstRow as $idx => $headerVal) {
            $h = strtolower(trim($headerVal));
            if (preg_match('/node|station|hub/i', $h)) {
                $colMap['node_name'] = $idx;
                $hasHeader = true;
            } elseif (preg_match('/phone|mobile|tel|msisdn|contact_no|number/i', $h)) {
                $colMap['phone_number'] = $idx;
                $hasHeader = true;
            } elseif (preg_match('/person|manager|owner|contact_name|^name$/i', $h)) {
                $colMap['contact_person'] = $idx;
                $hasHeader = true;
            } elseif (preg_match('/method|channel|mode/i', $h)) {
                $colMap['payment_method'] = $idx;
                $hasHeader = true;
            } elseif (preg_match('/account|till|paybill|ref/i', $h)) {
                $colMap['account_reference'] = $idx;
                $hasHeader = true;
            } elseif (preg_match('/region|town|county|zone/i', $h)) {
                $colMap['region'] = $idx;
                $hasHeader = true;
            } elseif (preg_match('/note|remark/i', $h)) {
                $colMap['notes'] = $idx;
                $hasHeader = true;
            }
        }

        if ($hasHeader) {
            array_shift($rows);
        }

        $contacts = [];
        foreach ($rows as $line) {
            $nodeName = trim((string) ($line[$colMap['node_name']] ?? ''));
            $phone = trim((string) ($line[$colMap['phone_number']] ?? ''));
            if ($nodeName === '' || $phone === '') {
                continue;
            }

            $contacts[] = [
                'node_name'         => $nodeName,
                'phone_number'      => $phone,
                'contact_person'    => trim((string) ($line[$colMap['contact_person']] ?? '')) ?: null,
                'payment_method'    => trim((string) ($line[$colMap['payment_method']] ?? '')) ?: 'M-PESA',
                'account_reference' => trim((string) ($line[$colMap['account_reference']] ?? '')) ?: null,
                'region'            => trim((string) ($line[$colMap['region']] ?? '')) ?: null,
                'notes'             => trim((string) ($line[$colMap['notes']] ?? '')) ?: null,
            ];
        }

        return $contacts;
    }

    /**
     * Minimal ZIP entry reader supporting Store (0) and Deflate (8) without ZipArchive.
     *
     * @return array<string, string>
     */
    private function readZipEntries(string $path): array
    {
        $data = @file_get_contents($path);
        if ($data === false || strlen($data) < 30) {
            throw new RuntimeException('Unable to read uploaded .xlsx file.');
        }

        $entries = [];
        $offset = 0;
        $len = strlen($data);

        while ($offset + 30 <= $len) {
            $sig = unpack('V', substr($data, $offset, 4))[1];
            if ($sig !== 0x04034b50) {
                break;
            }

            $header = unpack(
                'vver/vflags/vmethod/vtime/vdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen',
                substr($data, $offset + 4, 26)
            );
            $nameStart = $offset + 30;
            $name = substr($data, $nameStart, $header['nameLen']);
            $dataStart = $nameStart + $header['nameLen'] + $header['extraLen'];

            $compSize = $header['compSize'];
            if ($compSize === 0 && ($header['flags'] & 0x08) !== 0) {
                $nextSigPos = strpos($data, "PK\x03\x04", $dataStart);
                $eocdPos = strpos($data, "PK\x05\x06", $dataStart);
                $endLimit = $nextSigPos !== false ? $nextSigPos : ($eocdPos !== false ? $eocdPos : $len);
                $compSize = max(0, $endLimit - $dataStart);
            }

            $rawEntry = substr($data, $dataStart, $compSize);

            if ($header['method'] === 0) {
                $entries[$name] = $rawEntry;
            } elseif ($header['method'] === 8) {
                if (! function_exists('gzinflate')) {
                    throw new RuntimeException('PHP zlib/gzinflate is required to decompress .xlsx files.');
                }
                $inflated = @gzinflate($rawEntry);
                if ($inflated !== false) {
                    $entries[$name] = $inflated;
                }
            }

            $offset = $dataStart + $compSize;
        }

        if (empty($entries)) {
            throw new RuntimeException('Could not extract spreadsheet XML entries from the uploaded .xlsx file.');
        }

        return $entries;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            throw new RuntimeException('Unable to read uploaded CSV file.');
        }

        $rows = [];
        try {
            while (($line = fgetcsv($handle)) !== false) {
                $clean = array_map(static fn ($v) => trim((string) $v), $line);
                $nodeName = $clean[0] ?? '';

                if ($nodeName === '' || $this->isHeaderOrGrandTotal($nodeName)) {
                    continue;
                }

                $rows[] = $this->normalizeRecord($nodeName, [
                    'reverse_large'              => $clean[1] ?? 0,
                    'reverse_medium'             => $clean[2] ?? 0,
                    'reverse_small'              => $clean[3] ?? 0,
                    'postpayment_forward_large'  => $clean[4] ?? 0,
                    'postpayment_forward_medium' => $clean[5] ?? 0,
                    'postpayment_forward_small'  => $clean[6] ?? 0,
                    'prepayment_forward_large'   => $clean[7] ?? 0,
                    'prepayment_forward_medium'  => $clean[8] ?? 0,
                    'prepayment_forward_small'   => $clean[9] ?? 0,
                    'grand_total'                => $clean[10] ?? null,
                ]);
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseOcrText(string $rawText): array
    {
        if (trim($rawText) === '') {
            return [];
        }

        $rawLines = preg_split('/\r\n|\r|\n/', $rawText) ?: [];
        $mergedLines = [];
        $pendingPrefix = '';

        foreach ($rawLines as $rawLine) {
            $trimmed = trim(preg_replace('/[\t|]+/', ' ', $rawLine));
            $trimmed = trim(preg_replace('/\s+/', ' ', $trimmed));

            if ($trimmed === '') {
                continue;
            }

            if ($this->isHeaderOrGrandTotal($trimmed)) {
                $pendingPrefix = '';
                continue;
            }

            $hasNumbers = preg_match('/-?\d+(?:,\d{3})*(?:\.\d+)?/', $trimmed) === 1;
            $looksLikeNodeStart = preg_match('/^(?:KE[-_\s]?[A-Z0-9]+|[A-Z][a-zA-Z0-9-]+\s+(?:Station|Stalion))/i', $trimmed) === 1;

            if ($looksLikeNodeStart && ! $hasNumbers) {
                $pendingPrefix = $trimmed;
                continue;
            }

            if ($pendingPrefix !== '') {
                $trimmed = $pendingPrefix . ' ' . $trimmed;
                $pendingPrefix = '';
            }

            $mergedLines[] = $trimmed;
        }

        $records = [];

        foreach ($mergedLines as $line) {
            if ($this->isHeaderOrGrandTotal($line)) {
                continue;
            }

            if (preg_match('/^(.+?-(?:Sta(?:tion|lion)))\s+(.+)$/i', $line, $m)
                || preg_match('/^((?:KE[-_\s]?[A-Z0-9]+[^\d\n]{2,60}?))\s+(-?\d+(?:,\d{3})*(?:\.\d+)?(?:\s+-?\d+(?:,\d{3})*(?:\.\d+)?)*)$/i', $line, $m)
            ) {
                $nodeName = trim(preg_replace('/\s*-\s*Sta(?:tion|lion)$/i', ' -Station', $m[1]));
                $nodeName = trim(preg_replace('/\s+/', ' ', $nodeName));

                if ($this->isHeaderOrGrandTotal($nodeName)) {
                    continue;
                }

                preg_match_all('/-?\d+(?:,\d{3})*(?:\.\d+)?/', $m[2], $numMatches);
                $nums = $numMatches[0] ?? [];

                if (count($nums) === 0) {
                    continue;
                }

                if (count($nums) >= 10) {
                    $records[] = $this->normalizeRecord($nodeName, [
                        'reverse_large'              => $nums[0],
                        'reverse_medium'             => $nums[1],
                        'reverse_small'              => $nums[2],
                        'postpayment_forward_large'  => $nums[3],
                        'postpayment_forward_medium' => $nums[4],
                        'postpayment_forward_small'  => $nums[5],
                        'prepayment_forward_large'   => $nums[6],
                        'prepayment_forward_medium'  => $nums[7],
                        'prepayment_forward_small'   => $nums[8],
                        'grand_total'                => $nums[count($nums) - 1],
                    ]);
                } else {
                    $grandTotal = array_pop($nums);
                    $records[] = $this->normalizeRecord($nodeName, [
                        'prepayment_forward_large'   => $nums[count($nums) - 3] ?? 0,
                        'prepayment_forward_medium'  => $nums[count($nums) - 2] ?? 0,
                        'prepayment_forward_small'   => $nums[count($nums) - 1] ?? 0,
                        'grand_total'                => $grandTotal,
                    ]);
                }
            }
        }

        return $records;
    }

    private function columnLettersToIndex(string $letters): int
    {
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $index - 1);
    }

    private function extractTextViaOcr(UploadedFile $file): string
    {
        $apiKey = config('services.ocr_space.key');
        if (! $apiKey) {
            throw new RuntimeException('OCR_SPACE_API_KEY is not configured for PDF/image extraction.');
        }

        $response = Http::timeout(45)
            ->withHeaders(['apikey' => $apiKey])
            ->attach('file', fopen($file->getRealPath(), 'r'), $file->getClientOriginalName())
            ->post('https://api.ocr.space/parse/image', [
                'language'          => 'eng',
                'isOverlayRequired' => 'false',
                'OCREngine'         => '2',
                'isTable'           => 'true',
            ]);

        if (! $response->successful() || $response->json('IsErroredOnProcessing')) {
            $err = $response->json('ErrorMessage.0') ?? 'Failed to extract text from uploaded file.';
            throw new RuntimeException((string) $err);
        }

        return trim((string) collect($response->json('ParsedResults', []))
            ->pluck('ParsedText')
            ->implode("\n"));
    }

    private function isHeaderOrGrandTotal(string $value): bool
    {
        return preg_match('/^(?:Distinct Count of stopID|Payment Type|Stop Flow|Size|postpayment|prepayment|Forward|Reverse|Large|Medium|Small|Node_Name|Grand Total|0)$/i', trim($value)) === 1;
    }

    private function toDecimal(mixed $val): float
    {
        if ($val === null || $val === '') {
            return 0.0;
        }
        $cleaned = preg_replace('/[^0-9.-]/', '', (string) $val);
        return is_numeric($cleaned) ? (float) $cleaned : 0.0;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function normalizeRecord(string $nodeName, array $fields): array
    {
        $revL = $this->toDecimal($fields['reverse_large'] ?? 0);
        $revM = $this->toDecimal($fields['reverse_medium'] ?? 0);
        $revS = $this->toDecimal($fields['reverse_small'] ?? 0);

        $postL = $this->toDecimal($fields['postpayment_forward_large'] ?? 0);
        $postM = $this->toDecimal($fields['postpayment_forward_medium'] ?? 0);
        $postS = $this->toDecimal($fields['postpayment_forward_small'] ?? 0);

        $preL = $this->toDecimal($fields['prepayment_forward_large'] ?? 0);
        $preM = $this->toDecimal($fields['prepayment_forward_medium'] ?? 0);
        $preS = $this->toDecimal($fields['prepayment_forward_small'] ?? 0);

        $computedSum = round($revL + $revM + $revS + $postL + $postM + $postS + $preL + $preM + $preS, 2);
        $grandTotal = isset($fields['grand_total']) && $fields['grand_total'] !== null && $fields['grand_total'] !== ''
            ? $this->toDecimal($fields['grand_total'])
            : $computedSum;

        return [
            'node_name'                  => $nodeName,
            'reverse_large'              => $revL,
            'reverse_medium'             => $revM,
            'reverse_small'              => $revS,
            'postpayment_forward_large'  => $postL,
            'postpayment_forward_medium' => $postM,
            'postpayment_forward_small'  => $postS,
            'prepayment_forward_large'   => $preL,
            'prepayment_forward_medium'  => $preM,
            'prepayment_forward_small'   => $preS,
            'grand_total'                => $grandTotal,
        ];
    }
}