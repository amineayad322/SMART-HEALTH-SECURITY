<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

hs_session_start();
$email = $_SESSION['email'] ?? '';
$role = $_SESSION['role'] ?? '';
if ($email === '' || $role === '') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
    exit;
}

echo json_encode([
    'ok' => true,
    'email' => $email,
    'role' => $role,
    'name' => (string) ($_SESSION['name'] ?? ''),
]);
