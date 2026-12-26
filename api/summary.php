<?php
/**
 * Ledger — summary API.
 *
 * Returns money in, money out and the net balance for a period, plus a
 * day-by-day breakdown so the same data can be read daily, weekly or monthly.
 */

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/api.php';
require_once __DIR__ . '/../lib/periods.php';

try {
    $periodKey = (string) ($_GET['period'] ?? 'month');
    $period    = ledger_period(
        $periodKey,
        $_GET['start'] ?? null,
        $_GET['end'] ?? null
    );

    $previous = ledger_previous_period($period);

    ledger_ok([
        'period'   => [
            'key'       => $period['key'],
            'label'     => $period['label'],
            'range'     => ledger_range_label($period['start'], $period['end']),
            'start'     => $period['start'],
            'end'       => $period['end'],
        ],
        'totals'   => ledger_totals($period['start'], $period['end']),
        'previous' => ledger_totals($previous['start'], $previous['end']),
        'daily'    => ledger_daily_breakdown($period['start'], $period['end']),
        'channels' => ledger_channel_breakdown($period['start'], $period['end']),
        'balance'  => [
            'opening' => (float) ledger_setting('opening_balance', '0'),
            'current' => ledger_current_balance(),
        ],
    ]);
} catch (Throwable $e) {
    error_log('Ledger summary error: ' . $e->getMessage());
    ledger_fail('Could not build the summary.', 500);
}

/**
 * Money in, money out and net for a date range.
 */
function ledger_totals(?string $start, ?string $end): array
{
    $where  = [];
    $params = [];

    if ($start !== null) {
        $where[]  = 'txn_date >= ?';
        $params[] = $start;
    }

    if ($end !== null) {
        $where[]  = 'txn_date <= ?';
        $params[] = $end;
    }

    $sql = 'SELECT
                COALESCE(SUM(CASE WHEN direction = \'in\'  THEN amount ELSE 0 END), 0) AS money_in,
                COALESCE(SUM(CASE WHEN direction = \'out\' THEN amount ELSE 0 END), 0) AS money_out,
                COUNT(*) AS entries
            FROM transactions';

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $statement = ledger_db()->prepare($sql);
    $statement->execute($params);
    $row = $statement->fetch();

    $moneyIn  = round((float) $row['money_in'], 2);
    $moneyOut = round((float) $row['money_out'], 2);

    return [
        'in'     => $moneyIn,
        'out'    => $moneyOut,
        'net'    => round($moneyIn - $moneyOut, 2),
        'count'  => (int) $row['entries'],
    ];
}

/**
 * One row per day that has activity, plus the running balance.
 */
function ledger_daily_breakdown(?string $start, ?string $end): array
{
    $where  = [];
    $params = [];

    if ($start !== null) {
        $where[]  = 'txn_date >= ?';
        $params[] = $start;
    }

    if ($end !== null) {
        $where[]  = 'txn_date <= ?';
        $params[] = $end;
    }

    $sql = 'SELECT txn_date,
                   COALESCE(SUM(CASE WHEN direction = \'in\'  THEN amount ELSE 0 END), 0) AS money_in,
                   COALESCE(SUM(CASE WHEN direction = \'out\' THEN amount ELSE 0 END), 0) AS money_out,
                   COUNT(*) AS entries
            FROM transactions';

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' GROUP BY txn_date ORDER BY txn_date ASC';

    $statement = ledger_db()->prepare($sql);
    $statement->execute($params);

    $rows       = $statement->fetchAll();
    $breakdown  = [];
    $running    = ledger_balance_before($start);

    foreach ($rows as $row) {
        $moneyIn  = round((float) $row['money_in'], 2);
        $moneyOut = round((float) $row['money_out'], 2);
        $running  = round($running + $moneyIn - $moneyOut, 2);

        $breakdown[] = [
            'date'    => $row['txn_date'],
            'in'      => $moneyIn,
            'out'     => $moneyOut,
            'net'     => round($moneyIn - $moneyOut, 2),
            'count'   => (int) $row['entries'],
            'balance' => $running,
        ];
    }

    return $breakdown;
}

/**
 * Totals split by channel.
 */
function ledger_channel_breakdown(?string $start, ?string $end): array
{
    $where  = [];
    $params = [];

    if ($start !== null) {
        $where[]  = 'txn_date >= ?';
        $params[] = $start;
    }

    if ($end !== null) {
        $where[]  = 'txn_date <= ?';
        $params[] = $end;
    }

    $sql = 'SELECT channel,
                   COALESCE(SUM(CASE WHEN direction = \'in\'  THEN amount ELSE 0 END), 0) AS money_in,
                   COALESCE(SUM(CASE WHEN direction = \'out\' THEN amount ELSE 0 END), 0) AS money_out,
                   COUNT(*) AS entries
            FROM transactions';

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' GROUP BY channel';

    $statement = ledger_db()->prepare($sql);
    $statement->execute($params);

    $result = [];

    foreach (ledger_channels() as $channel) {
        $result[$channel] = [
            'label'   => ledger_channel_label($channel),
            'in'      => 0.0,
            'out'     => 0.0,
            'net'     => 0.0,
            'count'   => 0,
        ];
    }

    foreach ($statement->fetchAll() as $row) {
        $channel = $row['channel'];

        if (!isset($result[$channel])) {
            $result[$channel] = [
                'label' => ledger_channel_label($channel),
                'in'    => 0.0,
                'out'   => 0.0,
                'net'   => 0.0,
                'count' => 0,
            ];
        }

        $moneyIn  = round((float) $row['money_in'], 2);
        $moneyOut = round((float) $row['money_out'], 2);

        $result[$channel]['in']    = $moneyIn;
        $result[$channel]['out']   = $moneyOut;
        $result[$channel]['net']   = round($moneyIn - $moneyOut, 2);
        $result[$channel]['count'] = (int) $row['entries'];
    }

    return $result;
}

/**
 * The balance carried into a period.
 */
function ledger_balance_before(?string $start): float
{
    $opening = (float) ledger_setting('opening_balance', '0');

    if ($start === null) {
        return $opening;
    }

    $statement = ledger_db()->prepare(
        "SELECT COALESCE(SUM(CASE WHEN direction = 'in'  THEN amount ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0)
         FROM transactions WHERE txn_date < ?"
    );
    $statement->execute([$start]);

    return round($opening + (float) $statement->fetchColumn(), 2);
}

/**
 * Balance right now.
 */
function ledger_current_balance(): float
{
    $statement = ledger_db()->query(
        "SELECT COALESCE(SUM(CASE WHEN direction = 'in'  THEN amount ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0)
         FROM transactions"
    );

    return round((float) ledger_setting('opening_balance', '0') + (float) $statement->fetchColumn(), 2);
}
