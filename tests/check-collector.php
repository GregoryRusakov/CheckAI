<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/database.php';
require dirname(__DIR__) . '/src/collector.php';

function expectCollector(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = openDatabase();
$directory = sys_get_temp_dir() . '/checkai-collector-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Cannot create the test log directory.');
}
$log = $directory . '/access.log';
$line = static fn (string $path, string $agent): string =>
    "192.0.2.1 - - [01/Dec/2026:12:34:56 +0500] \"GET $path HTTP/1.1\" 200 42 \"-\" \"$agent\"\n";
$partialLine = $line('/second', 'testbot');
$split = intdiv(strlen($partialLine), 2);
file_put_contents($log, $line('/first?secret=1', 'TESTBOT-LONG') . $line('/ignored', 'browser') . substr($partialLine, 0, $split));
$db->prepare('UPDATE settings SET log_root = ? WHERE id = 1')->execute([$directory]);
$db->prepare('INSERT INTO sites (domain, log_path) VALUES (?, ?)')->execute(['test.example', 'access.log']);
$db->exec("INSERT INTO companies (name) VALUES ('Test Company')");
$company = (int) $db->lastInsertId();
$addBot = $db->prepare('INSERT INTO bots (company_id, bot_type_id, name) VALUES (?, 4, ?)');
$addBot->execute([$company, 'Test short']);
$short = (int) $db->lastInsertId();
$addBot->execute([$company, 'Test long']);
$long = (int) $db->lastInsertId();
$addSignature = $db->prepare('INSERT INTO bot_signatures (bot_id, pattern) VALUES (?, ?)');
$addSignature->execute([$short, 'testbot']);
$addSignature->execute([$long, 'testbot-long']);

$first = collectLogs($db);
expectCollector($first['added'] === 1 && $first['errors'] === 0, 'Initial collection must add exactly one matching request.');
$request = $db->query('SELECT bot_id, requested_at_utc, request_path, http_status, source_ip FROM requests')->fetch();
expectCollector((int) $request['bot_id'] === $long, 'The longest matching signature must win, ignoring case.');
expectCollector($request['requested_at_utc'] === '2026-12-01T07:34:56Z', 'Log time must be converted to UTC.');
expectCollector($request['request_path'] === '/first' && (int) $request['http_status'] === 200, 'The path and status must be parsed without the query string.');
expectCollector($request['source_ip'] === ipKey('192.0.2.1'), 'The source IP must be recorded.');
expectCollector(collectLogs($db)['added'] === 0, 'A repeated collection must not duplicate requests.');

file_put_contents($log, substr($partialLine, $split), FILE_APPEND);
expectCollector(collectLogs($db)['added'] === 1, 'A partial log line must be collected once it is complete.');
expectCollector(rename($log, $directory . '/access.log.1'), 'Cannot rotate the test log.');
file_put_contents($log, $line('/rotated', 'testbot'));
expectCollector(collectLogs($db)['added'] === 1, 'A new log file after rotation must be read from the beginning.');
expectCollector(collectLogs($db)['added'] === 0, 'The rotated log must not be collected twice.');
expectCollector((int) $db->query('SELECT COUNT(*) FROM requests')->fetchColumn() === 3, 'Unexpected number of collected requests.');

echo "Log collection is valid.\n";
