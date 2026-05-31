<?php

declare(strict_types=1);

require __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$pdo = hs_pdo();
$stmt = $pdo->query(
    'SELECT email, "fullName" AS full_name, specialty, organization FROM doctors ORDER BY "fullName"'
);
echo json_encode(['ok' => true, 'doctors' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
