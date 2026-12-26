<?php
/**
 * Ledger — settings API.
 *
 * Holds the opening balance, which every running balance is measured from.
 */

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/api.php';

try {
    if (ledger_method() === 'GET') {
        ledger_ok([
            'opening_balance' => (float) ledger_setting('opening_balance', '0'),
        ]);
    }

    if (ledger_method() === 'POST' || ledger_method() === 'PUT') {
        $input   = ledger_json_input();
        $balance = $input['opening_balance'] ?? null;

        if (!is_numeric($balance)) {
            ledger_fail('Enter a valid opening balance.', 422, [
                'opening_balance' => 'Enter a number.',
            ]);
        }

        ledger_set_setting('opening_balance', (string) round((float) $balance, 2));

        ledger_ok([
            'message'         => 'Opening balance saved.',
            'opening_balance' => (float) ledger_setting('opening_balance', '0'),
        ]);
    }

    ledger_fail('Unsupported method.', 405);
} catch (Throwable $e) {
    error_log('Ledger settings error: ' . $e->getMessage());
    ledger_fail('Something went wrong on the server.', 500);
}
