<?php
// JSON API for the FMS evidence portal (XAMPP / Apache + PHP + MySQL).
//
//   GET  api.php?action=status           links, login state, CSRF token
//   POST api.php?action=setup            create the first admin (only when none exist)
//   POST api.php?action=login            {username, password}
//   POST api.php?action=logout
//   POST api.php?action=save             {code, url}            admin only
//   POST api.php?action=delete           {code}                 admin only
//
// POST bodies are JSON. Every POST must send the X-CSRF-Token header from status.

declare(strict_types=1);

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_name('cbahi2027');
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(string $code, string $message, int $status): void
{
    out(['error' => $code, 'message' => $message], $status);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $file = is_file(__DIR__ . '/config.php') ? __DIR__ . '/config.php' : __DIR__ . '/config.sample.php';
    $c = require $file;
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], $c['db_port'], $c['db_name']);
    try {
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        $noDb = strpos($e->getMessage(), 'Unknown database') !== false;
        fail('db_unavailable', $noDb
            ? 'The cbahi2027 database does not exist yet. Import database/schema.sql in phpMyAdmin.'
            : 'Cannot connect to MySQL. Start MySQL in the XAMPP Control Panel and check config.php.', 503);
    }
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

function body(): array
{
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($data) ? $data : [];
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function requireAdmin(): string
{
    if (empty($_SESSION['admin'])) fail('not_signed_in', 'Sign in as an admin to change links.', 401);
    return $_SESSION['admin'];
}

function adminCount(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
}

function validCode(string $code): ?string
{
    $st = db()->prepare('SELECT code FROM codes WHERE code = ?');
    $st->execute([strtoupper(trim($code))]);
    $found = $st->fetchColumn();
    return $found === false ? null : (string) $found;
}

$action = $_GET['action'] ?? 'status';
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrf(), $sent)) fail('bad_token', 'The page is out of date. Reload it and try again.', 403);
} elseif ($action !== 'status') {
    fail('method', 'Use POST for this action.', 405);
}

try {
    switch ($action) {
        case 'status':
            $rows = db()->query("SELECT code, url, DATE_FORMAT(updated_at, '%Y-%m-%dT%H:%i:%sZ') AS updatedAt FROM links ORDER BY code")->fetchAll();
            out([
                'links' => $rows,
                'admin' => $_SESSION['admin'] ?? null,
                'needsSetup' => adminCount() === 0,
                'csrf' => csrf(),
            ]);

        case 'setup':
            if (adminCount() > 0) fail('exists', 'An admin account already exists. Sign in instead.', 409);
            // fall through to account creation
        case 'login':
            $b = body();
            $user = trim((string) ($b['username'] ?? ''));
            $pass = (string) ($b['password'] ?? '');
            if ($action === 'setup') {
                if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $user)) fail('bad_username', 'Use 3 to 64 letters, numbers, dots, dashes or underscores for the username.', 422);
                if (strlen($pass) < 8) fail('weak_password', 'Use a password of at least 8 characters.', 422);
                db()->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)')
                    ->execute([$user, password_hash($pass, PASSWORD_DEFAULT)]);
            } else {
                $st = db()->prepare('SELECT username, password_hash FROM admins WHERE username = ?');
                $st->execute([$user]);
                $row = $st->fetch();
                if (!$row || !password_verify($pass, $row['password_hash'])) {
                    usleep(400000);
                    fail('bad_login', 'Wrong username or password.', 401);
                }
                $user = $row['username'];
            }
            session_regenerate_id(true);
            $_SESSION['admin'] = $user;
            out(['admin' => $user, 'csrf' => csrf()]);

        case 'logout':
            $_SESSION = [];
            session_regenerate_id(true);
            out(['admin' => null, 'csrf' => csrf()]);

        case 'save':
            $who = requireAdmin();
            $b = body();
            $code = validCode((string) ($b['code'] ?? ''));
            $url = trim((string) ($b['url'] ?? ''));
            if (!$code) fail('bad_code', 'Unknown standard code.', 422);
            if (!preg_match('~^https://\S+$~i', $url) || strlen($url) > 2048) fail('bad_url', 'The link must start with https://', 422);
            db()->prepare('INSERT INTO links (code, url, updated_by) VALUES (?, ?, ?)
                           ON DUPLICATE KEY UPDATE url = VALUES(url), updated_by = VALUES(updated_by), updated_at = CURRENT_TIMESTAMP')
                ->execute([$code, $url, $who]);
            out(['ok' => true, 'code' => $code]);

        case 'delete':
            requireAdmin();
            $code = validCode((string) (body()['code'] ?? ''));
            if (!$code) fail('bad_code', 'Unknown standard code.', 422);
            db()->prepare('DELETE FROM links WHERE code = ?')->execute([$code]);
            out(['ok' => true, 'code' => $code]);

        default:
            fail('unknown_action', 'Unknown action.', 404);
    }
} catch (PDOException $e) {
    error_log('cbahi2027 api: ' . $e->getMessage());
    $missing = $e->getCode() === '42S02';
    fail('db_error', $missing
        ? 'The database tables are missing. Import database/schema.sql in phpMyAdmin.'
        : 'Database error. Check the Apache error log.', 500);
}
