<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/database.php';

function expectWeb(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, body: string} */
function webRequest(string $path, array &$cookies, ?array $form = null): array
{
    $headers = ['Connection: close'];
    if ($cookies) {
        $headers[] = 'Cookie: ' . implode('; ', $cookies);
    }
    $options = ['method' => $form === null ? 'GET' : 'POST', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 5];
    if ($form !== null) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $options['content'] = http_build_query($form);
    }
    $options['header'] = implode("\r\n", $headers);
    $body = @file_get_contents('http://127.0.0.1' . $path, false, stream_context_create(['http' => $options]));
    if ($body === false || !isset($http_response_header[0])) {
        throw new RuntimeException('The web server did not respond.');
    }
    foreach ($http_response_header as $header) {
        if (preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i', $header, $match)) {
            $cookies[$match[1]] = $match[1] . '=' . $match[2];
        }
    }
    preg_match('~^HTTP/\S+ (\d{3})~', $http_response_header[0], $status);
    return ['status' => (int) ($status[1] ?? 0), 'body' => $body];
}

function csrfToken(string $body): string
{
    expectWeb((bool) preg_match('/name="csrf" value="([a-f0-9]+)"/', $body, $match), 'A CSRF token is missing.');
    return $match[1];
}

$db = openDatabase();
$insert = $db->prepare('INSERT INTO users (login, password_hash, role, created_at_utc) VALUES (?, ?, ?, ?)');
$password = 'test-password-123';
$hash = password_hash($password, PASSWORD_DEFAULT);
$insert->execute(['test-admin', $hash, 'admin', '2026-01-01T00:00:00Z']);
$adminId = (int) $db->lastInsertId();
$db->prepare('UPDATE users SET report_filters = ? WHERE id = ?')->execute([
    json_encode(['period_from' => '2020-01-01', 'period_to' => '2020-01-02', 'verified' => '1']),
    $adminId,
]);
$insert->execute(['test-user', $hash, 'user', '2026-01-01T00:00:00Z']);

$admin = [];
$page = null;
for ($attempt = 0; $attempt < 20; $attempt++) {
    try {
        $page = webRequest('/', $admin);
        break;
    } catch (RuntimeException $error) {
        usleep(250000);
    }
}
expectWeb($page !== null && $page['status'] === 200 && str_contains($page['body'], 'name="password"'), 'The web server must show the login page.');
$login = webRequest('/', $admin, ['csrf' => csrfToken($page['body']), 'login' => 'test-admin', 'password' => $password]);
expectWeb($login['status'] === 303, 'The administrator must be able to sign in.');
$timezone = new DateTimeZone($db->query('SELECT report_timezone FROM settings WHERE id = 1')->fetchColumn());
$today = (new DateTimeImmutable('today', $timezone))->format('Y-m-d');
$expectPeriod = static function (array $page, string $from, string $to): void {
    expectWeb((bool) preg_match('/name="from" value="' . preg_quote($from, '/') . '"/', $page['body']), 'The period start is incorrect.');
    expectWeb((bool) preg_match('/name="to" value="' . preg_quote($to, '/') . '"/', $page['body']), 'The period end is incorrect.');
};
$page = webRequest('/', $admin);
$expectPeriod($page, $today, $today);
$page = webRequest('/?view=charts', $admin);
$expectPeriod($page, $today, $today);
$page = webRequest('/?view=charts&from=2020-01-01&to=2020-01-02', $admin);
$expectPeriod($page, '2020-01-01', '2020-01-02');
$page = webRequest('/', $admin);
$expectPeriod($page, '2020-01-01', '2020-01-02');
$logout = webRequest('/', $admin, ['csrf' => csrfToken($page['body']), 'action' => 'logout']);
expectWeb($logout['status'] === 303, 'The administrator must be able to sign out.');
$page = webRequest('/', $admin);
$login = webRequest('/', $admin, ['csrf' => csrfToken($page['body']), 'login' => 'test-admin', 'password' => $password]);
expectWeb($login['status'] === 303, 'The administrator must be able to sign in again.');
$page = webRequest('/', $admin);
$expectPeriod($page, $today, $today);
$page = webRequest('/?view=charts', $admin);
$expectPeriod($page, $today, $today);
$page = webRequest('/?view=settings&tab=users', $admin);
expectWeb($page['status'] === 200 && str_contains($page['body'], 'test-admin'), 'The administrator must be able to open user settings.');
$csrf = csrfToken($page['body']);

$response = webRequest('/', $admin, ['csrf' => $csrf, 'action' => 'save_user_disabled', 'user_id' => $adminId, 'disabled' => '1']);
expectWeb($response['status'] === 303, 'Disabling the last administrator must return to settings.');
$page = webRequest('/?view=settings&tab=users', $admin);
expectWeb(str_contains($page['body'], 'Нельзя отключить единственного активного администратора.'), 'The last administrator must not be disabled.');
$response = webRequest('/', $admin, ['csrf' => csrfToken($page['body']), 'action' => 'save_user_settings', 'user_id' => $adminId, 'login' => 'test-admin', 'role' => 'user']);
expectWeb($response['status'] === 303, 'Changing the last administrator role must return to settings.');
$page = webRequest('/?view=settings&tab=users', $admin);
expectWeb(str_contains($page['body'], 'Нельзя отключить или изменить тип единственного активного администратора.'), 'The last administrator must keep the admin role.');
expectWeb((int) $db->query("SELECT COUNT(*) FROM users WHERE login = 'test-admin' AND role = 'admin' AND disabled = 0")->fetchColumn() === 1, 'The last administrator was changed in the database.');

$user = [];
$page = webRequest('/', $user);
$badLogin = webRequest('/', $user, ['csrf' => csrfToken($page['body']), 'login' => 'test-user', 'password' => 'wrong-password']);
expectWeb($badLogin['status'] === 401, 'An incorrect password must be rejected.');
$login = webRequest('/', $user, ['csrf' => csrfToken($badLogin['body']), 'login' => 'test-user', 'password' => $password]);
expectWeb($login['status'] === 303, 'The regular user must be able to sign in.');
$page = webRequest('/?view=settings&tab=users', $user);
expectWeb($page['status'] === 200 && !str_contains($page['body'], 'Сайты, боты и автосбор'), 'A regular user must not see administrator settings.');
$response = webRequest('/', $user, ['csrf' => csrfToken($page['body']), 'action' => 'create_user', 'new_login' => 'unauthorized', 'role' => 'admin']);
expectWeb($response['status'] === 403, 'A regular user must not be able to create an administrator.');
expectWeb((int) $db->query("SELECT COUNT(*) FROM users WHERE login = 'unauthorized'")->fetchColumn() === 0, 'An unauthorized account was created.');

$db->exec("INSERT INTO sites (domain, log_path) VALUES ('report.example', 'report.log'), ('other.example', 'other.log')");
$siteId = (int) $db->query("SELECT id FROM sites WHERE domain = 'report.example'")->fetchColumn();
$otherSiteId = (int) $db->query("SELECT id FROM sites WHERE domain = 'other.example'")->fetchColumn();
$db->exec("INSERT INTO companies (name) VALUES ('Report Test Company')");
$companyId = (int) $db->lastInsertId();
$addBot = $db->prepare('INSERT INTO bots (company_id, bot_type_id, name) VALUES (?, ?, ?)');
$addBot->execute([$companyId, 1, 'Report Alpha']);
$alphaId = (int) $db->lastInsertId();
$addBot->execute([$companyId, 2, 'Report Beta']);
$betaId = (int) $db->lastInsertId();
$addRequest = $db->prepare("INSERT INTO requests (site_id, bot_id, requested_at_utc, method, request_path, http_status) VALUES (?, ?, '2026-12-08T12:00:00Z', 'GET', '/test', ?)");
foreach ([[$siteId, $alphaId, 200], [$siteId, $alphaId, 200], [$siteId, $betaId, 200], [$siteId, $betaId, 404], [$otherSiteId, $alphaId, 200]] as $request) {
    $addRequest->execute($request);
}
$reportQuery = "site=$siteId&from=2026-12-08&to=2026-12-08&filters_set=1&ok=1&bot_type=";
$page = webRequest('/?' . $reportQuery . '&site_sort=hits_desc', $admin);
expectWeb($page['status'] === 200 && str_contains($page['body'], 'запросов от 2 ботов'), 'The site report must count only matching requests and bots.');
$document = new DOMDocument();
@$document->loadHTML('<?xml encoding="UTF-8">' . $page['body']);
$xpath = new DOMXPath($document);
$rows = $xpath->query('//table[contains(@class, "ledger--types")]/tbody/tr');
expectWeb($rows->length === 2 && str_contains($rows->item(0)->textContent, 'Report Alpha'), 'The site report must sort bots by total hits.');
$cells = $xpath->query('./td', $rows->item(0));
expectWeb($cells->length === 6 && trim($cells->item(1)->textContent) === '2' && trim($cells->item(2)->textContent) === '2' && trim($cells->item(3)->textContent) === '0', 'The bot row must show totals and counts in the correct type columns.');
$typeLink = $xpath->query('.//a', $cells->item(2))->item(0)->getAttribute('href');
expectWeb(str_contains($typeLink, "site=$siteId") && str_contains($typeLink, "company=$companyId") && str_contains($typeLink, "bot=$alphaId") && str_contains($typeLink, 'bot_type=1'), 'A type count must link to the bot with its site and type filters.');
expectWeb($xpath->query('.//a', $cells->item(3))->length === 0, 'A zero count must not be a link.');
$sortLink = $xpath->query('//table[contains(@class, "ledger--types")]/thead//a')->item(1)->getAttribute('href');
expectWeb(str_contains($sortLink, "site=$siteId") && str_contains($sortLink, 'site_sort=hits_asc'), 'Sorting must keep the selected site.');
$page = webRequest($typeLink, $admin);
expectWeb(str_contains($page['body'], 'Страницы бота Report Alpha'), 'A type count must open the bot pages.');
$page = webRequest('/?' . $reportQuery . '&site_sort=type_2_desc', $admin);
expectWeb(strpos($page['body'], 'Report Beta</a>') < strpos($page['body'], 'Report Alpha</a>'), 'Sorting by type must use the counts in that column.');
$page = webRequest('/?' . str_replace('bot_type=', 'bot_type=1', $reportQuery), $admin);
expectWeb(str_contains($page['body'], 'Поставщики ботов') && str_contains($page['body'], 'Report Test Company'), 'Selecting one bot type must retain the supplier report.');

$insert->execute(['second-admin', $hash, 'admin', '2026-01-01T00:00:00Z']);
$secondAdminId = (int) $db->lastInsertId();
$page = webRequest('/?view=settings&tab=users', $admin);
$response = webRequest('/', $admin, ['csrf' => csrfToken($page['body']), 'action' => 'save_user_disabled', 'user_id' => $secondAdminId, 'disabled' => '1']);
expectWeb($response['status'] === 303, 'An additional administrator must be possible to disable.');
expectWeb((int) $db->query("SELECT disabled FROM users WHERE login = 'second-admin'")->fetchColumn() === 1, 'The additional administrator was not disabled.');
$disabled = [];
$page = webRequest('/', $disabled);
$login = webRequest('/', $disabled, ['csrf' => csrfToken($page['body']), 'login' => 'second-admin', 'password' => $password]);
expectWeb($login['status'] === 403, 'A disabled account must not be able to sign in.');

echo "Web startup and access are valid.\n";
