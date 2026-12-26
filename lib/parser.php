<?php
/**
 * Ledger — transaction text parser.
 *
 * Turns a raw SMS notification, a pasted receipt or OCR'd screenshot text
 * into structured transaction fields.
 *
 * The same function backs every smart-entry path (paste, screenshot, and the
 * external SMS webhook), so there is only ever one set of parsing rules.
 */

/**
 * Normalise a captured number into a float.
 *
 * Handles "1,250.50", "1250", "1.250,50", "1 250,50" and OCR noise.
 */
function ledger_parse_amount(string $raw): ?float
{
    $raw = trim($raw);
    $raw = preg_replace('/[^\d.,]/', '', $raw) ?? '';

    if ($raw === '') {
        return null;
    }

    $lastComma = strrpos($raw, ',');
    $lastDot   = strrpos($raw, '.');

    if ($lastComma !== false && $lastDot !== false) {
        // The right-most separator is the decimal one.
        if ($lastComma > $lastDot) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } else {
            $raw = str_replace(',', '', $raw);
        }
    } elseif ($lastComma !== false) {
        $digitsAfter = strlen($raw) - $lastComma - 1;

        if ($digitsAfter === 3) {
            $raw = str_replace(',', '', $raw);   // "1,250" — thousands separator
        } else {
            $raw = str_replace(',', '.', $raw);
        }
    } elseif ($lastDot !== false) {
        $digitsAfter = strlen($raw) - $lastDot - 1;

        if ($digitsAfter === 3 && strlen($raw) > 4) {
            $raw = str_replace('.', '', $raw);   // "1.250" — thousands separator
        }
    }

    if (!is_numeric($raw)) {
        return null;
    }

    $value = (float) $raw;

    return $value > 0 ? round($value, 2) : null;
}

/**
 * Words that must never be treated as part of a person's name.
 */
function ledger_name_stop_words(): array
{
    return [
        'transaction', 'txn', 'ref', 'reference', 'trace', 'receipt', 'stan',
        'birr', 'etb', 'br', 'account', 'balance', 'amount', 'date', 'time',
        'your', 'the', 'on', 'at', 'via', 'for', 'from', 'to', 'by', 'with',
        'cash', 'deposit', 'withdrawal', 'transfer', 'payment', 'purchase',
        'you', 'have', 'has', 'been', 'was', 'is', 'and', 'total', 'telebirr',
        'cbe', 'bank', 'branch', 'successfully', 'completed', 'id', 'no',
        'number', 'please', 'thank', 'enjoy', 'using', 'service', 'available',
        'mobile', 'phone', 'success', 'merchant', 'customer', 'dear',
    ];
}

/**
 * Trim a captured name down to something that looks like a person.
 */
function ledger_clean_name(string $candidate): string
{
    $candidate = trim(preg_replace('/\s+/', ' ', $candidate) ?? '');

    if ($candidate === '') {
        return '';
    }

    // Drop a trailing amount or currency that got caught in the capture.
    $candidate = preg_replace('/\s+([\d.,]+\s*(?:birr|etb|br)?)\s*$/i', '', $candidate) ?? $candidate;
    $candidate = preg_replace('/\s+(?:birr|etb|br)\s*$/i', '', $candidate) ?? $candidate;

    // Peel trailing stop words.
    $words = preg_split('/\s+/u', $candidate) ?: [];
    $stop  = ledger_name_stop_words();

    while ($words) {
        $last = strtolower(rtrim((string) end($words), ".,;:!"));
        if (in_array($last, $stop, true) && count($words) > 1) {
            array_pop($words);
        } else {
            break;
        }
    }

    $candidate = trim(implode(' ', $words));

    // A name is short and has letters; anything else is not a name.
    if ($candidate === '' || mb_strlen($candidate) < 2 || mb_strlen($candidate) > 45) {
        return '';
    }

    if (!preg_match('/\p{L}/u', $candidate)) {
        return '';
    }

    // Reject captures that are clearly numbers, not names.
    if (preg_match('/\d{3,}/u', $candidate)) {
        return '';
    }

    // Strip trailing punctuation left over from the sentence.
    return rtrim($candidate, ".,;:! \t");
}

/**
 * Parse a date out of the text.
 *
 * Ethiopia writes dates day-first, so "03/07/2025" is 3 July. If the first
 * part is 13 or more it can only be a day; if the second part is 13 or more
 * the sender used month-first and we honour that instead.
 */
function ledger_parse_date(string $text): ?string
{
    // ISO first — unambiguous.
    if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $text, $m)) {
        return ledger_valid_date((int) $m[1], (int) $m[2], (int) $m[3]);
    }

    $months = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    // "12 Mar 2025" / "12 March 2025"
    if (preg_match('/\b(\d{1,2})\s+([A-Za-z]{3,9})\.?\s+(\d{2,4})\b/', $text, $m)) {
        $month = $months[strtolower(substr($m[2], 0, 3))] ?? null;

        if ($month !== null) {
            return ledger_valid_date(ledger_expand_year((int) $m[3]), $month, (int) $m[1]);
        }
    }

    // "March 12, 2025"
    if (preg_match('/\b([A-Za-z]{3,9})\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(\d{4})\b/', $text, $m)) {
        $month = $months[strtolower(substr($m[1], 0, 3))] ?? null;

        if ($month !== null) {
            return ledger_valid_date((int) $m[3], $month, (int) $m[2]);
        }
    }

    // Numeric: 12/03/2025, 12-03-25, 12.03.2025
    if (preg_match('/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})\b/', $text, $m)) {
        $a    = (int) $m[1];
        $b    = (int) $m[2];
        $year = ledger_expand_year((int) $m[3]);

        if ($a > 12 && $b <= 12) {
            return ledger_valid_date($year, $b, $a);      // day first
        }

        if ($b > 12 && $a <= 12) {
            return ledger_valid_date($year, $a, $b);      // month first
        }

        // Both are 12 or less — Ethiopia uses day first.
        return ledger_valid_date($year, $b, $a);
    }

    return null;
}

function ledger_expand_year(int $year): int
{
    if ($year < 100) {
        return $year >= 70 ? 1900 + $year : 2000 + $year;
    }

    return $year;
}

function ledger_valid_date(int $year, int $month, int $day): ?string
{
    if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
        return null;
    }

    if (!checkdate($month, $day, $year)) {
        return null;
    }

    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

/**
 * Find the transaction reference.
 */
function ledger_parse_txn_id(string $text): string
{
    $labelled = '/(?:transaction\s*id|txn\s*id|trx\s*id|transaction\s*(?:no|number)|ref(?:erence)?\s*(?:id|no|number)?|trace\s*id|receipt\s*(?:no|number)|stan\s*id|confirmation\s*(?:no|number)|serial\s*(?:no|number))\s*[:#\-]?\s*([A-Za-z0-9][A-Za-z0-9\/\-]{3,39})/i';

    if (preg_match($labelled, $text, $m)) {
        return trim($m[1]);
    }

    // Telebirr / CBE "FT…" reference.
    if (preg_match('/\b(FT[A-Za-z0-9]{6,30})\b/', $text, $m)) {
        return trim($m[1]);
    }

    // A long bare number is a reference only when it is not an account number.
    if (preg_match('/\b(\d{12,20})\b/', $text, $m, PREG_OFFSET_CAPTURE)) {
        $before = substr($text, max(0, $m[0][1] - 24), 24);

        if (!preg_match('/account|acct|bal\b|card/i', $before)) {
            return trim($m[1]);
        }
    }

    return '';
}

/**
 * Work out whether money came in or went out.
 *
 * Each pattern carries a base weight; the pattern whose keyword sits closest
 * to the amount (and preferably just before it) wins.
 */
function ledger_parse_direction(string $text, ?int $amountPosition): array
{
    $inPatterns = [
        '/you\s+have\s+received\b/i'                => 95,
        '/you\s+have\s+been\s+credited\b/i'         => 95,
        '/you\s+have\s+got\b/i'                     => 85,
        '/received\s+from\b/i'                      => 90,
        '/credited\s+to\s+your\b/i'                 => 90,
        '/you\s+were\s+credited\b/i'                => 90,
        '/has\s+been\s+credited\s+to\s+your\b/i'    => 90,
        '/incoming\b/i'                             => 80,
        '/cash\s+deposit/i'                         => 85,
        '/deposited\b/i'                            => 80,
        '/refund/i'                                 => 75,
        '/salary\b/i'                               => 70,
    ];

    $outPatterns = [
        '/you\s+have\s+sent\b/i'                    => 95,
        '/you\s+have\s+transferred\b/i'             => 95,
        '/you\s+have\s+withdrawn\b/i'               => 95,
        '/you\s+have\s+paid\b/i'                    => 95,
        '/transferred\s+(?:[^.]{0,30}?)\bto\b/i'    => 90,
        '/sent\s+to\b/i'                            => 90,
        '/paid\s+to\b/i'                            => 90,
        '/payment\s+to\b/i'                         => 85,
        '/purchase/i'                               => 90,
        '/charged\b/i'                              => 85,
        '/debited\b/i'                              => 85,
        '/withdrawal/i'                             => 85,
        '/bill\s+payment/i'                         => 80,
        '/airtime/i'                                => 70,
        '/you\s+have\s+withdrawn\b/i'               => 95,
    ];

    $best = null;

    foreach ([['in', $inPatterns], ['out', $outPatterns]] as [$direction, $patterns]) {
        foreach ($patterns as $pattern => $weight) {
            if (!preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $position = $m[0][1];
            $score    = $weight;

            if ($amountPosition !== null) {
                $distance = abs($amountPosition - $position);

                // A keyword right before the amount is usually the verb that
                // governs it; a keyword far away is weaker evidence.
                if ($position < $amountPosition) {
                    $score += $distance <= 70 ? 20 : -10;
                } else {
                    $score += $distance <= 40 ? 8 : -20;
                }
            }

            if ($best === null || $score > $best['score']) {
                $best = [
                    'direction' => $direction,
                    'score'     => $score,
                    'keyword'   => trim($m[0][0]),
                ];
            }
        }
    }

    if ($best === null) {
        return ['direction' => null, 'confidence' => 0, 'keyword' => ''];
    }

    return [
        'direction'  => $best['direction'],
        'confidence' => $best['score'],
        'keyword'    => $best['keyword'],
    ];
}

/**
 * Find the counterparty name.
 *
 * Returns the name plus which preposition it came from, which lets the
 * caller infer the direction when the text has no explicit verb.
 *
 * @return array{name: string, source: string|null}
 */
function ledger_parse_name(string $text, ?string $direction): array
{
    if ($direction === 'in') {
        $patterns = [
            '/received\s+from\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
            '/credited\s+(?:to\s+you\s+)?from\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
            '/deposited\s+by\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
            '/from\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
            '/by\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
        ];
    } elseif ($direction === 'out') {
        $patterns = [
            '/transferred\s+to\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
            '/sent\s+to\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
            '/paid\s+to\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
            '/payment\s+to\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
            '/to\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
        ];
    } else {
        // Direction unknown — try both and report where the name came from.
        $patterns = [
            '/received\s+from\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
            '/from\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
            '/to\s*:?\s*([\p{L}][\p{L}\p{M}0-9 .\'\-]{1,45})/iu',
        ];
    }

    foreach ($patterns as $pattern) {
        if (!preg_match($pattern, $text, $m)) {
            continue;
        }

        $name = ledger_clean_name($m[1]);

        if ($name !== '') {
            $source = 'from';

            if (preg_match('/\bto\b/i', $pattern)) {
                $source = 'to';
            } elseif (preg_match('/\bfrom\b|\bby\b/i', $pattern)) {
                $source = 'from';
            }

            return ['name' => $name, 'source' => $source];
        }
    }

    return ['name' => '', 'source' => null];
}

/**
 * Identify the payment channel.
 */
function ledger_parse_channel(string $text): string
{
    if (preg_match('/telebirr|\btir\b|\btelebirr\s*money\b|\bsuccessful\s*payment\b/i', $text)) {
        return 'telebirr';
    }

    if (preg_match('/\bcbe\b|commercial\s+bank|cbe\s*birr/i', $text)) {
        return 'cbe';
    }

    return 'other';
}

/**
 * Find the transaction amount.
 *
 * Amounts sitting next to the word "balance" are ignored — statements often
 * quote the balance right after the amount.
 *
 * @return array{amount: float|null, position: int|null, matched: string}
 */
function ledger_parse_amount_field(string $text): array
{
    $candidates = [];

    // Currency-anchored amounts are the most reliable.
    $currencyPatterns = [
        '/\b(?:ETB|Birr|BR)\s*[:\-]?\s*([\d][\d,\.\s]{0,15})/i',
        '/([\d][\d,\.\s]{0,15})\s*\b(?:ETB|Birr|BR)\b/i',
    ];

    foreach ($currencyPatterns as $pattern) {
        if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[1] as $match) {
                $candidates[] = [
                    'raw'      => $match[0],
                    'position' => $match[1],
                    'weight'   => 100,
                ];
            }
        }
    }

    // Fall back to any standalone number that looks like money.
    if (!$candidates) {
        $pattern = '/(?<![\d.,])(\d{1,3}(?:[,\s]\d{3})*(?:\.\d{1,2})?|\d+(?:\.\d{1,2})?)(?![\d.,%])/i';

        if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[1] as $match) {
                $candidates[] = [
                    'raw'      => $match[0],
                    'position' => $match[1],
                    'weight'   => 50,
                ];
            }
        }
    }

    $best = null;

    foreach ($candidates as $candidate) {
        $amount = ledger_parse_amount($candidate['raw']);

        if ($amount === null) {
            continue;
        }

        $around = substr($text, max(0, $candidate['position'] - 26), 60);

        // Ignore amounts that belong to a balance.
        if (preg_match('/balance|remaining|available/i', $around)) {
            continue;
        }

        // A bare four-digit number is far more likely a year than an amount.
        if (preg_match('/^\s*\d{4}$/', trim($candidate['raw']))) {
            $yearContext = substr($text, max(0, $candidate['position'] - 12), 30);

            if (preg_match('/(19|20)\d{2}/', $yearContext) || preg_match('/date|year/i', $yearContext)) {
                continue;
            }
        }

        $weight = $candidate['weight'];

        // Prefer the amount closest to a transaction verb.
        if (preg_match('/received|sent|transferred|withdraw|deposit|purchase|paid|amount|birr|etb/i', $around)) {
            $weight += 40;
        }

        if ($amount < 1) {
            continue;
        }

        if ($best === null || $weight > $best['weight']) {
            $best = [
                'amount'   => $amount,
                'position' => $candidate['position'],
                'matched'  => trim($candidate['raw']),
                'weight'   => $weight,
            ];
        }
    }

    return [
        'amount'   => $best['amount'] ?? null,
        'position' => $best['position'] ?? null,
        'matched'  => $best['matched'] ?? '',
    ];
}

/**
 * Parse raw text into transaction fields.
 *
 * @return array
 */
function ledger_parse_text(string $raw): array
{
    $text = $raw ?? '';
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;

    $flat = trim(preg_replace('/\s*\n\s*/', ' ', $text) ?? $text);

    $amountField = ledger_parse_amount_field($flat);
    $direction   = ledger_parse_direction($flat, $amountField['position']);
    $nameField   = ledger_parse_name($flat, $direction['direction']);
    $date        = ledger_parse_date($flat);
    $txnId       = ledger_parse_txn_id($flat);
    $channel     = ledger_parse_channel($flat);

    // A receipt with no explicit verb still tells us the direction: money
    // "from" someone arrived, money "to" someone left.
    if ($direction['direction'] === null && $nameField['source'] !== null) {
        $direction['direction'] = $nameField['source'] === 'from' ? 'in' : 'out';
        $direction['keyword']   = 'inferred from "' . $nameField['source'] . '"';
    }

    // Confidence reflects how much of the transaction we could pin down.
    $confidence = 0;

    if ($amountField['amount'] !== null) {
        $confidence += 40;
    }

    if ($direction['direction'] !== null) {
        $confidence += 25;
    }

    if ($date !== null) {
        $confidence += 20;
    }

    if ($nameField['name'] !== '') {
        $confidence += 10;
    }

    if ($txnId !== '') {
        $confidence += 5;
    }

    return [
        'amount'      => $amountField['amount'],
        'direction'   => $direction['direction'],
        'person_name' => $nameField['name'],
        'txn_date'    => $date ?? date('Y-m-d'),
        'date_found'  => $date !== null,
        'txn_id'      => $txnId,
        'channel'     => $channel,
        'confidence'  => min(100, $confidence),
        'amount_raw'  => $amountField['matched'],
        'signal'      => $direction['keyword'],
        'raw_text'    => trim($raw ?? ''),
    ];
}
