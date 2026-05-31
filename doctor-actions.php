<?php

declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = hs_pdo();
$actor = hs_require_roles(['doctor']);
$doctorEmail = strtolower($actor['email']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $action = $_GET['action'] ?? '';
    try {
        if ($action === 'profile') {
            $stmt = $pdo->prepare(
                'SELECT email, "fullName" AS full_name, specialty, organization, "licenseId" AS license_id FROM doctors WHERE email = ?'
            );
            $stmt->execute([$doctorEmail]);
            echo json_encode(['ok' => true, 'profile' => $stmt->fetch(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'list_patients') {
            $stmt = $pdo->prepare(
                'SELECT email AS patient_email, "fullName" AS full_name, phone, dob, numero_dossier, adresse
                 FROM users WHERE LOWER(doctor_email) = ? ORDER BY "fullName"'
            );
            $stmt->execute([$doctorEmail]);
            echo json_encode(['ok' => true, 'patients' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'patient_health') {
            $pe = strtolower(trim((string) ($_GET['patient_email'] ?? '')));
            if ($pe === '') {
                throw new InvalidArgumentException('patient_email required.');
            }
            hs_assert_doctor_patient($pdo, $doctorEmail, $pe);
            $stmt = $pdo->prepare(
                'SELECT id, patient_email, doctor_email, tension, temperature, rythme_cardiaque, date_mesure, commentaires
                 FROM etat_sante WHERE patient_email = ? ORDER BY date_mesure DESC'
            );
            $stmt->execute([$pe]);
            echo json_encode(['ok' => true, 'records' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'list_prescriptions') {
            $pe = strtolower(trim((string) ($_GET['patient_email'] ?? '')));
            if ($pe === '') {
                throw new InvalidArgumentException('patient_email required.');
            }
            hs_assert_doctor_patient($pdo, $doctorEmail, $pe);
            $stmt = $pdo->prepare(
                'SELECT id, doctor_email, patient_email, date_prescription, description, statut
                 FROM prescriptions WHERE patient_email = ? AND doctor_email = ? ORDER BY id DESC'
            );
            $stmt->execute([$pe, $doctorEmail]);
            echo json_encode(['ok' => true, 'prescriptions' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'list_device_requests') {
            $stmt = $pdo->prepare(
                'SELECT r.id, r.patient_email, r.device_id, r.statut, r.commentaire, r.requested_at,
                        u."fullName" AS patient_name, d.name AS device_name, d.serial_number, d.type
                 FROM device_requests r
                 JOIN users u ON u.email = r.patient_email
                 JOIN devices d ON d.id = r.device_id
                 WHERE r.doctor_email = ? AND r.statut = \'EnAttente\'
                 ORDER BY r.requested_at ASC'
            );
            $stmt->execute([$doctorEmail]);
            echo json_encode(['ok' => true, 'requests' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'list_inventory') {
            $stmt = $pdo->query(
                "SELECT id, name, type, serial_number, statut, patient_email FROM devices ORDER BY serial_number"
            );
            echo json_encode(['ok' => true, 'devices' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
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
        if ($action === 'create_prescription') {
            $patient = strtolower(trim((string) ($body['patient_email'] ?? '')));
            $desc = trim((string) ($body['description'] ?? ''));
            if ($patient === '' || $desc === '') {
                throw new InvalidArgumentException('patient_email and description are required.');
            }
            hs_assert_doctor_patient($pdo, $doctorEmail, $patient);
            $statut = (string) ($body['statut'] ?? 'Validee');
            $allowedRx = ['Brouillon', 'Validee', 'Annulee'];
            if (!in_array($statut, $allowedRx, true)) {
                $statut = 'Validee';
            }
            $stmt = $pdo->prepare(
                'INSERT INTO prescriptions (doctor_email, patient_email, date_prescription, description, statut) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$doctorEmail, $patient, gmdate('Y-m-d'), $desc, $statut]);
            hs_log_activity($pdo, $doctorEmail, $actor['role'], 'doctor_create_prescription', $patient);
            echo json_encode(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);
        } elseif ($action === 'add_health_record') {
            $patient = strtolower(trim((string) ($body['patient_email'] ?? '')));
            if ($patient === '') {
                throw new InvalidArgumentException('patient_email required.');
            }
            hs_assert_doctor_patient($pdo, $doctorEmail, $patient);
            $stmt = $pdo->prepare(
                'INSERT INTO etat_sante (patient_email, doctor_email, tension, temperature, rythme_cardiaque, date_mesure, commentaires)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $patient,
                $doctorEmail,
                (string) ($body['tension'] ?? ''),
                (float) ($body['temperature'] ?? 0),
                (int) ($body['rythme_cardiaque'] ?? 0),
                (string) ($body['date_mesure'] ?? gmdate('Y-m-d\TH:i')),
                (string) ($body['commentaires'] ?? ''),
            ]);
            hs_log_activity($pdo, $doctorEmail, $actor['role'], 'doctor_add_health_record', $patient);
            echo json_encode(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);
        } elseif ($action === 'identify_device') {
            $serial = trim((string) ($body['serial'] ?? ''));
            if ($serial === '') {
                throw new InvalidArgumentException('Serial is required.');
            }
            $stmt = $pdo->prepare('SELECT id FROM devices WHERE serial_number = ?');
            $stmt->execute([$serial]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                http_response_code(404);
                echo json_encode([
                    'ok' => false,
                    'error' => 'Serial number not found in inventory. Register the device in the system first.',
                ]);
                exit;
            }
            $now = gmdate('c');
            $u = $pdo->prepare('UPDATE devices SET identified_at = ? WHERE id = ?');
            $u->execute([$now, (int) $row['id']]);
            hs_log_activity($pdo, $doctorEmail, $actor['role'], 'doctor_identify_device', $serial);
            echo json_encode(['ok' => true, 'message' => 'Device verified in inventory.']);
        } elseif ($action === 'assign_device') {
            $patient = strtolower(trim((string) ($body['patient_email'] ?? '')));
            $serial = trim((string) ($body['serial'] ?? ''));
            if ($patient === '' || $serial === '') {
                throw new InvalidArgumentException('patient_email and serial are required.');
            }
            hs_assert_doctor_patient($pdo, $doctorEmail, $patient);
            $stmt = $pdo->prepare('SELECT id, statut, patient_email FROM devices WHERE serial_number = ?');
            $stmt->execute([$serial]);
            $dev = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$dev) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Serial number does not exist in inventory.']);
                exit;
            }
            $assigned = strtolower((string) ($dev['patient_email'] ?? ''));
            if ($assigned !== '' && $assigned !== $patient) {
                echo json_encode(['ok' => false, 'error' => 'This device is already assigned to another patient.']);
                exit;
            }
            if ($assigned === $patient) {
                echo json_encode(['ok' => false, 'error' => 'This patient already has this device.']);
                exit;
            }
            if ((string) $dev['statut'] !== 'Disponible') {
                echo json_encode(['ok' => false, 'error' => 'Device is not available for assignment.']);
                exit;
            }
            $now = gmdate('c');
            $upd = $pdo->prepare(
                "UPDATE devices SET patient_email = ?, statut = 'Attribue', date_attribution = ? WHERE id = ? AND statut = 'Disponible'"
            );
            $upd->execute([$patient, $now, (int) $dev['id']]);
            if ($upd->rowCount() === 0) {
                echo json_encode(['ok' => false, 'error' => 'Could not assign device.']);
                exit;
            }
            hs_log_activity($pdo, $doctorEmail, $actor['role'], 'doctor_assign_device', $serial . ' -> ' . $patient);
            echo json_encode(['ok' => true, 'message' => 'Device assigned to patient.']);
        } elseif ($action === 'approve_device_request') {
            $requestId = (int) ($body['request_id'] ?? 0);
            if ($requestId <= 0) {
                throw new InvalidArgumentException('request_id required.');
            }
            hs_resolve_device_request($pdo, $doctorEmail, $requestId, true);
            hs_log_activity($pdo, $doctorEmail, $actor['role'], 'doctor_approve_device_request', (string) $requestId);
            echo json_encode(['ok' => true, 'message' => 'Request approved. Device assigned to patient.']);
        } elseif ($action === 'reject_device_request') {
            $requestId = (int) ($body['request_id'] ?? 0);
            $reason = trim((string) ($body['reason'] ?? ''));
            if ($requestId <= 0) {
                throw new InvalidArgumentException('request_id required.');
            }
            hs_resolve_device_request($pdo, $doctorEmail, $requestId, false, $reason);
            hs_log_activity($pdo, $doctorEmail, $actor['role'], 'doctor_reject_device_request', (string) $requestId);
            echo json_encode(['ok' => true, 'message' => 'Request rejected.']);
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

function hs_assert_doctor_patient(PDO $pdo, string $doctorEmail, string $patientEmail): void
{
    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND LOWER(doctor_email) = ?');
    $stmt->execute([$patientEmail, strtolower($doctorEmail)]);
    if (!$stmt->fetchColumn()) {
        throw new InvalidArgumentException('This patient is not assigned to you.');
    }
}

function hs_resolve_device_request(PDO $pdo, string $doctorEmail, int $requestId, bool $approve, string $reason = ''): void
{
    $stmt = $pdo->prepare(
        'SELECT id, patient_email, device_id, statut FROM device_requests WHERE id = ? AND doctor_email = ?'
    );
    $stmt->execute([$requestId, strtolower($doctorEmail)]);
    $req = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$req || (string) $req['statut'] !== 'EnAttente') {
        throw new InvalidArgumentException('Request not found or already processed.');
    }

    $now = gmdate('c');
    if (!$approve) {
        $upd = $pdo->prepare(
            "UPDATE device_requests SET statut = 'Refusee', resolved_at = ?, commentaire = CASE WHEN ? = '' THEN commentaire ELSE ? END WHERE id = ?"
        );
        $upd->execute([$now, $reason, $reason, $requestId]);

        return;
    }

    $pdo->beginTransaction();
    try {
        $devStmt = $pdo->prepare('SELECT id, statut, patient_email FROM devices WHERE id = ?');
        $devStmt->execute([(int) $req['device_id']]);
        $dev = $devStmt->fetch(PDO::FETCH_ASSOC);
        $patient = strtolower((string) $req['patient_email']);
        $assigned = strtolower((string) ($dev['patient_email'] ?? ''));
        if (
            !$dev
            || ($assigned !== '' && $assigned !== $patient)
            || ((string) $dev['statut'] !== 'Disponible' && $assigned !== $patient)
        ) {
            throw new InvalidArgumentException('Device is no longer available.');
        }
        if ($assigned === $patient) {
            throw new InvalidArgumentException('Patient already has this device.');
        }

        $assign = $pdo->prepare(
            "UPDATE devices SET patient_email = ?, statut = 'Attribue', date_attribution = ? WHERE id = ? AND statut = 'Disponible'"
        );
        $assign->execute([$patient, $now, (int) $dev['id']]);
        if ($assign->rowCount() === 0) {
            throw new InvalidArgumentException('Could not assign device.');
        }

        $reqUpd = $pdo->prepare(
            "UPDATE device_requests SET statut = 'Approuvee', resolved_at = ? WHERE id = ?"
        );
        $reqUpd->execute([$now, $requestId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
