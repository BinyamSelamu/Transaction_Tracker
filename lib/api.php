<?php
/**
 * Ledger — shared API helpers.
 */

function ledger_json_input(): array
{
    $raw = file_get_contents('php://input') ?: '';
    $data = json_decode($raw, true);

    if (is_array($data)) {
        return $data;
    }

    // Fall back to form-encoded bodies.
    return $_POST;
}

function ledger_send(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');

    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ledger_ok(array $payload = []): void
{
    ledger_send(['ok' => true] + $payload);
}

function ledger_fail(string $message, int $status = 400, array $errors = []): void
{
    ledger_send([
        'ok'      => false,
        'message' => $message,
        'errors'  => (object) $errors,
    ], $status);
}

function ledger_method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

/**
 * Validate and normalise a transaction payload.
 *
 * @return array{0: array<string,mixed>, 1: array<string,string>}
 */
function ledger_validate_transaction(array $input): array
{
    $errors = [];
    $clean  = [];

    $name = trim((string) ($input['person_name'] ?? ''));

    if ($name === '') {
        $errors['person_name'] = 'Enter a name.';
    } elseif (mb_strlen($name) > 100) {
        $errors['person_name'] = 'That name is too long.';
    }

    $amount = $input['amount'] ?? '';
    $amount = is_numeric($amount) ? round((float) $amount, 2) : null;

    if ($amount === null || $amount <= 0) {
        $errors['amount'] = 'Enter an amount greater than zero.';
    } elseif ($amount > 100000000) {
        $errors['amount'] = 'That amount looks too large.';
    }

    $direction = strtolower(trim((string) ($input['direction'] ?? '')));

    if (!in_array($direction, ['in', 'out'], true)) {
        $errors['direction'] = 'Choose money in or money out.';
    }

    $date = trim((string) ($input['txn_date'] ?? ''));
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : '';

    if ($date === '') {
        $errors['txn_date'] = 'Choose a date.';
    } elseif (!checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
        $errors['txn_date'] = 'That date is not valid.';
    }

    $channel = strtolower(trim((string) ($input['channel'] ?? 'other')));

    if (!in_array($channel, ledger_channels(), true)) {
        $channel = 'other';
    }

    $txnId = trim((string) ($input['txn_id'] ?? ''));

    if (mb_strlen($txnId) > 60) {
        $errors['txn_id'] = 'That transaction ID is too long.';
    }

    $category = trim((string) ($input['category'] ?? ''));

    if (mb_strlen($category) > 40) {
        $category = mb_substr($category, 0, 40);
    }

    $notes = trim((string) ($input['notes'] ?? ''));

    if (mb_strlen($notes) > 1000) {
        $notes = mb_substr($notes, 0, 1000);
    }

    $source = strtolower(trim((string) ($input['source'] ?? 'manual')));

    if (!in_array($source, ['manual', 'ocr', 'sms'], true)) {
        $source = 'manual';
    }

    $clean = [
        'person_name' => $name,
        'amount'      => $amount,
        'direction'   => $direction,
        'txn_date'    => $date,
        'txn_id'      => $txnId,
        'channel'     => $channel,
        'category'    => $category,
        'notes'       => $notes,
        'source'      => $source,
        'raw_text'    => mb_substr(trim((string) ($input['raw_text'] ?? '')), 0, 4000),
    ];

    return [$clean, $errors];
}
