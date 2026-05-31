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

hs_require_staff_registration('admin');

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON.']);
    exit;
}

$email = strtolower(trim((string) ($body['email'] ?? '')));
$password = (string) ($body['password'] ?? '');
$fullName = trim((string) ($body['fullName'] ?? ''));
$organization = trim((string) ($body['organization'] ?? ''));

if ($email === '' || $fullName === '' || $password === '' || $organization === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing required fields.']);
    exit;
}

$pwdErr = hs_validate_password($password);
if ($pwdErr !== null) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $pwdErr]);
    exit;
}

$pdo = hs_pdo();
try {
    $stmt = $pdo->prepare(
        'INSERT INTO administrators (email, password, "fullName", organization) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$email, hs_hash_password($password), $fullName, $organization]);
    hs_clear_staff_registration();
    echo json_encode(['ok' => true]);
} catch (PDOException $e) {
    if (stripos($e->getMessage(), 'UNIQUE') !== false) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'An administrator account with this email is already registered.']);
        exit;
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Server error.']);
}
