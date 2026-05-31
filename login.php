<?php

declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON.']);
    exit;
}

$email = strtolower(trim((string) ($body['email'] ?? '')));
$password = (string) ($body['password'] ?? '');

if ($email === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Email is required.']);
    exit;
}

if ($password === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Password is required.']);
    exit;
}

$pdo = hs_pdo();
hs_session_start();

$account = hs_authenticate_account($pdo, $email, $password);
if ($account === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Incorrect email or password.']);
    exit;
}

$role = $account['role'];
$name = $account['name'];

$_SESSION['email'] = $email;
$_SESSION['role'] = $role;
$_SESSION['name'] = $name;

$redirect = 'HOME.html';
if ($role === 'admin') {
    $redirect = 'ADMIN_DASHBOARD.html';
} elseif ($role === 'doctor') {
    $redirect = 'DOCTOR_DASHBOARD.html';
} elseif ($role === 'user') {
    $redirect = 'PATIENT_DASHBOARD.html';
}

try {
    hs_log_activity($pdo, $email, $role, 'login', '');
} catch (Throwable $e) {
    // ignore logging failure
}

session_write_close();

echo json_encode(['ok' => true, 'role' => $role, 'redirect' => $redirect, 'name' => $name]);
