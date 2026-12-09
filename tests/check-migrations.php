<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/database.php';

function expectMigration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function runMigration(): void
{
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/init-db.php'), $status);
    expectMigration($status === 0, 'Database migration failed.');
}

$db = openDatabase();
$db->exec("INSERT INTO users (login, password_hash, role, created_at_utc) VALUES ('migration-user', 'test-hash', 'admin', '2026-01-01T00:00:00Z')");
$db->exec("INSERT INTO sites (domain, log_path) VALUES ('migration.example', 'migration.log')");
$site = (int) $db->lastInsertId();
$bot = (int) $db->query("SELECT id FROM bots WHERE name = 'GPTBot'")->fetchColumn();
$db->prepare("INSERT INTO requests (site_id, bot_id, requested_at_utc, method, request_path, http_status) VALUES (?, ?, '2026-01-01T00:00:00Z', 'GET', '/preserved', 200)")->execute([$site, $bot]);
$db->exec("UPDATE settings SET log_root = '/custom/logs' WHERE id = 1");
$db->exec("UPDATE companies SET description = 'Custom description' WHERE name = 'OpenAI'");

// Recreate the absence of the bot that migration 17 introduced.
$deepseek = (int) $db->query("SELECT b.id FROM bots b JOIN companies c ON c.id = b.company_id WHERE c.name = 'DeepSeek' AND b.name = 'DeepSeek-Harness'")->fetchColumn();
$db->prepare('DELETE FROM bot_ip_ranges WHERE bot_id = ?')->execute([$deepseek]);
$db->prepare('DELETE FROM bot_signatures WHERE bot_id = ?')->execute([$deepseek]);
$db->prepare('DELETE FROM bots WHERE id = ?')->execute([$deepseek]);
$db->exec('PRAGMA user_version = 16');
runMigration();
expectMigration((int) $db->query('PRAGMA user_version')->fetchColumn() === 21, 'Version 16 must migrate to version 21.');
expectMigration((int) $db->query("SELECT COUNT(*) FROM bots WHERE name = 'DeepSeek-Harness'")->fetchColumn() === 1, 'Migration 17 must add the missing bot.');
expectMigration((int) $db->query("SELECT COUNT(*) FROM bot_signatures WHERE pattern = 'deepseek-harness'")->fetchColumn() === 1, 'Migration 17 must add the bot signature.');

// Version 20 already has descriptions: existing edits must survive migration 21.
$db->exec("UPDATE companies SET description = '' WHERE name = 'Amazon'");
$db->exec('PRAGMA user_version = 20');
runMigration();
runMigration();
expectMigration((int) $db->query('PRAGMA user_version')->fetchColumn() === 21, 'Version 20 must migrate to version 21.');
expectMigration((string) $db->query("SELECT description FROM companies WHERE name = 'Amazon'")->fetchColumn() !== '', 'Migration 21 must populate an empty description.');
expectMigration($db->query("SELECT description FROM companies WHERE name = 'OpenAI'")->fetchColumn() === 'Custom description', 'Migration must preserve edited descriptions.');
expectMigration($db->query('SELECT log_root FROM settings WHERE id = 1')->fetchColumn() === '/custom/logs', 'Migration must preserve settings.');
expectMigration((int) $db->query("SELECT COUNT(*) FROM users WHERE login = 'migration-user' AND password_hash = 'test-hash' AND role = 'admin'")->fetchColumn() === 1, 'Migration must preserve users.');
expectMigration((int) $db->query("SELECT COUNT(*) FROM requests r JOIN sites s ON s.id = r.site_id WHERE s.domain = 'migration.example' AND r.request_path = '/preserved'")->fetchColumn() === 1, 'Migration must preserve sites and requests.');

echo "Database migrations are valid.\n";
