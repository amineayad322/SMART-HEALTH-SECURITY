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
$fullName = trim((string) ($body['fullName'] ?? ''));
$phone = preg_replace('/\D+/', '', trim((string) ($body['phone'] ?? '')));
$dob = (string) ($body['dob'] ?? '');
$doctorEmail = strtolower(trim((string) ($body['doctorEmail'] ?? '')));

if ($email === '' || $fullName === '' || $phone === '' || $dob === '' || $doctorEmail === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'All fields are required, including your doctor.']);
    exit;
}

if (!preg_match('/^\d{6,15}$/', $phone)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Phone number must contain digits only (6–15 digits).']);
    exit;
}

$pwdErr = hs_validate_password($password);
if ($pwdErr !== null) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $pwdErr]);
    exit;
}

$pdo = hs_pdo();
$chkDoc = $pdo->prepare('SELECT 1 FROM doctors WHERE email = ?');
$chkDoc->execute([$doctorEmail]);
if (!$chkDoc->fetchColumn()) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Selected doctor is not registered.']);
    exit;
}

$numeroDossier = 'HS-' . bin2hex(random_bytes(4)) . '-' . bin2hex(random_bytes(2));
try {
    $stmt = $pdo->prepare(
        'INSERT INTO users (email, password, "fullName", phone, dob, "deviceType", adresse, numero_dossier, doctor_email) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $email,
        hs_hash_password($password),
        $fullName,
        $phone,
        $dob,
        '',
        '',
        $numeroDossier,
        $doctorEmail,
    ]);
    echo json_encode(['ok' => true]);
} catch (PDOException $e) {
    if (stripos($e->getMessage(), 'UNIQUE') !== false) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'An account with this email is already registered.']);
        exit;
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Server error.']);
}
