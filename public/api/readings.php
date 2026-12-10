<?php
// IoT readings endpoint. Devices send POST requests with their site's device token.
// The payload is converted into a vibration event row so it appears in Records and History.
// The device key (sensor_id) selects the site; the token is verified against that site.
require __DIR__ . '/../../app/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function api_reply($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function input_value($data, $keys, $default = null) {
    foreach ($keys as $key) {
        if (array_key_exists($key, $data) && $data[$key] !== '' && $data[$key] !== null) {
            return $data[$key];
        }
    }
    return $default;
}

function bearer_token() {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^Bearer\s+(.+)$/i', trim($header), $matches)) {
        return trim($matches[1]);
    }
    return '';
}

function device_token() {
    foreach ([$_SERVER['HTTP_X_DEVICE_TOKEN'] ?? '', $_SERVER['HTTP_X_API_KEY'] ?? ''] as $value) {
        $value = trim((string)$value);
        if ($value !== '') return $value;
    }
    return bearer_token();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    api_reply(405, ['ok' => false, 'error' => 'Use POST.']);
}

// Limit spam per internet address before doing any real work.
api_throttle($pdo, 'sensor-ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 600);

$raw = file_get_contents('php://input');
if (strlen($raw) > 16384) {
    api_reply(413, ['ok' => false, 'error' => 'Payload too large.']);
}

$contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
if (str_contains($contentType, 'application/json')) {
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        api_reply(400, ['ok' => false, 'error' => 'Invalid JSON.']);
    }
} else {
    $data = $_POST;
}
if (!$data) {
    api_reply(400, ['ok' => false, 'error' => 'No data received.']);
}

// A device key is required so we know which site's token to check.
$device = trim((string)input_value($data, ['sensor_id', 'device_id', 'device', 'sensor'], ''));
if ($device === '') {
    api_reply(422, ['ok' => false, 'error' => 'sensor_id is required.']);
}

// Limit how often one device can post.
api_throttle($pdo, 'sensor-site:' . $device, 120);

// Authenticate: find the site by device key, then verify the per-device token.
$token = device_token();
$siteStmt = $pdo->prepare('SELECT * FROM sites WHERE device_key = ?');
$siteStmt->execute([$device]);
$site = $siteStmt->fetch();

if (!$site || empty($site['device_token_hash']) || $token === ''
    || !password_verify($token, $site['device_token_hash'])) {
    api_reply(401, ['ok' => false, 'error' => 'Invalid device token.']);
}
if ((int)($site['is_active'] ?? 1) !== 1) {
    api_reply(403, ['ok' => false, 'error' => 'This site is disabled.']);
}

// Timestamp is OPTIONAL. Use the device-supplied time when it is sane;
// otherwise (missing, unparseable, or outside the accepted window)
// stamp the event with server receipt time. Events are never rejected for clock issues.
$rawTime = input_value($data, ['occurred_at', 'timestamp', 'time', 'recorded_at', 'datetime']);
$timestamp = null;
if ($rawTime !== null) {
    if (is_numeric($rawTime)) {
        $timestamp = (int)$rawTime;
        if ($timestamp > 20000000000) {
            $timestamp = (int)($timestamp / 1000);   // Unix milliseconds
        }
    } else {
        $parsed = strtotime((string)$rawTime);
        $timestamp = $parsed === false ? null : $parsed;
    }
}

$now = time();
$timeSource = 'device';
if ($timestamp === null || $timestamp > $now + 300 || $timestamp < $now - 30 * 86400) {
    $timestamp = $now;
    $timeSource = 'server';
}

$magnitude = input_value($data, ['magnitude', 'mag', 'value']);
$depth = input_value($data, ['depth_km', 'depth'], 0);
$duration = input_value($data, ['duration_sec', 'duration'], ALARM_HOLD_SEC);
$latitude = input_value($data, ['latitude', 'lat']);
$longitude = input_value($data, ['longitude', 'lon', 'lng']);

if (!is_numeric($magnitude) || (float)$magnitude < 0 || (float)$magnitude > 10) {
    api_reply(422, ['ok' => false, 'error' => 'Magnitude must be between 0 and 10.']);
}
if (!is_numeric($depth) || (float)$depth < 0 || (float)$depth > 700) {
    api_reply(422, ['ok' => false, 'error' => 'Depth must be between 0 and 700 km.']);
}
if (!is_numeric($duration) || (float)$duration < 0 || (float)$duration > 86400) {
    api_reply(422, ['ok' => false, 'error' => 'Duration must be between 0 and 86400 seconds.']);
}
if ($latitude !== null && (!is_numeric($latitude) || (float)$latitude < -90 || (float)$latitude > 90)) {
    api_reply(422, ['ok' => false, 'error' => 'Latitude must be between -90 and 90.']);
}
if ($longitude !== null && (!is_numeric($longitude) || (float)$longitude < -180 || (float)$longitude > 180)) {
    api_reply(422, ['ok' => false, 'error' => 'Longitude must be between -180 and 180.']);
}
if (($latitude === null) !== ($longitude === null)) {
    api_reply(422, ['ok' => false, 'error' => 'Send both latitude and longitude, or neither.']);
}

$siteId = (int)$site['id'];
$siteName = $site['name'];

$location = trim((string)input_value($data, ['location', 'place'], ''));
if ($location === '') {
    $location = $siteName;
}

$notes = trim((string)input_value($data, ['description', 'notes', 'note'], ''));
if ($notes === '') {
    $notes = 'Vibration detected from sensor ' . $device;
}

try {
    $stmt = $pdo->prepare('INSERT INTO earthquakes
        (location, occurred_at, magnitude, depth_km, duration_sec, site_id, description, latitude, longitude)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        substr($location, 0, 150),
        date('Y-m-d H:i:s', $timestamp),
        round((float)$magnitude, 1),
        round((float)$depth, 1),
        $duration === null ? null : (int)$duration,
        $siteId,
        substr($notes, 0, 300),
        $latitude === null ? null : round((float)$latitude, 6),
        $longitude === null ? null : round((float)$longitude, 6),
    ]);
    $insertId = (int)$pdo->lastInsertId();
} catch (PDOException $e) {
    error_log('IoT reading insert failed: ' . $e->getMessage());
    api_reply(500, ['ok' => false, 'error' => 'Could not save reading.']);
}

// Remember when this device last reached us (shown on the Sensor Sites page).
try {
    $pdo->prepare('UPDATE sites SET last_seen_at = NOW() WHERE id = ?')->execute([$siteId]);
} catch (PDOException $e) {
    error_log('Update last_seen_at failed: ' . $e->getMessage());   // never fail the reading for this
}

api_reply(201, [
    'ok' => true,
    'id' => $insertId,
    'site' => $siteName,
    'received_at' => date('Y-m-d H:i:s'),
    'time_source' => $timeSource,   // 'device' = device-supplied time; 'server' = stamped on receipt
]);
