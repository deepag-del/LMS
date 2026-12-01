<?php
/* ============================================================================
   Chemistry Billing Ledger — server storage + login API
   ----------------------------------------------------------------------------
   Stores the whole ledger as ONE JSON document on the server, behind a login.
   Two roles:
     admin    (root)  — full access: projects, costs, invoices, settings, users
     updater  (user1) — may ONLY change each project's progress fields
                        (% complete, steps done/total, last/this/next-month
                        deliverables). Enforced here on the server, not just in
                        the browser.

   Endpoints (called by index.html):
     POST api.php?action=login     {username,password}  -> {ok,user}
     POST api.php?action=logout                          -> {ok}
     GET  api.php?action=me                              -> {ok,user}         (401 if not logged in)
     GET  api.php?action=load                            -> {ok,version,data}
     GET  api.php?action=version                         -> {ok,version}
     POST api.php?action=save      <ledger JSON body>    -> {ok,version}
     GET  api.php?action=users_list                      -> {ok,users}        (admin)
     POST api.php?action=users_save {username,password?,role} -> {ok}         (admin)
     POST api.php?action=users_delete {username}         -> {ok}              (admin)

   Needs only PHP (standard on Apache/LAMP). No database.
   ========================================================================== */

/* ----------------------------------------------------------------------------
   WHERE THE DATA IS STORED  ("system folder memory")
   Default: a "data" folder next to this file. To store it in a system folder
   outside the web root instead, set an absolute path (make it writable by the
   Apache user), e.g.:  $DATA_DIR = '/var/lib/morepen-ledger';
   -------------------------------------------------------------------------- */
$DATA_DIR = __DIR__ . '/data';

$DATA_FILE   = $DATA_DIR . '/ledger.json';
$BACKUP_DIR  = $DATA_DIR . '/backups';
$USERS_FILE  = $DATA_DIR . '/users.json';
$SEED_FILE   = __DIR__ . '/seed.json';
$MAX_BACKUPS = 30;

/* Fields an "updater" is allowed to change on each project. */
$PROGRESS_KEY = 'progress';

session_set_cookie_params(array('httponly' => true, 'samesite' => 'Lax'));
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (!is_dir($DATA_DIR))   { @mkdir($DATA_DIR, 0775, true); }
if (!is_dir($BACKUP_DIR)) { @mkdir($BACKUP_DIR, 0775, true); }

function out($arr, $code = 200) { http_response_code($code); echo json_encode($arr, JSON_UNESCAPED_UNICODE); exit; }
function version_of($file) { clearstatcache(true, $file); return is_file($file) ? filemtime($file) : 0; }
function body_json() { $raw = file_get_contents('php://input'); return json_decode($raw, true); }

/* ---- users store -------------------------------------------------------- */
function default_users() {
    // Seeded on first run. Passwords are hashed immediately below.
    return array(
        array('username' => 'root',  'password' => 'mpdr@1234#', 'role' => 'admin'),
        array('username' => 'user1', 'password' => '1111',       'role' => 'updater'),
    );
}
function load_users() {
    global $USERS_FILE;
    if (!is_file($USERS_FILE)) {
        $users = array();
        foreach (default_users() as $u) {
            $users[] = array(
                'username' => $u['username'],
                'hash'     => password_hash($u['password'], PASSWORD_DEFAULT),
                'role'     => $u['role'],
            );
        }
        @file_put_contents($USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
        return $users;
    }
    $u = json_decode(file_get_contents($USERS_FILE), true);
    return is_array($u) ? $u : array();
}
function save_users($users) {
    global $USERS_FILE;
    $fp = fopen($USERS_FILE, 'c+');
    if (!$fp) return false;
    if (flock($fp, LOCK_EX)) {
        ftruncate($fp, 0); rewind($fp);
        fwrite($fp, json_encode($users, JSON_PRETTY_PRINT));
        fflush($fp); flock($fp, LOCK_UN); fclose($fp);
        return true;
    }
    fclose($fp); return false;
}
function find_user($users, $username) {
    foreach ($users as $u) { if ($u['username'] === $username) return $u; }
    return null;
}
function current_user() { return isset($_SESSION['user']) ? $_SESSION['user'] : null; }
function require_login() {
    $u = current_user();
    if (!$u) out(array('ok' => false, 'error' => 'not logged in'), 401);
    return $u;
}
function require_admin() {
    $u = require_login();
    if ($u['role'] !== 'admin') out(array('ok' => false, 'error' => 'admin only'), 403);
    return $u;
}

/* ---- canonical compare (for updater field enforcement) ------------------ */
function canon($v) {
    if (is_array($v)) {
        $isList = array_keys($v) === range(0, count($v) - 1);
        if ($isList) { foreach ($v as $i => $vv) $v[$i] = canon($vv); }
        else { ksort($v); foreach ($v as $k => $vv) $v[$k] = canon($vv); }
    }
    return $v;
}
/* Everything EXCEPT each project's progress, in a stable order — so we can
   check an updater changed nothing but progress. */
function skeleton($state) {
    if (isset($state['projects']) && is_array($state['projects'])) {
        $projs = $state['projects'];
        foreach ($projs as &$p) { unset($p['progress']); }
        unset($p);
        usort($projs, function ($a, $b) {
            $ai = isset($a['id']) ? $a['id'] : '';
            $bi = isset($b['id']) ? $b['id'] : '';
            return strcmp($ai, $bi);
        });
        $state['projects'] = $projs;
    }
    return json_encode(canon($state), JSON_UNESCAPED_UNICODE);
}

$action = isset($_GET['action']) ? $_GET['action'] : '';

/* ---- auth --------------------------------------------------------------- */
if ($action === 'login') {
    $b = body_json();
    $username = isset($b['username']) ? trim($b['username']) : '';
    $password = isset($b['password']) ? (string)$b['password'] : '';
    $users = load_users();
    $u = find_user($users, $username);
    if ($u && isset($u['hash']) && password_verify($password, $u['hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = array('username' => $u['username'], 'role' => $u['role']);
        out(array('ok' => true, 'user' => $_SESSION['user']));
    }
    out(array('ok' => false, 'error' => 'Wrong username or password'), 401);
}

if ($action === 'logout') {
    $_SESSION = array();
    session_destroy();
    out(array('ok' => true));
}

if ($action === 'me') {
    $u = current_user();
    if (!$u) out(array('ok' => false, 'error' => 'not logged in'), 401);
    out(array('ok' => true, 'user' => $u));
}

/* ---- data --------------------------------------------------------------- */
if ($action === 'version') {
    require_login();
    out(array('ok' => true, 'version' => version_of($DATA_FILE)));
}

if ($action === 'load') {
    require_login();
    if (is_file($DATA_FILE)) {
        $data = json_decode(file_get_contents($DATA_FILE), true);
        if ($data === null) out(array('ok' => false, 'error' => 'stored ledger is corrupt (see data/backups)'));
        out(array('ok' => true, 'version' => version_of($DATA_FILE), 'data' => $data));
    }
    $data = is_file($SEED_FILE) ? json_decode(file_get_contents($SEED_FILE), true) : null;
    out(array('ok' => true, 'version' => 0, 'data' => $data));
}

/* Write the full ledger to disk (backup + exclusive lock). Returns new version or false. */
function persist_state($data) {
    global $DATA_DIR, $DATA_FILE, $BACKUP_DIR, $MAX_BACKUPS;
    $canWrite = is_writable($DATA_DIR) || (is_file($DATA_FILE) && is_writable($DATA_FILE));
    if (!$canWrite) return false;
    if (is_file($DATA_FILE)) {
        @copy($DATA_FILE, $BACKUP_DIR . '/ledger_' . date('Ymd_His') . '.json');
        $bk = glob($BACKUP_DIR . '/ledger_*.json');
        if ($bk && count($bk) > $MAX_BACKUPS) {
            sort($bk);
            foreach (array_slice($bk, 0, count($bk) - $MAX_BACKUPS) as $old) @unlink($old);
        }
    }
    $fp = fopen($DATA_FILE, 'c+');
    if (!$fp) return false;
    if (flock($fp, LOCK_EX)) {
        ftruncate($fp, 0); rewind($fp);
        fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        fflush($fp); flock($fp, LOCK_UN); fclose($fp);
        return version_of($DATA_FILE);
    }
    fclose($fp);
    return false;
}
function current_state() {
    global $DATA_FILE, $SEED_FILE;
    if (is_file($DATA_FILE)) return json_decode(file_get_contents($DATA_FILE), true);
    if (is_file($SEED_FILE)) return json_decode(file_get_contents($SEED_FILE), true);
    return array('settings' => array(), 'customers' => array(), 'departments' => array(), 'projects' => array());
}

/* Full-ledger save — ADMIN only. Updaters use save_progress instead. */
if ($action === 'save') {
    $me = require_admin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(array('ok' => false, 'error' => 'POST required'), 405);
    $data = body_json();
    if ($data === null) out(array('ok' => false, 'error' => 'body is not valid JSON'));
    $v = persist_state($data);
    if ($v === false) out(array('ok' => false, 'error' => 'data folder is not writable by the web server user'));
    out(array('ok' => true, 'version' => $v));
}

/* Progress-only save — any logged-in user. The server merges ONLY the allowed
   progress fields onto existing projects, so a limited account can never touch
   costs, invoices, settings, or add/remove projects even though the browser
   holds the whole ledger. */
if ($action === 'save_progress') {
    require_login();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(array('ok' => false, 'error' => 'POST required'), 405);
    $b = body_json();
    $prog = (is_array($b) && isset($b['progress']) && is_array($b['progress'])) ? $b['progress'] : null;
    if ($prog === null) out(array('ok' => false, 'error' => 'no progress payload'));

    $allowed = array('pct','stepsDone','stepsTotal','deliverablesLast','deliverablesCurrent','deliverablesNext');
    $state = current_state();
    if (!isset($state['projects']) || !is_array($state['projects'])) $state['projects'] = array();

    foreach ($state['projects'] as &$p) {
        if (!isset($p['id']) || !isset($prog[$p['id']]) || !is_array($prog[$p['id']])) continue;
        $incoming = $prog[$p['id']];
        $clean = isset($p['progress']) && is_array($p['progress']) ? $p['progress'] : array();
        foreach ($allowed as $k) { if (array_key_exists($k, $incoming)) $clean[$k] = $incoming[$k]; }
        $p['progress'] = $clean;
    }
    unset($p);

    $v = persist_state($state);
    if ($v === false) out(array('ok' => false, 'error' => 'data folder is not writable by the web server user'));
    out(array('ok' => true, 'version' => $v));
}

/* ---- user management (admin only) --------------------------------------- */
if ($action === 'users_list') {
    require_admin();
    $users = load_users();
    $safe = array();
    foreach ($users as $u) $safe[] = array('username' => $u['username'], 'role' => $u['role']);
    out(array('ok' => true, 'users' => $safe));
}

if ($action === 'users_save') {
    require_admin();
    $b = body_json();
    $username = isset($b['username']) ? trim($b['username']) : '';
    $role     = isset($b['role']) ? $b['role'] : 'updater';
    $password = isset($b['password']) ? (string)$b['password'] : '';
    if ($username === '') out(array('ok' => false, 'error' => 'username required'));
    if ($role !== 'admin' && $role !== 'updater') out(array('ok' => false, 'error' => 'role must be admin or updater'));

    $users = load_users();
    $existing = find_user($users, $username);
    if ($existing) {
        // update role, and password only if a new one was supplied
        foreach ($users as &$u) {
            if ($u['username'] === $username) {
                $u['role'] = $role;
                if ($password !== '') $u['hash'] = password_hash($password, PASSWORD_DEFAULT);
            }
        }
        unset($u);
    } else {
        if ($password === '') out(array('ok' => false, 'error' => 'password required for a new user'));
        $users[] = array('username' => $username, 'hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role);
    }
    // never allow zero admins
    $admins = 0; foreach ($users as $u) if ($u['role'] === 'admin') $admins++;
    if ($admins < 1) out(array('ok' => false, 'error' => 'there must be at least one admin'));

    if (!save_users($users)) out(array('ok' => false, 'error' => 'could not save users file'));
    out(array('ok' => true));
}

if ($action === 'users_delete') {
    $me = require_admin();
    $b = body_json();
    $username = isset($b['username']) ? trim($b['username']) : '';
    if ($username === '') out(array('ok' => false, 'error' => 'username required'));
    if ($username === $me['username']) out(array('ok' => false, 'error' => 'you cannot delete the account you are signed in with'));

    $users = load_users();
    $kept = array();
    foreach ($users as $u) if ($u['username'] !== $username) $kept[] = $u;
    $admins = 0; foreach ($kept as $u) if ($u['role'] === 'admin') $admins++;
    if ($admins < 1) out(array('ok' => false, 'error' => 'there must be at least one admin'));

    if (!save_users($kept)) out(array('ok' => false, 'error' => 'could not save users file'));
    out(array('ok' => true));
}

out(array('ok' => false, 'error' => 'unknown action'), 400);
