<?php
/**
 * Ledger — database access.
 *
 * A single SQLite file holds the ledger. The schema is created on first use,
 * so a fresh clone runs with no setup.
 */

function ledger_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dir = __DIR__ . '/../storage';

    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Unable to create the storage directory.');
    }

    $pdo = new PDO('sqlite:' . $dir . '/ledger.sqlite', null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');

    ledger_migrate($pdo);

    return $pdo;
}

function ledger_migrate(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS transactions (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            person_name TEXT    NOT NULL,
            amount      REAL    NOT NULL,
            direction   TEXT    NOT NULL CHECK (direction IN (\'in\', \'out\')),
            txn_date    TEXT    NOT NULL,
            txn_id      TEXT    NOT NULL DEFAULT \'\',
            channel     TEXT    NOT NULL DEFAULT \'cbe\',
            category    TEXT    NOT NULL DEFAULT \'\',
            notes       TEXT    NOT NULL DEFAULT \'\',
            source      TEXT    NOT NULL DEFAULT \'manual\',
            raw_text    TEXT    NOT NULL DEFAULT \'\',
            created_at  TEXT    NOT NULL
        )'
    );

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_txn_date ON transactions (txn_date)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_txn_id   ON transactions (txn_id)');

    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (
        key   TEXT PRIMARY KEY,
        value TEXT NOT NULL
    )');

    $pdo->exec(
        "INSERT OR IGNORE INTO settings (key, value) VALUES ('opening_balance', '0')"
    );
}

/**
 * Read a setting.
 */
function ledger_setting(string $key, string $default = ''): string
{
    $statement = ledger_db()->prepare('SELECT value FROM settings WHERE key = ?');
    $statement->execute([$key]);
    $value = $statement->fetchColumn();

    return $value === false ? $default : (string) $value;
}

/**
 * Write a setting.
 */
function ledger_set_setting(string $key, string $value): void
{
    $statement = ledger_db()->prepare(
        'INSERT INTO settings (key, value) VALUES (?, ?)
         ON CONFLICT (key) DO UPDATE SET value = excluded.value'
    );
    $statement->execute([$key, $value]);
}

/**
 * Valid channel keys.
 */
function ledger_channels(): array
{
    return ['cbe', 'telebirr', 'other'];
}

function ledger_channel_label(string $channel): string
{
    return [
        'cbe'      => 'CBE',
        'telebirr' => 'Telebirr',
        'other'    => 'Other',
    ][$channel] ?? 'Other';
}

function ledger_categories(): array
{
    return [
        'Transfer', 'Salary', 'Food & Drink', 'Transport', 'Airtime & Data',
        'Shopping', 'Bills & Utilities', 'Family', 'Health', 'Education',
        'Business', 'Other',
    ];
}
