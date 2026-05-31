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

$role = trim((string) ($body['role'] ?? ''));
$code = trim((string) ($body['inviteCode'] ?? ''));

if ($role !== 'admin' && $role !== 'doctor') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid role.']);
    exit;
}

if ($code === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invitation code is required.']);
    exit;
}

$pdo = hs_pdo();
if (!hs_verify_staff_invite($pdo, $role, $code)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid invitation code.']);
    exit;
}

hs_grant_staff_registration($role);

echo json_encode(['ok' => true, 'role' => $role]);
