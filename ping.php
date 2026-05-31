<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

echo json_encode([
    'ok' => true,
    'php' => PHP_VERSION,
    'time' => gmdate('c'),
    'hint' => 'If you see JSON here, Apache and PHP are running. Next open api/db.php via any page that uses the app, or delete database/health_security.db once if the DB is corrupt.',
]);
