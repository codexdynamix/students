<?php
declare(strict_types=1);
require __DIR__ . '/common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $adminCount = (int) database()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    respond(200, [
        'authenticated' => isset($_SESSION['admin_id']),
        'needsSetup' => $adminCount === 0,
        'csrfToken' => $_SESSION['csrf_token']
    ]);
}

require_method('POST');
$payload = request_json();
verify_csrf($payload);
$action = $payload['action'] ?? '';

if ($action === 'setup') {
    $settings = config();
    $setupKey = $settings['setup_key'] ?? null;
    if (!is_string($setupKey) || strlen($setupKey) < 32) {
        respond(503, ['error' => 'Configure a one-time setup key of at least 32 characters before creating the first administrator.']);
    }
    if ((int) database()->query('SELECT COUNT(*) FROM admins')->fetchColumn() !== 0) {
        respond(409, ['error' => 'Administrator setup is already complete.']);
    }
    $submittedKey = $payload['setupKey'] ?? '';
    $usernameValue = $payload['username'] ?? '';
    $username = is_string($usernameValue) ? trim($usernameValue) : '';
    $password = $payload['password'] ?? '';
    if (!is_string($submittedKey) || !hash_equals($setupKey, $submittedKey)) {
        respond(403, ['error' => 'The one-time setup key is incorrect.']);
    }
    if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/', $username)) {
        respond(422, ['error' => 'Username must be 3–80 characters and use letters, numbers, dots, underscores, or hyphens.']);
    }
    if (!is_string($password) || strlen($password) < 14 || strlen($password) > 200) {
        respond(422, ['error' => 'Choose an administrator password between 14 and 200 characters.']);
    }
    $statement = database()->prepare('INSERT INTO admins (username, password_hash) VALUES (:username, :password_hash)');
    $statement->execute([
        'username' => $username,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT)
    ]);
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) database()->lastInsertId();
    $_SESSION['admin_username'] = $username;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    respond(201, ['authenticated' => true, 'csrfToken' => $_SESSION['csrf_token']]);
}

if ($action === 'login') {
    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'startedAt' => time()];
    if (time() - (int) ($attempts['startedAt'] ?? 0) > 900) {
        $attempts = ['count' => 0, 'startedAt' => time()];
    }
    if ((int) ($attempts['count'] ?? 0) >= 5) {
        respond(429, ['error' => 'Too many sign-in attempts. Wait 15 minutes, then try again.']);
    }
    $usernameValue = $payload['username'] ?? '';
    $username = is_string($usernameValue) ? trim($usernameValue) : '';
    $password = $payload['password'] ?? '';
    $statement = database()->prepare('SELECT id, username, password_hash FROM admins WHERE username = :username LIMIT 1');
    $statement->execute(['username' => $username]);
    $admin = $statement->fetch();
    if (!is_array($admin) || !is_string($password) || !password_verify($password, $admin['password_hash'])) {
        $attempts['count'] = (int) ($attempts['count'] ?? 0) + 1;
        $_SESSION['login_attempts'] = $attempts;
        respond(401, ['error' => 'Username or password is incorrect.']);
    }
    unset($_SESSION['login_attempts']);
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    respond(200, ['authenticated' => true, 'csrfToken' => $_SESSION['csrf_token']]);
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $cookie['path'], '', $cookie['secure'], $cookie['httponly']);
    }
    session_destroy();
    respond(200, ['authenticated' => false]);
}

respond(400, ['error' => 'Unknown authentication action.']);
