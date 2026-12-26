<?php
/**
 * Ledger — demo data.
 *
 *   php seed-demo.php          add sample transactions
 *   php seed-demo.php --clear  remove every sample transaction
 *
 * Sample rows are tagged with the category "Demo" so they are easy to spot
 * and easy to remove.
 */

require_once __DIR__ . '/lib/db.php';

$pdo = ledger_db();

if (in_array('--clear', $argv, true)) {
    $statement = $pdo->prepare("DELETE FROM transactions WHERE category = 'Demo'");
    $statement->execute();

    echo 'Removed ' . $statement->rowCount() . " demo transactions.\n";
    exit;
}

$rows = [
    ['Abel Tadesse',        1500.00, 'in',  'telebirr', 'Salary',      'FT2301001'],
    ['Mulugeta Coffee',      120.00, 'out', 'cbe',      'Food & Drink','FT2301002'],
    ['Ethio Telecom',          50.00, 'out', 'telebirr', 'Airtime & Data', 'FT2301003'],
    ['Sara Mulugeta',       2500.00, 'in',  'cbe',      'Transfer',    'FT2301004'],
    ['Dawit Bekele',         800.00, 'out', 'cbe',      'Transport',   'FT2301005'],
    ['Meron Gebre',          300.00, 'in',  'telebirr', 'Transfer',    'FT2301006'],
    ['Shiro Coffee Shop',     85.50, 'out', 'telebirr', 'Food & Drink','FT2301007'],
    ['Bekele Transport',     320.00, 'out', 'cbe',      'Transport',   'FT2301008'],
    ['Hana Abera',          1200.00, 'in',  'telebirr', 'Transfer',    'FT2301009'],
    ['City Pharmacy',        240.75, 'out', 'cbe',      'Health',      'FT2301010'],
    ['Meron Gebre',          450.00, 'in',  'telebirr', 'Transfer',    'FT2301011'],
    ['Adey Supermarket',     612.30, 'out', 'cbe',      'Shopping',    'FT2301012'],
    ['Ethio Telecom',         50.00, 'out', 'telebirr', 'Airtime & Data', 'FT2301013'],
    ['Tigray Cash Deposit', 2000.00, 'in',  'telebirr', 'Transfer',    'FT2301014'],
    ['Mesfin Family',        600.00, 'out', 'cbe',      'Family',      'FT2301015'],
    ['Kilimanjaro Coffee',    95.00, 'out', 'telebirr', 'Food & Drink','FT2301016'],
    ['Yeshimeka A.',         750.00, 'in',  'cbe',      'Transfer',    'FT2301017'],
    ['Meles Electric',       480.00, 'out', 'cbe',      'Bills & Utilities', 'FT2301018'],
];

// Spread the sample rows across the last 24 days so that daily, weekly and
// monthly reporting all have something to show.
$daysAgo = [0, 0, 1, 1, 2, 3, 3, 4, 5, 6, 8, 9, 10, 12, 13, 15, 17, 20];

$insert = $pdo->prepare(
    'INSERT INTO transactions
        (person_name, amount, direction, txn_date, txn_id, channel, category, notes, source, raw_text, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'manual\', \'\', ?)'
);

foreach ($rows as $index => $row) {
    $date = date('Y-m-d', strtotime('-' . $daysAgo[$index] . ' days'));

    $insert->execute([
        $row[0],
        $row[1],
        $row[2],
        $date,
        $row[5],
        $row[3],
        'Demo',
        $row[4],
        date('Y-m-d H:i:s'),
    ]);
}

echo 'Added ' . count($rows) . " demo transactions.\n";
echo 'Run: php seed-demo.php --clear  to remove them again.' . PHP_EOL;
