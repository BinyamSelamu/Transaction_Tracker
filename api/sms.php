<?php
/**
 * Ledger — SMS webhook.
 *
 * A phone automation (Tasker, MacroDroid, Shortcuts, …) can forward every
 * incoming CBE or Telebirr notification straight into the ledger:
 *
 *   POST https://your-host/api/sms.php
 *   Content-Type: text/plain
 *
 *   You have received 500.00 Birr from Abel Tadesse. Transaction ID: FT23145XYZ
 *
 * The message is parsed and saved as a transaction. Set LEDGER_SMS_TOKEN to
 * require a shared secret:
 *
 *   POST /api/sms.php?token=your-secret
 */

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/api.php';
require_once __DIR__ . '/../lib/parser.php';

if (ledger_method() !== 'POST') {
    ledger_fail('Use POST.', 405);
}

$expected = getenv('LEDGER_SMS_TOKEN') ?: '';
$provided = (string) ($_GET['token'] ?? $_SERVER['HTTP_X_LEDGER_TOKEN'] ?? '');

if ($expected !== '' && !hash_equals($expected, $provided)) {
    ledger_fail('Invalid token.', 403);
}

// The body may be raw text, JSON, or form-encoded.
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$text        = '';

if (stripos($contentType, 'application/json') !== false) {
    $input = ledger_json_input();
    $text  = (string) ($input['text'] ?? $input['message'] ?? $input['body'] ?? '');
} else {
    $text = file_get_contents('php://input') ?: '';
}

if (trim($text) === '') {
    ledger_fail('No message received.', 422);
}

$parsed = ledger_parse_text($text);

if ($parsed['amount'] === null || $parsed['direction'] === null) {
    ledger_fail('Could not read an amount and direction from that message.', 422, [
        'raw' => mb_substr(trim($text), 0, 500),
    ]);
}

$payload = [
    'person_name' => $parsed['person_name'] !== '' ? $parsed['person_name'] : 'Unknown',
    'amount'      => $parsed['amount'],
    'direction'   => $parsed['direction'],
    'txn_date'    => $parsed['txn_date'],
    'txn_id'      => $parsed['txn_id'],
    'channel'     => $parsed['channel'],
    'category'    => '',
    'notes'       => 'Imported from SMS',
    'source'      => 'sms',
    'raw_text'    => $parsed['raw_text'],
];

[$clean, $errors] = ledger_validate_transaction($payload);

if ($errors) {
    ledger_fail('The message did not contain everything needed.', 422, $errors);
}

// Ignore an identical message that has already been recorded.
$statement = ledger_db()->prepare(
    'SELECT id FROM transactions
     WHERE txn_id <> \'\' AND txn_id = ? AND amount = ? AND txn_date = ?
     LIMIT 1'
);
$statement->execute([$clean['txn_id'], $clean['amount'], $clean['txn_date']]);

if ($statement->fetchColumn() !== false) {
    ledger_ok(['message' => 'Already recorded — nothing to do.', 'duplicate' => true]);
}

$insert = ledger_db()->prepare(
    'INSERT INTO transactions
        (person_name, amount, direction, txn_date, txn_id, channel, category, notes, source, raw_text, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);

$insert->execute([
    $clean['person_name'],
    $clean['amount'],
    $clean['direction'],
    $clean['txn_date'],
    $clean['txn_id'],
    $clean['channel'],
    $clean['category'],
    $clean['notes'],
    $clean['source'],
    $clean['raw_text'],
    date('Y-m-d H:i:s'),
]);

ledger_ok([
    'message' => 'Transaction recorded.',
    'id'      => (int) ledger_db()->lastInsertId(),
    'parsed'  => $parsed,
]);
