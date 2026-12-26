<?php
/**
 * Ledger — smart entry parser.
 *
 * Takes raw text (a pasted SMS, a pasted receipt, or the output of OCR) and
 * returns the transaction fields it could recognise. Nothing is saved here;
 * the browser fills the form so the values can be checked before saving.
 */

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/api.php';
require_once __DIR__ . '/../lib/parser.php';

if (ledger_method() !== 'POST') {
    ledger_fail('Use POST.', 405);
}

$input  = ledger_json_input();
$text   = (string) ($input['text'] ?? '');

if (trim($text) === '') {
    ledger_fail('There is no text to read.', 422);
}

if (mb_strlen($text) > 20000) {
    $text = mb_substr($text, 0, 20000);
}

$parsed = ledger_parse_text($text);

ledger_ok([
    'parsed'  => $parsed,
    'fields'  => [
        'person_name' => $parsed['person_name'],
        'amount'      => $parsed['amount'],
        'direction'   => $parsed['direction'],
        'txn_date'    => $parsed['txn_date'],
        'txn_id'      => $parsed['txn_id'],
        'channel'     => $parsed['channel'],
    ],
    'missing' => array_values(array_filter([
        $parsed['amount'] === null ? 'amount' : null,
        $parsed['direction'] === null ? 'direction' : null,
        $parsed['txn_date'] === null ? 'txn_date' : null,
    ])),
]);
