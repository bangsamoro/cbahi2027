<?php
// JSON API for the FMS evidence portal (XAMPP / Apache + PHP + MySQL).
//
//   GET  api.php?action=status           links, login state, CSRF token
//   POST api.php?action=setup            create the first admin (only when none exist)
//   POST api.php?action=login            {username, password}
//   POST api.php?action=logout
//   POST api.php?action=save             {code, url}            admin only
//   POST api.php?action=delete           {code}                 admin only
//   GET  api.php?action=standards        enabled standards (add &all=1 as admin for all)
//   POST api.php?action=std_save         {mode: add|edit, code, parent, title, ...}  admin only
//   POST api.php?action=std_toggle       {code, enabled}        admin only
//   POST api.php?action=std_delete       {code}                 admin only
//   POST api.php?action=change_password  {current, new}         signed-in user
//   GET  api.php?action=members          taskforce members with assignments   admin only
//   POST api.php?action=member_save      {id?, name, email, phone, department, site, role, active}  admin only
//   POST api.php?action=member_import    {rows: [{name, email, ...}]}  admin only
//   POST api.php?action=member_assign    {id, codes: [...]}     admin only
//   POST api.php?action=member_password  {id} -> temporary password  admin only
//   POST api.php?action=member_delete    {id}                   admin only
//
// Admins (admins table) sign in with a username and can change everything.
// Taskforce members (members table) sign in with their email and can only
// change folder links for the standards assigned to them. A standard that
// is assigned includes all its sub-standards.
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
    migrate($pdo);
    return $pdo;
}

const SCHEMA_VERSION = 3;

// Brings any older database up to SCHEMA_VERSION without losing links,
// admins or edits. Runs at most once; later requests cost one small query.
function migrate(PDO $pdo): void
{
    try {
        $v = (int) $pdo->query("SELECT v FROM meta WHERE k = 'schema_version'")->fetchColumn();
    } catch (PDOException $e) {
        $v = 0; // meta table missing: database from version 1 of the portal
    }
    if ($v >= SCHEMA_VERSION) return;

    $pdo->query("SELECT GET_LOCK('cbahi2027_migrate', 30)");
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(40) NOT NULL PRIMARY KEY, v VARCHAR(255) NOT NULL)
                    ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $v = (int) $pdo->query("SELECT v FROM meta WHERE k = 'schema_version'")->fetchColumn();
        if ($v >= SCHEMA_VERSION) return;

        $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('codes', $tables, true) || !in_array('links', $tables, true) || !in_array('admins', $tables, true)) {
            fail('db_error', 'The database tables are missing. Import database/schema.sql in phpMyAdmin.', 500);
        }

        if ($v < 2) migrateTo2($pdo);
        if ($v < 3) migrateTo3($pdo);
        $pdo->prepare("INSERT INTO meta (k, v) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")
            ->execute([(string) SCHEMA_VERSION]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('cbahi2027 migrate: ' . $e->getMessage());
        fail('db_error', 'Could not upgrade the database: ' . $e->getMessage(), 500);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('cbahi2027_migrate')");
    }
}

// Version 3: taskforce members and their assigned standards.
function migrateTo3(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS members (
        id            INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name          VARCHAR(120) NOT NULL,
        email         VARCHAR(190) NOT NULL UNIQUE,
        phone         VARCHAR(40)  NULL,
        department    VARCHAR(120) NULL,
        site          VARCHAR(60)  NULL,
        role          VARCHAR(120) NULL,
        active        TINYINT(1)   NOT NULL DEFAULT 1,
        password_hash VARCHAR(255) NULL,
        must_change   TINYINT(1)   NOT NULL DEFAULT 1,
        last_login    TIMESTAMP    NULL,
        created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS member_codes (
        member_id INT         NOT NULL,
        code      VARCHAR(20) NOT NULL,
        PRIMARY KEY (member_id, code),
        CONSTRAINT fk_mc_member FOREIGN KEY (member_id) REFERENCES members (id) ON DELETE CASCADE,
        CONSTRAINT fk_mc_code FOREIGN KEY (code) REFERENCES codes (code) ON UPDATE CASCADE ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

// Version 2: standards are managed in the database.
function migrateTo2(PDO $pdo): void
{
    $cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'codes'")->fetchAll(PDO::FETCH_COLUMN);
    $add = [
        'statement' => 'TEXT NULL',
        'is_ld' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'enabled' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'activity' => 'VARCHAR(255) NULL',
        'shared_by' => 'VARCHAR(255) NULL',
        'survey_result' => 'VARCHAR(2) NULL',
        'survey_comment' => 'TEXT NULL',
        'docs' => 'TEXT NULL',
    ];
    foreach ($add as $col => $def) {
        if (!in_array($col, $cols, true)) $pdo->exec("ALTER TABLE codes ADD COLUMN `$col` $def");
    }
    $fk = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE()
                       AND TABLE_NAME = 'codes' AND CONSTRAINT_NAME = 'fk_codes_parent'")->fetchColumn();
    if (!$fk) {
        $pdo->exec("ALTER TABLE codes ADD CONSTRAINT fk_codes_parent FOREIGN KEY (parent_code) REFERENCES codes (code) ON DELETE CASCADE");
    }

    // Fill the standards from database/standards.json. Version 1 had no way
    // to edit standards, so existing rows are refreshed from the file too
    // (this also repairs text garbled by an import in the wrong character set).
    $seed = json_decode((string) file_get_contents(__DIR__ . '/database/standards.json'), true);
    if (!is_array($seed)) fail('db_error', 'database/standards.json is missing or damaged.', 500);
    $ins = $pdo->prepare("INSERT IGNORE INTO codes (code, parent_code, title, area, is_esr, sort_order, statement, is_ld, enabled,
                              activity, shared_by, survey_result, survey_comment, docs)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?)");
    $upd = $pdo->prepare("UPDATE codes SET title = ?, area = ?, is_esr = ?, statement = COALESCE(statement, ?), is_ld = ?, activity = COALESCE(activity, ?),
                              shared_by = COALESCE(shared_by, ?), survey_result = COALESCE(survey_result, ?),
                              survey_comment = COALESCE(survey_comment, ?), docs = COALESCE(docs, ?)
                          WHERE code = ?");
    $pdo->beginTransaction();
    $order = 0;
    foreach ($seed as $r) {
        $docs = empty($r['docs']) ? null : json_encode($r['docs'], JSON_UNESCAPED_UNICODE);
        $ins->execute([$r['code'], $r['parent'], $r['title'], $r['area'], $r['esr'], ++$order, $r['statement'], $r['ld'],
            $r['activity'] ?? null, $r['shared_by'] ?? null, $r['result'] ?? null, $r['comment'] ?? null, $docs]);
        if ($ins->rowCount() === 0) {
            $upd->execute([$r['title'], $r['area'], $r['esr'], $r['statement'], $r['ld'], $r['activity'] ?? null, $r['shared_by'] ?? null,
                $r['result'] ?? null, $r['comment'] ?? null, $docs, $r['code']]);
        }
    }
    $pdo->commit();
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
    if (empty($_SESSION['admin'])) fail('not_signed_in', 'Sign in as an admin to do this.', 401);
    return $_SESSION['admin'];
}

// The signed-in member, re-read from the database on every call so that
// turning a member off or changing their standards applies at once.
function currentMember(): ?array
{
    if (empty($_SESSION['member'])) return null;
    $st = db()->prepare('SELECT id, name, email, must_change FROM members WHERE id = ? AND active = 1');
    $st->execute([(int) $_SESSION['member']]);
    $m = $st->fetch();
    if (!$m) { unset($_SESSION['member']); return null; }
    $c = db()->prepare('SELECT code FROM member_codes WHERE member_id = ? ORDER BY code');
    $c->execute([$m['id']]);
    $m['codes'] = $c->fetchAll(PDO::FETCH_COLUMN);
    return $m;
}

function memberCanEdit(array $m, string $code): bool
{
    $st = db()->prepare('SELECT 1 FROM member_codes mc JOIN codes c ON c.code = ?
                         WHERE mc.member_id = ? AND (mc.code = c.code OR mc.code = c.parent_code)');
    $st->execute([$code, $m['id']]);
    return (bool) $st->fetchColumn();
}

// Returns who is changing a link, or stops with an error.
function requireLinkEditor(string $code): string
{
    if (!empty($_SESSION['admin'])) return $_SESSION['admin'];
    $m = currentMember();
    if (!$m) fail('not_signed_in', 'Sign in to change links.', 401);
    if ($m['must_change']) fail('must_change', 'Set your new password first.', 403);
    if (!memberCanEdit($m, $code)) fail('not_assigned', "$code is not one of your assigned standards.", 403);
    return $m['email'];
}

function publicMember(?array $m): ?array
{
    return $m ? ['id' => (int) $m['id'], 'name' => $m['name'], 'email' => $m['email'],
        'mustChange' => (bool) $m['must_change'], 'codes' => $m['codes']] : null;
}

function tempPassword(): string
{
    $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $p = '';
    for ($i = 0; $i < 12; $i++) $p .= $abc[random_int(0, strlen($abc) - 1)];
    return substr($p, 0, 4) . '-' . substr($p, 4, 4) . '-' . substr($p, 8, 4);
}

function memberFields(array $b): array
{
    $name = str($b, 'name', 120);
    $email = strtolower((string) str($b, 'email', 190));
    if (!$name) fail('bad_name', 'Enter a name.', 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('bad_email', 'Enter a valid email address.', 422);
    return [
        'name' => $name, 'email' => $email,
        'phone' => str($b, 'phone', 40), 'department' => str($b, 'department', 120),
        'site' => str($b, 'site', 60), 'role' => str($b, 'role', 120),
    ];
}

function adminCount(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
}

function stdRow(array $r): array
{
    return [
        'code' => $r['code'],
        'parent' => $r['parent_code'],
        'title' => $r['title'],
        'statement' => $r['statement'],
        'area' => $r['area'],
        'esr' => (bool) $r['is_esr'],
        'ld' => (bool) $r['is_ld'],
        'enabled' => (bool) $r['enabled'],
        'activity' => $r['activity'],
        'sharedBy' => $r['shared_by'],
        'result' => $r['survey_result'],
        'comment' => $r['survey_comment'],
        'docs' => $r['docs'] ? (json_decode($r['docs'], true) ?: []) : [],
    ];
}

function str(array $b, string $k, int $max = 5000): ?string
{
    $v = trim((string) ($b[$k] ?? ''));
    if ($v === '') return null;
    if (mb_strlen($v) > $max) fail('too_long', "The $k field is too long.", 422);
    return $v;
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
} elseif (!in_array($action, ['status', 'standards', 'members'], true)) {
    fail('method', 'Use POST for this action.', 405);
}

try {
    switch ($action) {
        case 'status':
            $rows = db()->query("SELECT code, url, DATE_FORMAT(updated_at, '%Y-%m-%dT%H:%i:%sZ') AS updatedAt FROM links ORDER BY code")->fetchAll();
            out([
                'links' => $rows,
                'admin' => $_SESSION['admin'] ?? null,
                'member' => publicMember(currentMember()),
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
            } elseif (strpos($user, '@') !== false) {
                $st = db()->prepare('SELECT id, password_hash FROM members WHERE email = ? AND active = 1');
                $st->execute([strtolower($user)]);
                $row = $st->fetch();
                if (!$row || !$row['password_hash'] || !password_verify($pass, $row['password_hash'])) {
                    usleep(400000);
                    fail('bad_login', 'Wrong email or password. If you have no password yet, ask the portal admin for one.', 401);
                }
                session_regenerate_id(true);
                $_SESSION = ['member' => (int) $row['id']];
                db()->prepare('UPDATE members SET last_login = CURRENT_TIMESTAMP WHERE id = ?')->execute([$row['id']]);
                out(['admin' => null, 'member' => publicMember(currentMember()), 'csrf' => csrf()]);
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
            $_SESSION = ['admin' => $user];
            out(['admin' => $user, 'member' => null, 'csrf' => csrf()]);

        case 'change_password':
            $b = body();
            $cur = (string) ($b['current'] ?? '');
            $new = (string) ($b['new'] ?? '');
            if (strlen($new) < 8) fail('weak_password', 'Use a new password of at least 8 characters.', 422);
            if ($new === $cur) fail('same_password', 'Choose a password that is different from the current one.', 422);
            if (!empty($_SESSION['admin'])) {
                $st = db()->prepare('SELECT password_hash FROM admins WHERE username = ?');
                $st->execute([$_SESSION['admin']]);
                if (!password_verify($cur, (string) $st->fetchColumn())) fail('bad_login', 'The current password is wrong.', 422);
                db()->prepare('UPDATE admins SET password_hash = ? WHERE username = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['admin']]);
            } else {
                $m = currentMember();
                if (!$m) fail('not_signed_in', 'Sign in first.', 401);
                $st = db()->prepare('SELECT password_hash FROM members WHERE id = ?');
                $st->execute([$m['id']]);
                if (!password_verify($cur, (string) $st->fetchColumn())) fail('bad_login', 'The current password is wrong.', 422);
                db()->prepare('UPDATE members SET password_hash = ?, must_change = 0 WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $m['id']]);
            }
            session_regenerate_id(true);
            out(['ok' => true, 'csrf' => csrf()]);

        case 'logout':
            $_SESSION = [];
            session_regenerate_id(true);
            out(['admin' => null, 'member' => null, 'csrf' => csrf()]);

        case 'save':
            $b = body();
            $code = validCode((string) ($b['code'] ?? ''));
            $url = trim((string) ($b['url'] ?? ''));
            if (!$code) fail('bad_code', 'Unknown standard code.', 422);
            $who = requireLinkEditor($code);
            if (!preg_match('~^https://\S+$~i', $url) || strlen($url) > 2048) fail('bad_url', 'The link must start with https://', 422);
            db()->prepare('INSERT INTO links (code, url, updated_by) VALUES (?, ?, ?)
                           ON DUPLICATE KEY UPDATE url = VALUES(url), updated_by = VALUES(updated_by), updated_at = CURRENT_TIMESTAMP')
                ->execute([$code, $url, $who]);
            out(['ok' => true, 'code' => $code]);

        case 'delete':
            $code = validCode((string) (body()['code'] ?? ''));
            if (!$code) fail('bad_code', 'Unknown standard code.', 422);
            requireLinkEditor($code);
            db()->prepare('DELETE FROM links WHERE code = ?')->execute([$code]);
            out(['ok' => true, 'code' => $code]);

        case 'standards':
            $all = !empty($_GET['all']) && !empty($_SESSION['admin']);
            $sql = 'SELECT c.* FROM codes c LEFT JOIN codes p ON p.code = c.parent_code';
            if (!$all) $sql .= ' WHERE c.enabled = 1 AND (c.parent_code IS NULL OR p.enabled = 1)';
            $rows = db()->query($sql . ' ORDER BY c.sort_order, c.code')->fetchAll();
            out(['standards' => array_map('stdRow', $rows), 'all' => $all]);

        case 'std_save':
            $who = requireAdmin();
            $b = body();
            $mode = ($b['mode'] ?? '') === 'add' ? 'add' : 'edit';
            $title = str($b, 'title');
            if (!$title) fail('bad_title', 'Enter a title.', 422);
            $fields = [
                'title' => $title,
                'statement' => str($b, 'statement'),
                'is_esr' => empty($b['esr']) ? 0 : 1,
                'is_ld' => empty($b['ld']) ? 0 : 1,
                'enabled' => array_key_exists('enabled', $b) && !$b['enabled'] ? 0 : 1,
                'activity' => str($b, 'activity', 255),
                'shared_by' => str($b, 'sharedBy', 255),
                'survey_result' => in_array($b['result'] ?? null, ['0', '1', '2'], true) ? $b['result'] : null,
                'survey_comment' => str($b, 'comment'),
                'docs' => null,
            ];
            $docs = [];
            foreach ((array) ($b['docs'] ?? []) as $d) {
                if (!is_array($d)) continue;
                $t = trim((string) ($d[0] ?? '')); $s2 = trim((string) ($d[1] ?? ''));
                if ($t !== '' || $s2 !== '') $docs[] = [$t, $s2];
            }
            if ($docs) $fields['docs'] = json_encode($docs, JSON_UNESCAPED_UNICODE);

            if ($mode === 'add') {
                $code = strtoupper(trim((string) ($b['code'] ?? '')));
                $parent = trim((string) ($b['parent'] ?? '')) !== '' ? validCode((string) $b['parent']) : null;
                if (!empty($b['parent']) && !$parent) fail('bad_parent', 'The parent standard does not exist.', 422);
                if ($parent) {
                    if (!preg_match('/^' . preg_quote($parent, '/') . '\.\d+[A-Z]?$/', $code)) fail('bad_code', "A sub-standard code must look like $parent.1", 422);
                    $p = db()->prepare('SELECT parent_code, area, is_ld FROM codes WHERE code = ?');
                    $p->execute([$parent]);
                    $pr = $p->fetch();
                    if ($pr['parent_code'] !== null) fail('bad_parent', 'Sub-standards can only be added under a standard.', 422);
                    $area = $pr['area'];
                    $fields['is_ld'] = (int) $pr['is_ld'];
                    $fields['is_esr'] = 0;
                    $fields['statement'] = null;
                } else {
                    if (!preg_match('/^[A-Z][A-Z0-9-]{0,9}\.\d+[A-Z]?$/', $code)) fail('bad_code', 'A standard code must look like FMS.40 or KSU.1', 422);
                    $area = str($b, 'area', 100);
                    if (!$area) fail('bad_area', 'Choose or type an area.', 422);
                }
                if (validCode($code)) fail('exists', "$code already exists. Edit it instead, or choose another code.", 409);
                $order = (int) db()->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM codes')->fetchColumn();
                $st = db()->prepare('INSERT INTO codes (code, parent_code, title, area, is_esr, sort_order, statement, is_ld, enabled,
                                         activity, shared_by, survey_result, survey_comment, docs) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $st->execute([$code, $parent, $fields['title'], $area, $fields['is_esr'], $order, $fields['statement'], $fields['is_ld'],
                    $fields['enabled'], $fields['activity'], $fields['shared_by'], $fields['survey_result'], $fields['survey_comment'], $fields['docs']]);
                error_log("cbahi2027: $who added $code");
                out(['ok' => true, 'code' => $code]);
            }

            $code = validCode((string) ($b['code'] ?? ''));
            if (!$code) fail('bad_code', 'Unknown standard code.', 422);
            $cur = db()->prepare('SELECT parent_code FROM codes WHERE code = ?');
            $cur->execute([$code]);
            $isSub = $cur->fetchColumn() !== null;
            if (!$isSub) {
                $area = str($b, 'area', 100);
                if (!$area) fail('bad_area', 'Choose or type an area.', 422);
                $db = db();
                $db->beginTransaction();
                $db->prepare('UPDATE codes SET title=?, statement=?, area=?, is_esr=?, is_ld=?, enabled=?, activity=?, shared_by=?,
                                  survey_result=?, survey_comment=?, docs=? WHERE code=?')
                    ->execute([$fields['title'], $fields['statement'], $area, $fields['is_esr'], $fields['is_ld'], $fields['enabled'],
                        $fields['activity'], $fields['shared_by'], $fields['survey_result'], $fields['survey_comment'], $fields['docs'], $code]);
                // Sub-standards follow their standard's area and LD flag.
                $db->prepare('UPDATE codes SET area = ?, is_ld = ? WHERE parent_code = ?')->execute([$area, $fields['is_ld'], $code]);
                $db->commit();
            } else {
                db()->prepare('UPDATE codes SET title=?, enabled=?, activity=?, shared_by=?, survey_result=?, survey_comment=?, docs=? WHERE code=?')
                    ->execute([$fields['title'], $fields['enabled'], $fields['activity'], $fields['shared_by'],
                        $fields['survey_result'], $fields['survey_comment'], $fields['docs'], $code]);
            }
            out(['ok' => true, 'code' => $code]);

        case 'std_toggle':
            requireAdmin();
            $b = body();
            $code = validCode((string) ($b['code'] ?? ''));
            if (!$code) fail('bad_code', 'Unknown standard code.', 422);
            db()->prepare('UPDATE codes SET enabled = ? WHERE code = ?')->execute([empty($b['enabled']) ? 0 : 1, $code]);
            out(['ok' => true, 'code' => $code]);

        case 'std_delete':
            $who = requireAdmin();
            $code = validCode((string) (body()['code'] ?? ''));
            if (!$code) fail('bad_code', 'Unknown standard code.', 422);
            db()->prepare('DELETE FROM codes WHERE code = ?')->execute([$code]);
            error_log("cbahi2027: $who deleted $code");
            out(['ok' => true, 'code' => $code]);

        case 'members':
            requireAdmin();
            $rows = db()->query('SELECT id, name, email, phone, department, site, role, active, must_change,
                                        password_hash IS NOT NULL AS has_password, last_login FROM members ORDER BY name')->fetchAll();
            $codes = [];
            foreach (db()->query('SELECT member_id, code FROM member_codes ORDER BY code') as $r) $codes[$r['member_id']][] = $r['code'];
            out(['members' => array_map(fn($r) => [
                'id' => (int) $r['id'], 'name' => $r['name'], 'email' => $r['email'], 'phone' => $r['phone'],
                'department' => $r['department'], 'site' => $r['site'], 'role' => $r['role'],
                'active' => (bool) $r['active'], 'mustChange' => (bool) $r['must_change'],
                'hasPassword' => (bool) $r['has_password'], 'lastLogin' => $r['last_login'],
                'codes' => $codes[$r['id']] ?? [],
            ], $rows)]);

        case 'member_save':
            requireAdmin();
            $b = body();
            $f = memberFields($b);
            $active = array_key_exists('active', $b) && !$b['active'] ? 0 : 1;
            $id = (int) ($b['id'] ?? 0);
            $dup = db()->prepare('SELECT id FROM members WHERE email = ? AND id <> ?');
            $dup->execute([$f['email'], $id]);
            if ($dup->fetchColumn()) fail('exists', 'Another member already uses this email.', 409);
            if ($id) {
                db()->prepare('UPDATE members SET name=?, email=?, phone=?, department=?, site=?, role=?, active=? WHERE id=?')
                    ->execute([$f['name'], $f['email'], $f['phone'], $f['department'], $f['site'], $f['role'], $active, $id]);
            } else {
                db()->prepare('INSERT INTO members (name, email, phone, department, site, role, active) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$f['name'], $f['email'], $f['phone'], $f['department'], $f['site'], $f['role'], $active]);
                $id = (int) db()->lastInsertId();
            }
            out(['ok' => true, 'id' => $id]);

        case 'member_import':
            requireAdmin();
            $rows = body()['rows'] ?? [];
            if (!is_array($rows) || count($rows) > 1000) fail('bad_rows', 'Nothing to import.', 422);
            $added = 0; $updated = 0; $skipped = [];
            $find = db()->prepare('SELECT id FROM members WHERE email = ?');
            $ins = db()->prepare('INSERT INTO members (name, email, phone, department, site, role) VALUES (?,?,?,?,?,?)');
            $upd = db()->prepare('UPDATE members SET name=?, phone=COALESCE(?, phone), department=COALESCE(?, department),
                                         site=COALESCE(?, site), role=COALESCE(?, role) WHERE id=?');
            foreach ($rows as $r) {
                if (!is_array($r)) continue;
                $name = trim((string) ($r['name'] ?? ''));
                $email = strtolower(trim((string) ($r['email'] ?? '')));
                if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $skipped[] = $email ?: $name ?: '(empty row)'; continue; }
                $f = memberFields($r);
                $find->execute([$f['email']]);
                if ($id = $find->fetchColumn()) {
                    $upd->execute([$f['name'], $f['phone'], $f['department'], $f['site'], $f['role'], $id]); $updated++;
                } else {
                    $ins->execute([$f['name'], $f['email'], $f['phone'], $f['department'], $f['site'], $f['role']]); $added++;
                }
            }
            out(['ok' => true, 'added' => $added, 'updated' => $updated, 'skipped' => $skipped]);

        case 'member_assign':
            requireAdmin();
            $b = body();
            $id = (int) ($b['id'] ?? 0);
            $codes = array_values(array_unique(array_filter(array_map(fn($c) => validCode((string) $c), (array) ($b['codes'] ?? [])))));
            $db = db();
            $db->beginTransaction();
            $db->prepare('DELETE FROM member_codes WHERE member_id = ?')->execute([$id]);
            $ins = $db->prepare('INSERT INTO member_codes (member_id, code) VALUES (?, ?)');
            foreach ($codes as $c) $ins->execute([$id, $c]);
            $db->commit();
            out(['ok' => true, 'codes' => $codes]);

        case 'member_password':
            requireAdmin();
            $id = (int) (body()['id'] ?? 0);
            $pw = tempPassword();
            $st = db()->prepare('UPDATE members SET password_hash = ?, must_change = 1 WHERE id = ?');
            $st->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
            if (!$st->rowCount()) fail('not_found', 'Member not found.', 404);
            out(['ok' => true, 'password' => $pw]);

        case 'member_delete':
            requireAdmin();
            db()->prepare('DELETE FROM members WHERE id = ?')->execute([(int) (body()['id'] ?? 0)]);
            out(['ok' => true]);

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
