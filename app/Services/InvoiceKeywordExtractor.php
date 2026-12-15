<?php

namespace App\Services;

class InvoiceKeywordExtractor
{
    private const KENYAN_BANKS = [
        'KCB',
        'Kenya\s+Commercial\s+Bank',
        'Equity',
        'Euity',
        'Co-?op(?:erative)?',
        'Cooperative',
        'Absa',
        'Barclays',
        'NCBA',
        'Standard\s*Chartered',
        'Stanbic',
        'I&M',
        'DTB',
        'Diamond\s*Trust',
        'Family\s*Bank',
        'Gulf\s*African',
        'Prime\s*Bank',
        'Sidian',
        'Spire\s*Bank',
        'Kingdom\s*Bank',
        'Premier\s*Bank',
        'Housing\s*Finance',
        'HF\s*Bank',
        'Victoria\s*Commercial',
        'Guardian\s*Bank',
        'Mayfair\s*Bank',
        'Credit\s*Bank',
        'Consolidated\s*Bank',
        'Development\s*Bank',
        'Middle\s*East\s*Bank',
        'Paramount\s*Bank',
        'Habib\s*Bank',
        'Bank\s*of\s*Africa',
        'BOA',
        'Bank\s*of\s*Baroda',
        'Bank\s*of\s*India',
        'Citibank',
        'Citi',
        'Ecobank',
        'Access\s*Bank',
        'UBA',
        'DIB\s*Bank',
        'Dubai\s*Islamic',
        'SBM\s*Bank',
        'ABC\s*Bank',
        'African\s*Banking',
    ];

    public function extract(?string $rawText): array
    {
        if (! $rawText || trim($rawText) === '') {
            return [];
        }

        $text = preg_replace('/\r\n|\r/', "\n", $rawText);
        $extracted = [];
        $banksPattern = '(?:' . implode('|', self::KENYAN_BANKS) . ')';

        // 1. County Government
        if (preg_match('/((?:[A-Z][a-zA-Z]+\s+)?County\s+Government(?:\s+of\s+[A-Z][A-Za-z\s-]+)?)/i', $text, $m)) {
            $county = trim(preg_replace('/\s+/', ' ', $m[1]));
            $county = preg_replace('/\s+(?:P\.?O\.?\s*BOX|TEL|BUSINESS|PAYMENTS|TOTAL)\b.*$/i', '', $county);
            $extracted['county_government'] = trim($county);
        }

        // 2. Your Business
        if (preg_match('/\bYour\s+Business\b\s*[:\-]?\s*([^\n]+)/i', $text, $m)) {
            $biz = trim(preg_replace('/\s+/', ' ', $m[1]));
            if ($biz !== '') {
                $extracted['your_business'] = $biz;
            }
        }

        // 3. Invoice / Bill / Serial Number (AF..., BC..., SBP..., Invoice/Bill No, or SRNO. 2835)
        if (preg_match('/\b((?:AF|BC|SBP)[-\/\s]?[A-Z0-9-]+)\b/i', $text, $m)) {
            $extracted['invoice_number'] = strtoupper(trim($m[1]));
        } elseif (preg_match('/(?:Invoice|Bill)\s*(?:No\.?|Number|#)?\s*[:\-]?\s*([A-Z0-9\/-]{3,})/i', $text, $m)) {
            $extracted['invoice_number'] = strtoupper(trim($m[1]));
        } elseif (preg_match('/\bSR\s*NO\.?\s*[:\-]?\s*([A-Z0-9\/-]{1,20})/i', $text, $m)) {
            $extracted['invoice_number'] = 'SRNO. ' . strtoupper(trim($m[1]));
        }

        // 4. Paybill & Generic Account Number
        if (preg_match('/(?:Pay\s*bill|Business\s*No\.?)\s*[:\-]?\s*([A-Z0-9-]{4,15})/i', $text, $m)) {
            $extracted['paybill'] = trim($m[1]);
        }
        if (preg_match('/(?<!Bank\s)(?<!Revenue\s)\b(?:Account|Acc|A\/C)\s*(?:No\.?|Number|#)?\s*[:\-]?\s*([A-Z0-9-]{3,25})/i', $text, $m)) {
            $extracted['account_number'] = trim($m[1]);
        }

        // 5. Bank Accounts & Revenue Accounts (handles trailing commas, periods after No., and multi-bank blocks)
        $bankAccounts = [];
        $bankLineRegex = '/(?:' . $banksPattern . '\s+)?(?:Bank\s+)?(?:Revenue\s*Accounts?|Revenue\s*(?:A\/C|Account|Acc)|Account|Acc|A\/C)\s*(?:No\.?|Number|#)?\s*[:\-]?\s*([0-9]{5,20})/i';
        if (preg_match_all($bankLineRegex, $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $fullLine = trim(preg_replace('/\s+/', ' ', $match[0]));
                if ($fullLine !== '' && ! in_array($fullLine, $bankAccounts, true)) {
                    $hasBankOrRevenue = preg_match('/(?:' . $banksPattern . '|Revenue)/i', $fullLine) === 1;
                    if ($hasBankOrRevenue || ! isset($extracted['account_number'])) {
                        $bankAccounts[] = $fullLine;
                    }
                }
            }
        }
        if (! empty($bankAccounts)) {
            $extracted['bank_revenue_ac'] = implode(' | ', $bankAccounts);
        }

        // 6. Total / GRAND INVOICE TOTAL KES / Total cost KES / TOTAL (allows newline between label & amount)
        if (preg_match('/\bGRAND\s+INVOICE\s+TOTAL(?:\s+KES)?\b[\s:\-]*([\d,]+(?:\.\d{1,2})?)/i', $text, $m)) {
            $extracted['total'] = trim($m[1]);
        } elseif (preg_match('/\bTOTAL\s+COST(?:\s+KES)?\b[\s:\-]*([\d,]+(?:\.\d{1,2})?)/i', $text, $m)) {
            $extracted['total'] = trim($m[1]);
        } elseif (preg_match('/\bTOTAL\b[\s:\-]*(?:KES|Kshs?|USD)?\s*([\d,]+(?:\.\d{1,2})?)/i', $text, $m)) {
            $extracted['total'] = trim($m[1]);
        } elseif (preg_match('/(?:Grand\s+|Amount\s+|Sub)?Total(?:\s+Amount|\s+Due|\s+Payable|\s+Cost)?[\s:\-]*(?:KES|Kshs?|USD)?\s*([\d,]+(?:\.\d{1,2})?)/i', $text, $m)) {
            $extracted['total'] = trim($m[1]);
        }

        return $extracted;
    }
}