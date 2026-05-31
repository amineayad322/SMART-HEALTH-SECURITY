<?php

declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = hs_pdo();
$method = $_SERVER['REQUEST_METHOD'];
$actor = hs_require_roles(['admin']);

function admin_devices_select(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT d.id, d.name, d.type, d.serial_number, d.hospital_id, d.statut, d.patient_email, d.date_attribution, d.category, d.identified_at
         FROM devices d ORDER BY d.id'
    );

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if ($method === 'GET') {
    $action = $_GET['action'] ?? '';
    try {
        if ($action === 'list_devices') {
            echo json_encode(['ok' => true, 'devices' => admin_devices_select($pdo)]);
        } elseif ($action === 'list_config') {
            $stmt = $pdo->query('SELECT parameter, min_value, max_value, unit, poll_interval_seconds FROM health_configs');
            echo json_encode(['ok' => true, 'configs' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'list_logs') {
            $limit = min(500, max(1, (int) ($_GET['limit'] ?? 100)));
            $stmt = $pdo->prepare(
                'SELECT id, created_at, actor_email, actor_role, action, details FROM system_activity_log ORDER BY id DESC LIMIT ?'
            );
            $stmt->bindValue(1, $limit, PDO::PARAM_INT);
            $stmt->execute();
            echo json_encode(['ok' => true, 'logs' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } elseif ($action === 'get_settings') {
            $stmt = $pdo->query('SELECT key, value FROM system_settings');
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $out = [];
            foreach ($rows as $r) {
                $out[$r['key']] = $r['value'];
            }
            echo json_encode(['ok' => true, 'settings' => $out]);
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
        if ($action === 'add_device') {
            $hid = (int) ($body['hospital_id'] ?? 0);
            if ($hid <= 0) {
                $hid = (int) $pdo->query('SELECT id FROM hospitals ORDER BY id LIMIT 1')->fetchColumn();
            }
            $cat = trim((string) ($body['category'] ?? 'Materiel'));
            if ($cat !== 'Virtuel') {
                $cat = 'Materiel';
            }
            $stmt = $pdo->prepare(
                'INSERT INTO devices (name, type, serial_number, hospital_id, statut, category) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $st = (string) ($body['statut'] ?? 'Disponible');
            $allowedSt = ['Disponible', 'Attribue', 'EnMaintenance', 'HorsService'];
            if (!in_array($st, $allowedSt, true)) {
                $st = 'Disponible';
            }
            $stmt->execute([
                $body['name'],
                $body['type'],
                $body['serial'],
                $hid,
                $st,
                $cat,
            ]);
            hs_log_activity($pdo, $actor['email'], $actor['role'], 'admin_add_device', (string) $body['serial']);
            echo json_encode(['ok' => true]);
        } elseif ($action === 'update_device') {
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Invalid device id.');
            }
            $stmt = $pdo->prepare(
                'UPDATE devices SET name = ?, type = ?, serial_number = ?, statut = ?, hospital_id = ?, category = ? WHERE id = ?'
            );
            $stmt->execute([
                $body['name'],
                $body['type'],
                $body['serial'],
                (string) ($body['statut'] ?? 'Disponible'),
                (int) ($body['hospital_id'] ?? 1),
                (string) ($body['category'] ?? 'Materiel'),
                $id,
            ]);
            hs_log_activity($pdo, $actor['email'], $actor['role'], 'admin_update_device', 'id=' . $id);
            echo json_encode(['ok' => true]);
        } elseif ($action === 'delete_device') {
            $stmt = $pdo->prepare('DELETE FROM devices WHERE id = ?');
            $stmt->execute([(int) $body['id']]);
            hs_log_activity($pdo, $actor['email'], $actor['role'], 'admin_delete_device', 'id=' . (int) $body['id']);
            echo json_encode(['ok' => true]);
        } elseif ($action === 'update_config') {
            $param = (string) $body['parameter'];
            if (array_key_exists('poll_interval_seconds', $body) && $body['poll_interval_seconds'] !== null && $body['poll_interval_seconds'] !== '') {
                $stmt = $pdo->prepare(
                    'INSERT INTO health_configs (parameter, min_value, max_value, unit, poll_interval_seconds)
                     VALUES (?, ?, ?, ?, ?)
                     ON CONFLICT(parameter) DO UPDATE SET
                       min_value = excluded.min_value,
                       max_value = excluded.max_value,
                       unit = excluded.unit,
                       poll_interval_seconds = excluded.poll_interval_seconds'
                );
                $stmt->execute([$param, $body['min'], $body['max'], $body['unit'], (int) $body['poll_interval_seconds']]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO health_configs (parameter, min_value, max_value, unit)
                     VALUES (?, ?, ?, ?)
                     ON CONFLICT(parameter) DO UPDATE SET
                       min_value = excluded.min_value,
                       max_value = excluded.max_value,
                       unit = excluded.unit'
                );
                $stmt->execute([$param, $body['min'], $body['max'], $body['unit']]);
            }
            hs_log_activity($pdo, $actor['email'], $actor['role'], 'admin_update_health_config', $param);
            echo json_encode(['ok' => true]);
        } elseif ($action === 'set_poll_interval') {
            $sec = max(30, min(86400, (int) ($body['seconds'] ?? 300)));
            $stmt = $pdo->prepare(
                'INSERT INTO system_settings (key, value) VALUES (\'alert_poll_interval_seconds\', ?)
                 ON CONFLICT(key) DO UPDATE SET value = excluded.value'
            );
            $stmt->execute([(string) $sec]);
            hs_log_activity($pdo, $actor['email'], $actor['role'], 'admin_set_poll_interval', (string) $sec);
            echo json_encode(['ok' => true]);
        } elseif ($action === 'identify_device') {
            $serial = trim((string) ($body['serial'] ?? ''));
            if ($serial === '') {
                throw new InvalidArgumentException('Serial is required.');
            }
            $stmt = $pdo->prepare('SELECT id FROM devices WHERE serial_number = ?');
            $stmt->execute([$serial]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $now = gmdate('c');
            if ($row) {
                $u = $pdo->prepare('UPDATE devices SET identified_at = ? WHERE id = ?');
                $u->execute([$now, (int) $row['id']]);
            } else {
                $hid = (int) $pdo->query('SELECT id FROM hospitals ORDER BY id LIMIT 1')->fetchColumn();
                $ins = $pdo->prepare(
                    'INSERT INTO devices (name, type, serial_number, hospital_id, statut, category, identified_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    (string) ($body['name'] ?? 'Dispositif identifié'),
                    (string) ($body['type'] ?? 'Autre'),
                    $serial,
                    $hid,
                    'Disponible',
                    'Materiel',
                    $now,
                ]);
            }
            hs_log_activity($pdo, $actor['email'], $actor['role'], 'admin_identify_device', $serial);
            echo json_encode(['ok' => true]);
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

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
