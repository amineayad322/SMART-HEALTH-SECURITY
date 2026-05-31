<?php

declare(strict_types=1);

/**
 * @param 'users'|'devices'|'health_configs' $table
 */
function hs_add_column_if_missing(PDO $pdo, string $table, string $column, string $definition): void
{
    $allowed = ['users', 'devices', 'health_configs'];
    if (!in_array($table, $allowed, true)) {
        return;
    }
    $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        if (($row['name'] ?? '') === $column) {
            return;
        }
    }
    $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
}

function hs_ensure_extension_tables(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS hospitals (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          nom TEXT NOT NULL,
          adresse TEXT NOT NULL DEFAULT \'\',
          telephone TEXT NOT NULL DEFAULT \'\'
        );
        CREATE TABLE IF NOT EXISTS prescriptions (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          doctor_email TEXT NOT NULL,
          patient_email TEXT NOT NULL,
          date_prescription TEXT NOT NULL,
          description TEXT NOT NULL,
          statut TEXT NOT NULL DEFAULT \'Validee\'
        );
        CREATE TABLE IF NOT EXISTS etat_sante (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          patient_email TEXT NOT NULL,
          doctor_email TEXT,
          tension TEXT NOT NULL DEFAULT \'\',
          temperature REAL NOT NULL DEFAULT 0,
          rythme_cardiaque INTEGER NOT NULL DEFAULT 0,
          date_mesure TEXT NOT NULL,
          commentaires TEXT NOT NULL DEFAULT \'\'
        );
        CREATE TABLE IF NOT EXISTS reclamations (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          patient_email TEXT NOT NULL,
          device_id INTEGER,
          date_reclamation TEXT NOT NULL,
          statut TEXT NOT NULL DEFAULT \'EnAttente\',
          commentaire TEXT NOT NULL DEFAULT \'\'
        );
        CREATE TABLE IF NOT EXISTS system_activity_log (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          created_at TEXT NOT NULL,
          actor_email TEXT NOT NULL,
          actor_role TEXT NOT NULL,
          action TEXT NOT NULL,
          details TEXT NOT NULL DEFAULT \'\'
        );
        CREATE TABLE IF NOT EXISTS system_settings (
          key TEXT PRIMARY KEY,
          value TEXT NOT NULL
        );'
    );
}

function hs_migrate(PDO $pdo): void
{
    hs_ensure_extension_tables($pdo);

    $pdo->exec("INSERT OR IGNORE INTO system_settings (key, value) VALUES ('alert_poll_interval_seconds', '300')");

    $hCount = (int) $pdo->query('SELECT COUNT(*) FROM hospitals')->fetchColumn();
    if ($hCount === 0) {
        $pdo->exec(
            "INSERT INTO hospitals (nom, adresse, telephone) VALUES ('Centre Hospitalier Principal', '100 Rue Santé', '+33-1-23-45-67-89')"
        );
    }

    hs_add_column_if_missing($pdo, 'users', 'adresse', "TEXT NOT NULL DEFAULT ''");
    hs_add_column_if_missing($pdo, 'users', 'numero_dossier', 'TEXT');
    hs_add_column_if_missing($pdo, 'users', 'doctor_email', 'TEXT');

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS device_requests (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          patient_email TEXT NOT NULL,
          doctor_email TEXT NOT NULL,
          device_id INTEGER NOT NULL,
          statut TEXT NOT NULL DEFAULT \'EnAttente\',
          commentaire TEXT NOT NULL DEFAULT \'\',
          requested_at TEXT NOT NULL,
          resolved_at TEXT
        )'
    );

    hs_add_column_if_missing($pdo, 'devices', 'hospital_id', 'INTEGER NOT NULL DEFAULT 1');
    hs_add_column_if_missing($pdo, 'devices', 'statut', "TEXT NOT NULL DEFAULT 'Disponible'");
    hs_add_column_if_missing($pdo, 'devices', 'patient_email', 'TEXT');
    hs_add_column_if_missing($pdo, 'devices', 'date_attribution', 'TEXT');
    hs_add_column_if_missing($pdo, 'devices', 'category', "TEXT NOT NULL DEFAULT 'Materiel'");
    hs_add_column_if_missing($pdo, 'devices', 'identified_at', 'TEXT');

    hs_add_column_if_missing($pdo, 'health_configs', 'poll_interval_seconds', 'INTEGER');

    $stmt = $pdo->query("SELECT email FROM users WHERE numero_dossier IS NULL OR numero_dossier = ''");
    $emails = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
    foreach ($emails as $em) {
        $nd = 'HS-' . bin2hex(random_bytes(4)) . '-' . bin2hex(random_bytes(2));
        $u = $pdo->prepare('UPDATE users SET numero_dossier = ? WHERE email = ?');
        $u->execute([$nd, $em]);
    }

    $firstH = (int) $pdo->query('SELECT id FROM hospitals ORDER BY id LIMIT 1')->fetchColumn();
    if ($firstH > 0) {
        $pdo->exec('UPDATE devices SET hospital_id = ' . $firstH . ' WHERE hospital_id IS NULL OR hospital_id = 0');
    }

    $insDoc = $pdo->prepare(
        'INSERT OR IGNORE INTO doctors (email, password, "fullName", specialty, organization, "licenseId") VALUES (?,?,?,?,?,?)'
    );
    $insDoc->execute([
        'demo-doctor@example.com',
        password_hash('Doctor123!', PASSWORD_DEFAULT),
        'Dr Elena Vega',
        'Cardiology',
        'Centre Hospitalier Principal',
        'LIC-DEMO-001',
    ]);
    $pdo->exec(
        "UPDATE users SET doctor_email = 'demo-doctor@example.com'
         WHERE (doctor_email IS NULL OR doctor_email = '')
         AND email LIKE 'demo-patient-%@example.com'"
    );
}

/**
 * One-time example patients + devices so dashboards are not empty (flag in system_settings).
 */
function hs_seed_example_data(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT 1 FROM system_settings WHERE key = 'examples_seeded' LIMIT 1");
    if ($stmt && $stmt->fetchColumn()) {
        return;
    }

    $hid = (int) $pdo->query('SELECT id FROM hospitals ORDER BY id LIMIT 1')->fetchColumn();
    if ($hid < 1) {
        return;
    }

    $pdo->beginTransaction();
    try {
        $insDoc = $pdo->prepare(
            'INSERT OR IGNORE INTO doctors (email, password, "fullName", specialty, organization, "licenseId") VALUES (?,?,?,?,?,?)'
        );
        $insDoc->execute([
            'demo-doctor@example.com',
            password_hash('Doctor123!', PASSWORD_DEFAULT),
            'Dr Elena Vega',
            'Cardiology',
            'Centre Hospitalier Principal',
            'LIC-DEMO-001',
        ]);

        $patients = [
            ['demo-patient-1@example.com', password_hash('Patient123!', PASSWORD_DEFAULT), 'Alex Martin', '0601000001', '1992-05-10', 'HS-DEMO-2026-P01'],
            ['demo-patient-2@example.com', password_hash('Patient456!', PASSWORD_DEFAULT), 'Samira Benali', '0601000002', '1988-11-22', 'HS-DEMO-2026-P02'],
            ['demo-patient-3@example.com', password_hash('Patient789!', PASSWORD_DEFAULT), 'Jordan Lee', '0601000003', '1995-03-08', 'HS-DEMO-2026-P03'],
        ];
        $insU = $pdo->prepare(
            'INSERT OR IGNORE INTO users (email, password, "fullName", phone, dob, "deviceType", adresse, numero_dossier, doctor_email) VALUES (?,?,?,?,?,?,?,?,?)'
        );
        foreach ($patients as $p) {
            $insU->execute([$p[0], $p[1], $p[2], $p[3], $p[4], '', '', $p[5], 'demo-doctor@example.com']);
        }
        $pdo->exec("UPDATE users SET doctor_email = 'demo-doctor@example.com' WHERE doctor_email IS NULL OR doctor_email = ''");

        $devices = [
            ['SmartWatch Demo A1', 'Smart Watch', 'DEMO-SN-2026-0001'],
            ['GlucoSense Demo X2', 'Glucose Monitor', 'DEMO-SN-2026-0002'],
            ['CardioTrack Demo 3', 'Heart Sensor', 'DEMO-SN-2026-0003'],
            ['BPGuard Demo Pro', 'Blood Pressure Monitor', 'DEMO-SN-2026-0004'],
            ['OxyPulse Demo Mini', 'Pulse Oximeter', 'DEMO-SN-2026-0005'],
            ['TempScan Demo T1', 'Smart Thermometer', 'DEMO-SN-2026-0006'],
        ];
        $insD = $pdo->prepare(
            "INSERT OR IGNORE INTO devices (name, type, serial_number, hospital_id, statut, category) VALUES (?,?,?,?, 'Disponible', 'Materiel')"
        );
        foreach ($devices as $d) {
            $insD->execute([$d[0], $d[1], $d[2], $hid]);
        }

        $c = (int) $pdo->query(
            "SELECT COUNT(*) FROM etat_sante WHERE patient_email = 'demo-patient-1@example.com'"
        )->fetchColumn();
        if ($c === 0) {
            $insE = $pdo->prepare(
                'INSERT INTO etat_sante (patient_email, doctor_email, tension, temperature, rythme_cardiaque, date_mesure, commentaires) VALUES (?,?,?,?,?,?,?)'
            );
            $insE->execute([
                'demo-patient-1@example.com',
                null,
                '118/76',
                36.6,
                72,
                gmdate('Y-m-d\TH:i', strtotime('-2 days')),
                'Example reading — morning check.',
            ]);
            $insE->execute([
                'demo-patient-1@example.com',
                null,
                '122/80',
                37.1,
                78,
                gmdate('Y-m-d\TH:i', strtotime('-1 day')),
                'Example reading — follow-up.',
            ]);
        }

        $hc = (int) $pdo->query('SELECT COUNT(*) FROM health_configs')->fetchColumn();
        if ($hc === 0) {
            $insH = $pdo->prepare(
                'INSERT OR IGNORE INTO health_configs (parameter, min_value, max_value, unit, poll_interval_seconds) VALUES (?,?,?,?,?)'
            );
            $rows = [
                ['Heart Rate', 60, 100, 'bpm', 300],
                ['Blood Pressure', 90, 140, 'mmHg', 300],
                ['Body Temperature', 36.0, 37.5, '°C', 600],
                ['SpO2', 95, 100, '%', 300],
            ];
            foreach ($rows as $row) {
                $insH->execute($row);
            }
        }

        $pdo->exec("INSERT OR IGNORE INTO system_settings (key, value) VALUES ('examples_seeded', '1')");
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('hs_seed_example_data: ' . $e->getMessage());
    }
}

function hs_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $root = dirname(__DIR__);
    $dbDir = $root . DIRECTORY_SEPARATOR . 'database';
    if (!is_dir($dbDir) && !@mkdir($dbDir, 0755, true) && !is_dir($dbDir)) {
        throw new RuntimeException('Cannot create database directory: ' . $dbDir);
    }
    $dbFile = $dbDir . DIRECTORY_SEPARATOR . 'health_security.db';
    $schemaFile = $dbDir . DIRECTORY_SEPARATOR . 'schema.sql';

    $sql = @file_get_contents($schemaFile);
    if ($sql === false || $sql === '') {
        throw new RuntimeException('Missing or empty database/schema.sql');
    }

    $pdo = new PDO('sqlite:' . $dbFile, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $pdo->exec($sql);
    hs_migrate($pdo);
    require_once __DIR__ . '/auth.php';
    hs_seed_invite_codes($pdo);
    hs_seed_example_data($pdo);
    hs_upgrade_demo_passwords($pdo);

    return $pdo;
}
