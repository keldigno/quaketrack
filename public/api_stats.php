<?php
// api_stats.php - live numbers for the admin dashboard (JSON). Admin only.
// GET  = normal refresh (also auto-adds new earthquakes, at most once every 5 minutes)
// POST = the "Check USGS now" button (needs the CSRF token, at most once every 20 seconds)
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
    $sync = sync_usgs($pdo, 20);
} else {
    $sync = sync_usgs($pdo, SYNC_EVERY);
}

$data = dashboard_data($pdo);
$data['sync']['error']   = $sync['error'];
$data['sync']['skipped'] = $sync['skipped'];
$data['sync']['added_now'] = $sync['added'];
echo json_encode($data);
