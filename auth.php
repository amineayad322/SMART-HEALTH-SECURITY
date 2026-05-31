<?php

declare(strict_types=1);

function hs_session_start(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $root = dirname(__DIR__);
    $sessDir = $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($sessDir)) {
        @mkdir($sessDir, 0755, true);
    }
    if (is_dir($sessDir) && is_writable($sessDir)) {
        session_save_path($sessDir);
    }

    session_name('HSSSESSID');

    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/', '', $secure, true);
    }

    session_start();
}

/** Standard password rules (length + complexity), used for all roles. */
function hs_validate_password(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters.';
    }
    if (strlen($password) > 128) {
        return 'Password must be at most 128 characters.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        return 'Include at least one lowercase letter.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Include at least one uppercase letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Include at least one number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Include at least one symbol (e.g. ! @ # $).';
    }

    return null;
}

function hs_hash_password(string $plain): string
{
    return password_hash($plain, PASSWORD_DEFAULT);
}

function hs_password_needs_rehash(string $stored): bool
{
    if (strncmp($stored, '$2y$', 4) !== 0 && strncmp($stored, '$argon2', 7) !== 0) {
        return true;
    }

    return password_needs_rehash($stored, PASSWORD_DEFAULT);
}

function hs_verify_password(string $plain, string $stored): bool
{
    if ($stored === '') {
        return false;
    }
    if (strncmp($stored, '$2y$', 4) === 0 || strncmp($stored, '$argon2', 7) === 0) {
        return password_verify($plain, $stored);
    }

    return hash_equals($stored, $plain);
}

function hs_update_password(PDO $pdo, string $role, string $email, string $plain): void
{
    $hash = hs_hash_password($plain);
    if ($role === 'admin') {
        $stmt = $pdo->prepare('UPDATE administrators SET password = ? WHERE email = ?');
    } elseif ($role === 'doctor') {
        $stmt = $pdo->prepare('UPDATE doctors SET password = ? WHERE email = ?');
    } else {
        $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE email = ?');
    }
    $stmt->execute([$hash, $email]);
}

/**
 * @return array{email: string, role: string, name: string}|null
 */
function hs_authenticate_account(PDO $pdo, string $email, string $password): ?array
{
    $candidates = [];

    $queries = [
        'admin' => 'SELECT password, "fullName" AS full_name FROM administrators WHERE email = ?',
        'doctor' => 'SELECT password, "fullName" AS full_name FROM doctors WHERE email = ?',
        'user' => 'SELECT password, "fullName" AS full_name FROM users WHERE email = ?',
    ];

    foreach ($queries as $role => $sql) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && hs_verify_password($password, (string) $row['password'])) {
            $candidates[] = [
                'email' => $email,
                'role' => $role,
                'name' => (string) ($row['full_name'] ?? ''),
                'password_stored' => (string) $row['password'],
            ];
        }
    }

    if (count($candidates) !== 1) {
        return null;
    }

    $account = $candidates[0];
    if (hs_password_needs_rehash($account['password_stored'])) {
        hs_update_password($pdo, $account['role'], $email, $password);
    }

    unset($account['password_stored']);

    return $account;
}

function hs_setting(PDO $pdo, string $key): ?string
{
    $stmt = $pdo->prepare('SELECT value FROM system_settings WHERE key = ?');
    $stmt->execute([$key]);
    $v = $stmt->fetchColumn();

    return $v === false ? null : (string) $v;
}

function hs_set_setting(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare('INSERT OR REPLACE INTO system_settings (key, value) VALUES (?, ?)');
    $stmt->execute([$key, $value]);
}

function hs_verify_staff_invite(PDO $pdo, string $role, string $code): bool
{
    $role = $role === 'admin' ? 'admin' : 'doctor';
    $key = $role === 'admin' ? 'invite_admin_code_hash' : 'invite_doctor_code_hash';
    $hash = hs_setting($pdo, $key);
    if ($hash === null || $hash === '') {
        return false;
    }

    return password_verify($code, $hash);
}

function hs_grant_staff_registration(string $role): void
{
    hs_session_start();
    $_SESSION['staff_registration'] = [
        'role' => $role === 'admin' ? 'admin' : 'doctor',
        'expires' => time() + 900,
    ];
}

function hs_require_staff_registration(string $expectedRole): void
{
    hs_session_start();
    $reg = $_SESSION['staff_registration'] ?? null;
    if (
        !is_array($reg)
        || ($reg['role'] ?? '') !== $expectedRole
        || (int) ($reg['expires'] ?? 0) < time()
    ) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'error' => 'A valid organization invitation is required. Use the staff links on the home page.',
        ]);
        exit;
    }
}

function hs_clear_staff_registration(): void
{
    hs_session_start();
    unset($_SESSION['staff_registration']);
}

/**
 * @return array{email: string, role: string, name: string}
 */
function hs_require_login(): array
{
    hs_session_start();
    $email = $_SESSION['email'] ?? '';
    $role = $_SESSION['role'] ?? '';
    if ($email === '' || $role === '') {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
        exit;
    }

    return [
        'email' => (string) $email,
        'role' => (string) $role,
        'name' => (string) ($_SESSION['name'] ?? ''),
    ];
}

/**
 * @param list<string> $roles
 * @return array{email: string, role: string, name: string}
 */
function hs_require_roles(array $roles): array
{
    $u = hs_require_login();
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Forbidden for this role.']);
        exit;
    }

    return $u;
}

function hs_log_activity(PDO $pdo, string $actorEmail, string $actorRole, string $action, string $details = ''): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO system_activity_log (created_at, actor_email, actor_role, action, details) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([gmdate('c'), $actorEmail, $actorRole, $action, $details]);
}

function hs_seed_invite_codes(PDO $pdo): void
{
    if (hs_setting($pdo, 'invite_admin_code_hash') === null) {
        hs_set_setting($pdo, 'invite_admin_code_hash', hs_hash_password('HS-ADMIN-SETUP-2026'));
    }
    if (hs_setting($pdo, 'invite_doctor_code_hash') === null) {
        hs_set_setting($pdo, 'invite_doctor_code_hash', hs_hash_password('HS-DOCTOR-SETUP-2026'));
    }
}

function hs_upgrade_demo_passwords(PDO $pdo): void
{
    if (hs_setting($pdo, 'passwords_v2') === '1') {
        return;
    }

    $demos = [
        ['user', 'demo-patient-1@example.com', 'Patient123!'],
        ['user', 'demo-patient-2@example.com', 'Patient456!'],
        ['user', 'demo-patient-3@example.com', 'Patient789!'],
        ['doctor', 'demo-doctor@example.com', 'Doctor123!'],
        ['admin', 'demo-admin@example.com', 'Admin123!'],
    ];

    foreach ($demos as [$role, $email, $plain]) {
        hs_update_password($pdo, $role, $email, $plain);
    }

    $insAdmin = $pdo->prepare(
        'INSERT OR IGNORE INTO administrators (email, password, "fullName", organization) VALUES (?,?,?,?)'
    );
    $insAdmin->execute([
        'demo-admin@example.com',
        hs_hash_password('Admin123!'),
        'Demo Administrator',
        'Centre Hospitalier Principal',
    ]);

    hs_set_setting($pdo, 'passwords_v2', '1');
}
