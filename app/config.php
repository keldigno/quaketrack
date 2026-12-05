<?php
// config.php - included by every page: settings, session, database, security helpers.

// ============ DATABASE SETTINGS (env overrides for Docker/prod) ============
// Get them from your hosting control panel (MySQL Databases section).
// Environment variables override these defaults (used by Docker / VPS).
define('DB_HOST',         getenv('DB_HOST')      ?: '127.0.0.1');      // online: often 'localhost' or something like 'sql123.yourhost.com'
define('DB_NAME',         getenv('DB_NAME')      ?: 'quake_finals');   // online: the database name your host gave you
define('DB_USER',         getenv('DB_USER')      ?: 'root');           // online: NEVER use root. Use the database user from your host
define('DB_PASS',         getenv('DB_PASS')      ?: '');               // online: the strong password you created
define('SHOW_ERRORS',     filter_var(getenv('SHOW_ERRORS') ?: '0', FILTER_VALIDATE_BOOLEAN)); // set to true ONLY while fixing problems, then back to false
define('SYNC_EVERY',      (int)(getenv('SYNC_EVERY') ?: '300'));       // auto-add new earthquakes from USGS at most once every 300 seconds (5 minutes)
define('SYNC_MIN_MAG',    (float)(getenv('SYNC_MIN_MAG') ?: '2.5'));   // smallest magnitude that is added automatically
define('IOT_API_KEY_HASH',getenv('IOT_API_KEY_HASH') ?: 'e37223a7d071ade953658ce2875d1a82a3b740f382ce22295a0b4a2eddb2d822'); // SHA-256 of the IoT device token
// =======================================================================

// Hide error details from visitors (they are written to the server log instead).
ini_set('display_errors', SHOW_ERRORS ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Use Philippine time everywhere (PHP and MySQL).
date_default_timezone_set('Asia/Manila');

// Safer session cookie: not readable by JavaScript, only sent over HTTPS when the site uses HTTPS.
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
      || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
session_start();

// Basic protection headers.
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');

// Connect to MySQL with PDO.
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    error_log('DB connection failed: ' . $e->getMessage());
    die(SHOW_ERRORS ? 'DB error: ' . $e->getMessage() : 'The system is temporarily unavailable. Please try again later.');
}

// Safely print text on a page (prevents XSS).
function e($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

// Put at the top of every page that needs a logged-in admin.
function require_login() {
    if (!isset($_SESSION['username'])) {
        header('Location: login.php');
        exit;
    }
}

// CSRF protection: every form carries a secret token; the server checks it on submit.
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}
function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}
function check_csrf() {
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        die('Invalid request. Go back, refresh the page and try again.');
    }
}

// ======================= BATANGAS AREA (used by the map AND the auto-import) =======================
// Rough outline of Batangas province as [latitude, longitude] points (mainland + nearby waters + Verde Island).
// Only earthquakes inside this outline are shown or saved. Edit the points to make the area bigger or smaller.
const BATANGAS_AREA = [
    [14.22, 120.60], [14.18, 120.80], [14.09, 120.93], [14.12, 121.05], [14.14, 121.17],
    [14.10, 121.25], [13.98, 121.34], [13.88, 121.45], [13.75, 121.52], [13.60, 121.40],
    [13.50, 121.15], [13.55, 120.95], [13.60, 120.80], [13.70, 120.62], [13.78, 120.50],
    [13.95, 120.50], [14.10, 120.52],
];

// Is this point inside the Batangas outline? (ray-casting test)
function in_batangas($lat, $lon) {
    $inside = false;
    $n = count(BATANGAS_AREA);
    for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
        $yi = BATANGAS_AREA[$i][0]; $xi = BATANGAS_AREA[$i][1];
        $yj = BATANGAS_AREA[$j][0]; $xj = BATANGAS_AREA[$j][1];
        if ((($yi > $lat) !== ($yj > $lat)) && ($lon < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi)) {
            $inside = !$inside;
        }
    }
    return $inside;
}

// ======================= DATABASE UPDATE (runs by itself, once per visitor session) =======================
// Adds what the auto-import needs: a "usgs_id" column (so the same earthquake is never added twice)
// and a small "app_state" table (remembers when we last checked USGS). Safe to run many times.
function ensure_schema($pdo) {
    if (!empty($_SESSION['schema_ok_v2'])) return;
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_state (k VARCHAR(40) PRIMARY KEY, v VARCHAR(255) NOT NULL)');
        $has = $pdo->query("SHOW COLUMNS FROM earthquakes LIKE 'usgs_id'")->fetch();
        if (!$has) {
            $pdo->exec('ALTER TABLE earthquakes ADD COLUMN usgs_id VARCHAR(40) NULL, ADD UNIQUE KEY uq_usgs_id (usgs_id)');
        }
        // Admin accounts can now store an optional full name.
        $hasName = $pdo->query("SHOW COLUMNS FROM users LIKE 'name'")->fetch();
        if (!$hasName) {
            $pdo->exec('ALTER TABLE users ADD COLUMN name VARCHAR(80) NULL AFTER username');
        }
        $_SESSION['schema_ok_v2'] = true;
    } catch (PDOException $e) {
        error_log('Schema update failed: ' . $e->getMessage());   // never break the page because of this
    }
}
ensure_schema($pdo);

function get_state($pdo, $key, $default = null) {
    try {
        $stmt = $pdo->prepare('SELECT v FROM app_state WHERE k = ?');
        $stmt->execute([$key]);
        $v = $stmt->fetchColumn();
        return $v === false ? $default : $v;
    } catch (PDOException $e) {
        return $default;
    }
}
function set_state($pdo, $key, $value) {
    $pdo->prepare('INSERT INTO app_state (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')
        ->execute([$key, (string)$value]);
}

// Download a web page (tries cURL first, then file_get_contents). Returns the text, or null if it failed.
function http_get($url) {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => true,  CURLOPT_USERAGENT => 'QuakeTrack/1.0 (school project)',
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body !== false && $code == 200) return $body;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 12, 'header' => "User-Agent: QuakeTrack/1.0 (school project)\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    return $body === false ? null : $body;
}

// AUTO-ADD earthquakes: asks USGS for the last 30 days inside the Batangas area and saves the NEW ones.
// It will not run again until $minGap seconds have passed, so many visitors cannot spam USGS.
// Returns ['added' => how many new rows, 'skipped' => true if it was too soon, 'error' => text or null].
function sync_usgs($pdo, $minGap = SYNC_EVERY) {
    $out = ['added' => 0, 'skipped' => false, 'error' => null];
    try {
        $now = time();

        // Claim the "turn" first. If another visitor already did it a moment ago, we stop here.
        $pdo->exec("INSERT IGNORE INTO app_state (k, v) VALUES ('last_sync', '0')");
        $claim = $pdo->prepare("UPDATE app_state SET v = ? WHERE k = 'last_sync' AND CAST(v AS UNSIGNED) <= ?");
        $claim->execute([(string)$now, $now - $minGap]);
        if ($claim->rowCount() < 1) {
            $out['skipped'] = true;
            return $out;
        }

        $lats = array_column(BATANGAS_AREA, 0);
        $lons = array_column(BATANGAS_AREA, 1);
        $url = 'https://earthquake.usgs.gov/fdsnws/event/1/query?format=geojson&orderby=time&limit=500'
             . '&minlatitude=' . min($lats) . '&maxlatitude=' . max($lats)
             . '&minlongitude=' . min($lons) . '&maxlongitude=' . max($lons)
             . '&minmagnitude=' . SYNC_MIN_MAG . '&starttime=' . gmdate('Y-m-d', $now - 30 * 86400);

        $body = http_get($url);
        if ($body === null) throw new RuntimeException('Could not reach USGS');
        $data = json_decode($body, true);
        if (!is_array($data) || !isset($data['features'])) throw new RuntimeException('USGS sent unexpected data');

        $insert = $pdo->prepare('INSERT IGNORE INTO earthquakes (location, occurred_at, magnitude, depth_km, description, latitude, longitude, usgs_id)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($data['features'] as $f) {
            $p = $f['properties'] ?? [];
            $c = $f['geometry']['coordinates'] ?? null;          // [longitude, latitude, depth]
            if (!isset($f['id'], $p['mag'], $p['time']) || !is_array($c) || count($c) < 3) continue;
            if ($p['mag'] < SYNC_MIN_MAG) continue;
            if (!in_batangas((float)$c[1], (float)$c[0])) continue;   // inside the box but not Batangas

            $insert->execute([
                substr((string)($p['place'] ?? 'Batangas, Philippines'), 0, 150),
                date('Y-m-d H:i:s', (int)floor($p['time'] / 1000)),
                round((float)$p['mag'], 1),
                min(700, max(0, round((float)$c[2], 1))),
                'Auto-added from USGS',
                round((float)$c[1], 6),
                round((float)$c[0], 6),
                substr((string)$f['id'], 0, 40),
            ]);
            $out['added'] += $insert->rowCount();
        }

        set_state($pdo, 'last_ok', $now);
        set_state($pdo, 'last_added', $out['added']);
    } catch (Throwable $e) {
        error_log('USGS sync failed: ' . $e->getMessage());
        $out['error'] = 'Could not check USGS right now.';
    }
    return $out;
}

// Numbers for the admin dashboard (used by dashboard.php for the first page load, and by api_stats.php for live updates).
function dashboard_data($pdo) {
    $s = $pdo->query('SELECT COUNT(*) AS total, MAX(magnitude) AS highest, AVG(magnitude) AS average,
                      SUM(magnitude >= 5) AS strong FROM earthquakes')->fetch();
    $recent = [];
    foreach ($pdo->query('SELECT * FROM earthquakes ORDER BY occurred_at DESC LIMIT 5')->fetchAll() as $r) {
        $recent[] = [
            'when'     => date('M d, Y h:i A', strtotime($r['occurred_at'])),
            'location' => $r['location'],
            'mag'      => number_format($r['magnitude'], 1),
            'depth'    => number_format($r['depth_km'], 1),
        ];
    }

    $lastOk = (int)get_state($pdo, 'last_ok', 0);
    return [
        'stats'  => [
            'total'   => (int)$s['total'],
            'highest' => $s['highest'] === null ? '-' : number_format($s['highest'], 1),
            'average' => $s['average'] === null ? '-' : number_format($s['average'], 1),
            'strong'  => (int)$s['strong'],
        ],
        'recent' => $recent,
        'sync'   => [
            'last_ok'    => $lastOk ? date('M d, Y h:i:s A', $lastOk) : null,
            'last_added' => (int)get_state($pdo, 'last_added', 0),
        ],
        'checked' => date('h:i:s A'),
    ];
}
