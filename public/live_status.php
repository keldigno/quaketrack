<?php
// live_status.php - PUBLIC read-only JSON feed for the live vibration monitor.
// No login required. Poll every 1-2 seconds (must stay <= ALARM_HOLD_SEC).
require __DIR__ . '/../app/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$d = dashboard_data($pdo);

$last = $d['last_event'];
echo json_encode([
    'ok'          => true,
    'alarm'       => $d['alarm'],               // 'on' / 'off'
    'alarm_until' => $d['alarm_until'],
    'checked'     => $d['checked'],
    'last_detected' => $last ? $last['when'] : null,   // human-readable
    'last_age_sec'  => $d['last_age_sec'],             // seconds since last event
    'last_location' => $last ? $last['location'] : null,
    'last_intensity'=> $last ? $last['intensity'] : null,
    'stats'       => [
        'total' => $d['stats']['total'],
        'today' => $d['stats']['today'],
    ],
    'recent'      => $d['recent'],
], JSON_UNESCAPED_SLASHES);
