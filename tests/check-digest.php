<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/digest.php';

function expectDigest(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE settings (id INTEGER, report_timezone TEXT, digest_directory TEXT);
    INSERT INTO settings VALUES (1, 'UTC', '');
    CREATE TABLE sites (id INTEGER, domain TEXT, archived INTEGER);
    INSERT INTO sites VALUES (1, 'first.example', 0), (2, 'second.example', 0), (3, 'third.example', 0);
    CREATE TABLE bot_types (id INTEGER, name TEXT);
    INSERT INTO bot_types VALUES (1, 'Training'), (2, 'Search');
    CREATE TABLE companies (id INTEGER, disabled INTEGER);
    INSERT INTO companies VALUES (1, 0);
    CREATE TABLE bots (id INTEGER, company_id INTEGER, bot_type_id INTEGER, disabled INTEGER, archived INTEGER);
    INSERT INTO bots VALUES (1, 1, 1, 0, 0), (2, 1, 2, 0, 0);
    CREATE TABLE bot_ip_ranges (bot_id INTEGER, first_ip TEXT, last_ip TEXT);
    INSERT INTO bot_ip_ranges VALUES (1, 'c0000201', 'c0000201'), (2, 'c0000201', 'c0000201');
    CREATE TABLE requests (site_id INTEGER, bot_id INTEGER, requested_at_utc TEXT, http_status INTEGER, source_ip TEXT);
    INSERT INTO requests VALUES
        (1, 1, '2026-12-13T10:00:00Z', 200, 'c0000201'),
        (1, 1, '2026-12-13T11:00:00Z', 200, 'c0000201'),
        (2, 2, '2026-12-13T12:00:00Z', 200, 'c0000201'),
        (2, 1, '2026-12-13T12:00:00Z', 404, 'c0000201'),
        (2, 1, '2026-12-13T12:00:00Z', 200, 'c0000202'),
        (2, 1, '2026-12-14T00:00:00Z', 200, 'c0000201');");

$directory = sys_get_temp_dir() . '/checkai-digest-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Cannot create the test digest directory.');
}
$result = generateDailyDigest($db, new DateTimeImmutable('2026-12-14 03:00:00', new DateTimeZone('UTC')), $directory);
$content = file_get_contents($result['path']);
expectDigest($content !== false, 'The digest must be readable.');
$newline = PHP_EOL;
expectDigest(str_contains($content, 'first.example — всего: 2 посещений ИИ-ботов' . $newline . '  Training: 2' . $newline . '  Search: 0'), 'The first site counts are incorrect.');
expectDigest(str_contains($content, 'second.example — всего: 1 посещений ИИ-ботов' . $newline . '  Training: 0' . $newline . '  Search: 1'), 'The second site must not inherit the first site counts.');
expectDigest(str_contains($content, 'third.example — всего: 0 посещений ИИ-ботов' . $newline . '  Training: 0' . $newline . '  Search: 0'), 'A site without requests must have zero counts.');
expectDigest(str_contains($content, 'Итого по всем сайтам — 3 посещений ИИ-ботов' . $newline . '  Training: 2' . $newline . '  Search: 1'), 'The overall total and type counts are incorrect.');
expectDigest($result['total'] === 3, 'The returned total is incorrect.');

echo "Daily digest is valid.\n";
