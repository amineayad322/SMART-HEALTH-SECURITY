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
$reg = $_SESSION['staff_registration'] ?? null;
if (
    !is_array($reg)
    || !in_array($reg['role'] ?? '', ['admin', 'doctor'], true)
    || (int) ($reg['expires'] ?? 0) < time()
) {
    echo json_encode(['ok' => false, 'authorized' => false]);
    exit;
}

echo json_encode([
    'ok' => true,
    'authorized' => true,
    'role' => $reg['role'],
    'expires_in' => (int) $reg['expires'] - time(),
]);
