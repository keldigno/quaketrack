<?php
// api_stats.php - live numbers for the admin dashboard (JSON). Admin only.
// Sensor-driven: no USGS sync anymore.
require __DIR__ . '/../app/config.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

if (!isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(['error' => 'login']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    check_csrf();
}

echo json_encode(dashboard_data($pdo));
