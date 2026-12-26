<?php
/**
 * Ledger — transactions API.
 *
 *   GET    /api/transactions.php?...   list (with filters)
 *   POST   /api/transactions.php        create
 *   PUT    /api/transactions.php        update
 *   DELETE /api/transactions.php?id=N   delete
 */

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/api.php';
require_once __DIR__ . '/../lib/periods.php';

$method = ledger_method();

try {
    switch ($method) {

        /* ------------------------------------------------------ LIST */
        case 'GET':
            $where  = [];
            $params = [];

            $from = trim((string) ($_GET['from'] ?? ''));
            $to   = trim((string) ($_GET['to'] ?? ''));

            if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
                $where[]  = 'txn_date >= ?';
                $params[] = $from;
            }

            if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
                $where[]  = 'txn_date <= ?';
                $params[] = $to;
            }

            $channel = trim((string) ($_GET['channel'] ?? ''));

            if ($channel !== '' && $channel !== 'all') {
                $where[]  = 'channel = ?';
                $params[] = $channel;
            }

            $direction = trim((string) ($_GET['direction'] ?? ''));

            if ($direction !== '' && $direction !== 'all') {
                $where[]  = 'direction = ?';
                $params[] = $direction;
            }

            $category = trim((string) ($_GET['category'] ?? ''));

            if ($category !== '' && $category !== 'all') {
                $where[]  = 'category = ?';
                $params[] = $category;
            }

            $search = trim((string) ($_GET['search'] ?? ''));

            if ($search !== '') {
                $where[] = '(person_name LIKE ? OR txn_id LIKE ? OR notes LIKE ? OR category LIKE ?)';
                $like    = '%' . $search . '%';
                $params  = array_merge($params, [$like, $like, $like, $like]);
            }

            $sql = 'SELECT * FROM transactions';

            if ($where) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }

            $sql .= ' ORDER BY txn_date DESC, id DESC LIMIT 2000';

            $statement = ledger_db()->prepare($sql);
            $statement->execute($params);
            $rows = $statement->fetchAll();

            foreach ($rows as &$row) {
                $row['amount']    = (float) $row['amount'];
                $row['channel_label'] = ledger_channel_label($row['channel']);
            }
            unset($row);

            ledger_ok(['transactions' => $rows]);
            break;

        /* ---------------------------------------------------- CREATE */
        case 'POST':
            [$clean, $errors] = ledger_validate_transaction(ledger_json_input());

            if ($errors) {
                ledger_fail('Please correct the highlighted fields.', 422, $errors);
            }

            // Refuse an exact duplicate of a transaction we already hold.
            $duplicate = ledger_db()->prepare(
                'SELECT id FROM transactions
                 WHERE txn_id <> \'\' AND txn_id = ? AND amount = ? AND txn_date = ?
                 LIMIT 1'
            );
            $duplicate->execute([$clean['txn_id'], $clean['amount'], $clean['txn_date']]);

            if ($duplicate->fetchColumn() !== false) {
                ledger_fail('That transaction already exists in your ledger.', 409);
            }

            $statement = ledger_db()->prepare(
                'INSERT INTO transactions
                    (person_name, amount, direction, txn_date, txn_id, channel, category, notes, source, raw_text, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $statement->execute([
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
                'message'     => 'Transaction saved.',
                'id'          => (int) ledger_db()->lastInsertId(),
                'transaction' => ledger_fetch_transaction((int) ledger_db()->lastInsertId()),
            ]);
            break;

        /* ---------------------------------------------------- UPDATE */
        case 'PUT':
            $input = ledger_json_input();
            $id   = (int) ($input['id'] ?? 0);

            if ($id <= 0) {
                ledger_fail('Missing transaction id.');
            }

            if (ledger_fetch_transaction($id) === null) {
                ledger_fail('That transaction no longer exists.', 404);
            }

            [$clean, $errors] = ledger_validate_transaction($input);

            if ($errors) {
                ledger_fail('Please correct the highlighted fields.', 422, $errors);
            }

            $statement = ledger_db()->prepare(
                'UPDATE transactions
                 SET person_name = ?, amount = ?, direction = ?, txn_date = ?,
                     txn_id = ?, channel = ?, category = ?, notes = ?
                 WHERE id = ?'
            );

            $statement->execute([
                $clean['person_name'],
                $clean['amount'],
                $clean['direction'],
                $clean['txn_date'],
                $clean['txn_id'],
                $clean['channel'],
                $clean['category'],
                $clean['notes'],
                $id,
            ]);

            ledger_ok([
                'message'     => 'Transaction updated.',
                'transaction' => ledger_fetch_transaction($id),
            ]);
            break;

        /* ---------------------------------------------------- DELETE */
        case 'DELETE':
            $id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

            if ($id <= 0) {
                ledger_fail('Missing transaction id.');
            }

            $statement = ledger_db()->prepare('DELETE FROM transactions WHERE id = ?');
            $statement->execute([$id]);

            if ($statement->rowCount() === 0) {
                ledger_fail('That transaction no longer exists.', 404);
            }

            ledger_ok(['message' => 'Transaction deleted.']);
            break;

        default:
            ledger_fail('Unsupported method.', 405);
    }
} catch (Throwable $e) {
    error_log('Ledger API error: ' . $e->getMessage());
    ledger_fail('Something went wrong on the server.', 500);
}

/**
 * Fetch one transaction.
 */
function ledger_fetch_transaction(int $id): ?array
{
    $statement = ledger_db()->prepare('SELECT * FROM transactions WHERE id = ?');
    $statement->execute([$id]);
    $row = $statement->fetch();

    if ($row === false) {
        return null;
    }

    $row['amount']        = (float) $row['amount'];
    $row['channel_label'] = ledger_channel_label($row['channel']);

    return $row;
}
