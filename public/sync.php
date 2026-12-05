<?php
// sync.php - adds NEW Batangas earthquakes from USGS to the database.
// Called by the live map page in the background, or by a cron job:  php sync.php
// Safe for anyone to open: it takes no input and runs at most once every 5 minutes.
require __DIR__ . '/../app/config.php';

$cli = (PHP_SAPI === 'cli');
$result = sync_usgs($pdo, $cli ? 0 : SYNC_EVERY);

if ($cli) {
    echo ($result['error'] ?? ($result['skipped'] ? 'Skipped (too soon)' : 'OK, added ' . $result['added'])) . PHP_EOL;
    exit;
}
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['ok' => $result['error'] === null, 'added' => $result['added'], 'skipped' => $result['skipped']]);
