-- Smart Health Security — columns only (same names as localStorage JSON in the HTML pages)
-- users: hs_user_registry | admins: hs_admin_registry | doctors: hs_doctor_registry

-- End users / patients
CREATE TABLE IF NOT EXISTS users (
  email TEXT PRIMARY KEY COLLATE NOCASE,
  password TEXT NOT NULL,
  "fullName" TEXT NOT NULL,
  phone TEXT NOT NULL,
  dob TEXT NOT NULL,
  "deviceType" TEXT NOT NULL DEFAULT '',
  doctor_email TEXT
);

-- Patient device requests awaiting doctor approval
CREATE TABLE IF NOT EXISTS device_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_email TEXT NOT NULL,
  doctor_email TEXT NOT NULL,
  device_id INTEGER NOT NULL,
  statut TEXT NOT NULL DEFAULT 'EnAttente',
  commentaire TEXT NOT NULL DEFAULT '',
  requested_at TEXT NOT NULL,
  resolved_at TEXT
);

-- Administrators
CREATE TABLE IF NOT EXISTS administrators (
  email TEXT PRIMARY KEY COLLATE NOCASE,
  password TEXT NOT NULL,
  "fullName" TEXT NOT NULL,
  organization TEXT NOT NULL
);

-- Clinical staff
CREATE TABLE IF NOT EXISTS doctors (
  email TEXT PRIMARY KEY COLLATE NOCASE,
  password TEXT NOT NULL,
  "fullName" TEXT NOT NULL,
  specialty TEXT NOT NULL,
  organization TEXT NOT NULL,
  "licenseId" TEXT NOT NULL
);

-- Track available health monitoring hardware
CREATE TABLE IF NOT EXISTS devices (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  type TEXT NOT NULL,
  serial_number TEXT UNIQUE NOT NULL
);

-- Global health monitoring thresholds (e.g., Heart Rate, Temperature)
CREATE TABLE IF NOT EXISTS health_configs (
  parameter TEXT PRIMARY KEY,
  min_value REAL,
  max_value REAL,
  unit TEXT
);

-- UML extensions: hospitals, prescriptions, health records, claims, audit log, settings
CREATE TABLE IF NOT EXISTS hospitals (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nom TEXT NOT NULL,
  adresse TEXT NOT NULL DEFAULT '',
  telephone TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS prescriptions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  doctor_email TEXT NOT NULL,
  patient_email TEXT NOT NULL,
  date_prescription TEXT NOT NULL,
  description TEXT NOT NULL,
  statut TEXT NOT NULL DEFAULT 'Validee'
);

CREATE TABLE IF NOT EXISTS etat_sante (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_email TEXT NOT NULL,
  doctor_email TEXT,
  tension TEXT NOT NULL DEFAULT '',
  temperature REAL NOT NULL DEFAULT 0,
  rythme_cardiaque INTEGER NOT NULL DEFAULT 0,
  date_mesure TEXT NOT NULL,
  commentaires TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS reclamations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_email TEXT NOT NULL,
  device_id INTEGER,
  date_reclamation TEXT NOT NULL,
  statut TEXT NOT NULL DEFAULT 'EnAttente',
  commentaire TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS system_activity_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  created_at TEXT NOT NULL,
  actor_email TEXT NOT NULL,
  actor_role TEXT NOT NULL,
  action TEXT NOT NULL,
  details TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS system_settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL
);
