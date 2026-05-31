<?php

declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

function hs_patient_owns_device(PDO $pdo, string $email, int $deviceId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM devices WHERE id = ? AND LOWER(patient_email) = ?');
    $stmt->execute([$deviceId, strtolower($email)]);

    return (bool) $stmt->fetchColumn();
}

function hs_patient_pending_request(PDO $pdo, string $email, int $deviceId): bool
{
    $stmt = $pdo->prepare(
        "SELECT 1 FROM device_requests WHERE patient_email = ? AND device_id = ? AND statut = 'EnAttente'"
    );
    $stmt->execute([strtolower($email), $deviceId]);

    return (bool) $stmt->fetchColumn();
}

function hs_create_device_request(PDO $pdo, string $patientEmail, string $doctorEmail, int $deviceId, string $comment): array
{
    if (hs_patient_owns_device($pdo, $patientEmail, $deviceId)) {
        return ['ok' => false, 'message' => 'You already have this device. You cannot add it again.'];
    }
    if (hs_patient_pending_request($pdo, $patientEmail, $deviceId)) {
        return ['ok' => false, 'message' => 'A request for this device is already waiting for your doctor.'];
    }

    $stmt = $pdo->prepare('SELECT id, statut, patient_email, serial_number FROM devices WHERE id = ?');
    $stmt->execute([$deviceId]);
    $dev = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$dev) {
        return ['ok' => false, 'message' => 'Device not found.'];
    }
    $assigned = strtolower((string) ($dev['patient_email'] ?? ''));
    if ($assigned !== '' && $assigned !== strtolower($patientEmail)) {
        return ['ok' => false, 'message' => 'This device is already assigned to another patient.'];
    }
    if ((string) $dev['statut'] !== 'Disponible' && !hs_patient_owns_device($pdo, $patientEmail, $deviceId)) {
        return ['ok' => false, 'message' => 'This device is not available for assignment.'];
    }

    $ins = $pdo->prepare(
        'INSERT INTO device_requests (patient_email, doctor_email, device_id, statut, commentaire, requested_at) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([strtolower($patientEmail), strtolower($doctorEmail), $deviceId, 'EnAttente', $comment, gmdate('c')]);

    return ['ok' => true, 'message' => 'Request sent. Your doctor must approve before the device is assigned.'];
}

$pdo = hs_pdo();
$actor = hs_require_roles(['user']);
$email = strtolower($actor['email']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $action = $_GET['action'] ?? '';
    try {
        if ($action === 'profile') {
            $stmt = $pdo->prepare(
                'SELECT u.email, u."fullName" AS full_name, u.phone, u.dob, u.adresse, u.numero_dossier, u.doctor_email,
                        d."fullName" AS doctor_name, d.specialty AS doctor_specialty
                 FROM users u
                 LEFT JOIN doctors d ON LOWER(d.email) = LOWER(u.doctor_email)
                 WHERE u.email = ?'
            );
            $stmt->execute([$email]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode(['ok' => true, 'profile' => $row]);
        } elseif ($action === 'my_health') {
            $stmt = $pdo->prepare(
                'SELECT id, tension, temperature, rythme_cardiaque, date_mesure, commentaires, doctor_email FROM etat_sante WHERE patient_email = ? ORDER BY date_mesure DESC'
            );
            $stmt->execute([$email]);
            echo json_encode(['ok' => true, 'records' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'my_prescriptions') {
            $stmt = $pdo->prepare(
                'SELECT id, doctor_email, date_prescription, description, statut FROM prescriptions WHERE patient_email = ? ORDER BY id DESC'
            );
            $stmt->execute([$email]);
            echo json_encode(['ok' => true, 'prescriptions' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'available_devices') {
            $stmt = $pdo->query(
                "SELECT d.id, d.name, d.type, d.serial_number, d.category, d.statut, h.nom AS hospital_nom
                 FROM devices d JOIN hospitals h ON h.id = d.hospital_id
                 WHERE d.statut = 'Disponible' AND (d.patient_email IS NULL OR d.patient_email = '')
                 ORDER BY d.name"
            );
            echo json_encode(['ok' => true, 'devices' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'my_devices') {
            $stmt = $pdo->prepare(
                "SELECT id, name, type, serial_number, statut, date_attribution, category FROM devices WHERE LOWER(patient_email) = ? ORDER BY id DESC"
            );
            $stmt->execute([$email]);
            echo json_encode(['ok' => true, 'devices' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'my_device_requests') {
            $stmt = $pdo->prepare(
                'SELECT r.id, r.device_id, r.statut, r.commentaire, r.requested_at, r.resolved_at,
                        d.name AS device_name, d.serial_number, d.type
                 FROM device_requests r
                 JOIN devices d ON d.id = r.device_id
                 WHERE r.patient_email = ?
                 ORDER BY r.id DESC'
            );
            $stmt->execute([$email]);
            echo json_encode(['ok' => true, 'requests' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'my_reclamations') {
            $stmt = $pdo->prepare(
                'SELECT r.id, r.device_id, r.date_reclamation, r.statut, r.commentaire, d.name AS device_name
                 FROM reclamations r LEFT JOIN devices d ON d.id = r.device_id
                 WHERE r.patient_email = ? ORDER BY r.id DESC'
            );
            $stmt->execute([$email]);
            echo json_encode(['ok' => true, 'reclamations' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } else {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
        }
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if ($method === 'POST') {
    $body = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($body)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON.']);
        exit;
    }
    $action = $body['action'] ?? '';
    try {
        $userStmt = $pdo->prepare('SELECT doctor_email FROM users WHERE email = ?');
        $userStmt->execute([$email]);
        $doctorEmail = strtolower(trim((string) ($userStmt->fetchColumn() ?: '')));
        if ($doctorEmail === '') {
            throw new InvalidArgumentException('No doctor assigned to your account. Contact the hospital.');
        }

        if ($action === 'request_device' || $action === 'claim_device') {
            $deviceId = (int) ($body['device_id'] ?? 0);
            $comment = trim((string) ($body['commentaire'] ?? ''));
            if ($deviceId <= 0) {
                throw new InvalidArgumentException('device_id required.');
            }
            $result = hs_create_device_request($pdo, $email, $doctorEmail, $deviceId, $comment);
            hs_log_activity($pdo, $email, $actor['role'], 'patient_device_request', 'device=' . $deviceId);
            echo json_encode([
                'ok' => (bool) $result['ok'],
                'message' => $result['message'],
            ]);
        } elseif ($action === 'request_device_by_serial') {
            $serial = trim((string) ($body['serial'] ?? ''));
            if ($serial === '') {
                throw new InvalidArgumentException('Serial number is required.');
            }
            $stmt = $pdo->prepare('SELECT id FROM devices WHERE serial_number = ?');
            $stmt->execute([$serial]);
            $dev = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$dev) {
                echo json_encode([
                    'ok' => false,
                    'message' => 'This serial number is not registered. Ask your doctor to register the device first.',
                ]);
                exit;
            }
            $comment = trim((string) ($body['commentaire'] ?? ''));
            $result = hs_create_device_request($pdo, $email, $doctorEmail, (int) $dev['id'], $comment);
            hs_log_activity($pdo, $email, $actor['role'], 'patient_device_request_serial', $serial);
            echo json_encode([
                'ok' => (bool) $result['ok'],
                'message' => $result['message'],
            ]);
        } else {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
