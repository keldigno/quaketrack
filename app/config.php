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
define('ALARM_HOLD_SEC',  (int)(getenv('ALARM_HOLD_SEC') ?: '3'));    // alarm badge stays ON this many seconds after a detected vibration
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

// ======================= VIBRATION INTENSITY LABELS =======================
// A binary vibration sensor cannot give a real quake magnitude, so we derive a
// simple intensity level from the value the ESP32 sends:
//   2 = Low  (single knock / bump)
//   4 = Medium (several triggers in a short window)
//   6 = High (sustained shaking)
function intensity_label($mag) {
    $m = (float)$mag;
    if ($m >= 5) return 'High';
    if ($m >= 3) return 'Medium';
    return 'Low';
}

// ======================= DATABASE UPDATE (runs by itself, once per visitor session) =======================
// Adds what the app needs: sites table, per-device tokens, rate-limit counters,
// and the duration_sec / site_id columns on earthquakes. Safe to run many times.
function ensure_schema($pdo) {
    if (!empty($_SESSION['schema_ok_v4'])) return;
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_state (k VARCHAR(40) PRIMARY KEY, v VARCHAR(255) NOT NULL)');
        // Table of vibration sensor sites (admin-managed names keyed by device token).
        $pdo->exec('CREATE TABLE IF NOT EXISTS sites (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL UNIQUE,
            device_key VARCHAR(60) NULL UNIQUE,
            notes VARCHAR(300) NULL,
            device_token_hash VARCHAR(255) NULL,
            device_token_hint VARCHAR(24) NULL,
            device_token_created_at DATETIME NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            last_seen_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
        // Per-minute request counters for the IoT API (one row per rate-limit bucket).
        $pdo->exec('CREATE TABLE IF NOT EXISTS request_limits (
            bucket CHAR(64) PRIMARY KEY,
            hits INT NOT NULL DEFAULT 0,
            expires_at DATETIME NOT NULL
        )');
        // Existing sites gain per-device token and status columns.
        if (!$pdo->query("SHOW COLUMNS FROM sites LIKE 'device_token_hash'")->fetch()) {
            $pdo->exec('ALTER TABLE sites ADD COLUMN device_token_hash VARCHAR(255) NULL AFTER notes');
        }
        if (!$pdo->query("SHOW COLUMNS FROM sites LIKE 'device_token_hint'")->fetch()) {
            $pdo->exec('ALTER TABLE sites ADD COLUMN device_token_hint VARCHAR(24) NULL AFTER device_token_hash');
        }
        if (!$pdo->query("SHOW COLUMNS FROM sites LIKE 'device_token_created_at'")->fetch()) {
            $pdo->exec('ALTER TABLE sites ADD COLUMN device_token_created_at DATETIME NULL AFTER device_token_hint');
        }
        if (!$pdo->query("SHOW COLUMNS FROM sites LIKE 'is_active'")->fetch()) {
            $pdo->exec('ALTER TABLE sites ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER device_token_created_at');
        }
        if (!$pdo->query("SHOW COLUMNS FROM sites LIKE 'last_seen_at'")->fetch()) {
            $pdo->exec('ALTER TABLE sites ADD COLUMN last_seen_at DATETIME NULL AFTER is_active');
        }
        $hasDuration = $pdo->query("SHOW COLUMNS FROM earthquakes LIKE 'duration_sec'")->fetch();
        if (!$hasDuration) {
            $pdo->exec('ALTER TABLE earthquakes ADD COLUMN duration_sec INT NULL AFTER depth_km');
        }
        $hasSiteId = $pdo->query("SHOW COLUMNS FROM earthquakes LIKE 'site_id'")->fetch();
        if (!$hasSiteId) {
            $pdo->exec('ALTER TABLE earthquakes ADD COLUMN site_id INT NULL AFTER duration_sec');
        }
        // Admin accounts can now store an optional full name.
        $hasName = $pdo->query("SHOW COLUMNS FROM users LIKE 'name'")->fetch();
        if (!$hasName) {
            $pdo->exec('ALTER TABLE users ADD COLUMN name VARCHAR(80) NULL AFTER username');
        }
        $_SESSION['schema_ok_v4'] = true;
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

// ======================= DEVICE TOKENS =======================
// Every sensor site has its own token. The plain token is shown once when it is
// created; only a bcrypt hash is stored, so it cannot be read back later.
function new_device_token() {
    return bin2hex(random_bytes(24));   // 48 hex characters
}

// Short, non-secret label so an admin can tell tokens apart in the sites list.
function device_token_hint($token) {
    return substr($token, 0, 6) . "\u{2026}" . substr($token, -4);
}

// Per-minute request limiter for the IoT API. Buckets are named "scope:value".
// Ends the request with 429 when the bucket is over its limit.
function api_throttle($pdo, $bucket, $limit) {
    $key = hash('sha256', $bucket);
    try {
        $pdo->prepare('INSERT INTO request_limits (bucket, hits, expires_at)
                       VALUES (?, 1, DATE_ADD(NOW(), INTERVAL 1 MINUTE))
                       ON DUPLICATE KEY UPDATE
                         hits = IF(expires_at <= NOW(), 1, hits + 1),
                         expires_at = IF(expires_at <= NOW(), DATE_ADD(NOW(), INTERVAL 1 MINUTE), expires_at)')
            ->execute([$key]);
        $stmt = $pdo->prepare('SELECT hits FROM request_limits WHERE bucket = ?');
        $stmt->execute([$key]);
        $hits = (int)$stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Rate limit check failed: ' . $e->getMessage());
        return;   // never reject a reading just because the limiter is unavailable
    }
    if ($hits > $limit) {
        header('Retry-After: 60');
        http_response_code(429);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Too many requests. Try again in a minute.']);
        exit;
    }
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

// Numbers for the admin dashboard (used by dashboard.php for the first page load, and by api_stats.php for live updates).
// Sensor-driven: no USGS sync anymore.
function dashboard_data($pdo) {
    $now = time();
    $hold = ALARM_HOLD_SEC;

    // Stats over all vibration events.
    $s = $pdo->query('SELECT COUNT(*) AS total, MAX(magnitude) AS highest, AVG(magnitude) AS average
                      FROM earthquakes')->fetch();
    // Events today.
    $today = (int)$pdo->query('SELECT COUNT(*) FROM earthquakes WHERE DATE(occurred_at) = CURDATE()')->fetchColumn();

    // Most recent event (for last-detected and alarm status).
    $last = $pdo->query('SELECT * FROM earthquakes ORDER BY occurred_at DESC, id DESC LIMIT 1')->fetch();

    $lastEvent = null;
    $alarm = 'off';
    $alarmUntil = null;
    $lastAgeSec = null;
    if ($last) {
        $ts = strtotime($last['occurred_at']);
        $duration = $last['duration_sec'] !== null ? (int)$last['duration_sec'] : $hold;
        $expires = $ts + $duration;
        $alarm = ($ts <= $now && $now <= $expires) ? 'on' : 'off';
        $alarmUntil = date('h:i:s A', $expires);
        $lastAgeSec = max(0, $now - $ts);
        $lastEvent = [
            'when'     => date('M d, Y h:i A', $ts),
            'location' => $last['location'],
            'mag'      => number_format((float)$last['magnitude'], 1),
            'intensity'=> intensity_label($last['magnitude']),
            'duration' => $last['duration_sec'] !== null ? (int)$last['duration_sec'] : null,
            'occurred_at' => date('Y-m-d H:i:s', $ts),
            'age_sec'  => $lastAgeSec,
        ];
    }

    // Recent list for dashboard cards.
    $recent = [];
    foreach ($pdo->query('SELECT * FROM earthquakes ORDER BY occurred_at DESC, id DESC LIMIT 5')->fetchAll() as $r) {
        $recent[] = [
            'when'     => date('M d, Y h:i A', strtotime($r['occurred_at'])),
            'location' => $r['location'],
            'mag'      => number_format((float)$r['magnitude'], 1),
            'intensity'=> intensity_label($r['magnitude']),
            'duration' => $r['duration_sec'] !== null ? (int)$r['duration_sec'] : null,
        ];
    }

    return [
        'stats'  => [
            'total'   => (int)$s['total'],
            'today'   => $today,
            'highest' => $s['highest'] === null ? '-' : number_format((float)$s['highest'], 1),
            'average' => $s['average'] === null ? '-' : number_format((float)$s['average'], 1),
        ],
        'last_event' => $lastEvent,
        'last_age_sec' => $lastAgeSec,
        'alarm'   => $alarm,
        'alarm_until' => $alarmUntil,
        'recent'  => $recent,
        'checked' => date('h:i:s A'),
    ];
}
