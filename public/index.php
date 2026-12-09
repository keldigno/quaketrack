<?php
// index.php - PUBLIC home page: live vibration monitor. No login needed.
// Rebuilt for the vibration-sensor system: alarm status, last detection,
// today's event count, recent events. No USGS, no map.
require __DIR__ . '/../app/config.php';

$d = dashboard_data($pdo);      // first load; after that JavaScript refreshes it
$recent = $d['recent'];
$alarmOn = $d['alarm'] === 'on';
$lastAge = $d['last_age_sec'];

function age_text($sec) {
    if ($sec === null) return 'No events yet';
    if ($sec < 5) return 'Just now';
    if ($sec < 60) return $sec . ' seconds ago';
    $m = intdiv($sec, 60);
    if ($m < 60) return $m . ' minute' . ($m == 1 ? '' : 's') . ' ago';
    $h = intdiv($m, 60);
    return $h . ' hour' . ($h == 1 ? '' : 's') . ' ago';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Live Vibration Monitor | QuakeTrack</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <div class="pubbar">
    <div class="brand" style="margin:0">Quake<span>Track</span> <small>Vibration Monitor</small></div>
    <div class="pubright">
      <?php if (isset($_SESSION['username'])): ?>
        <a href="dashboard.php" class="btn">Go to Dashboard</a>
      <?php else: ?>
        <a href="login.php" class="btn">Admin Login</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="pubmain">
    <div class="cards">
      <div class="card">
        <small>ALARM STATUS</small>
        <b id="alarm-status"><?= $alarmOn ? 'ON' : 'OFF' ?></b>
      </div>
      <div class="card"><small>LAST DETECTED</small><b id="last-detected"><?= e(age_text($lastAge)) ?></b></div>
      <div class="card"><small>EVENTS TODAY</small><b id="today"><?= (int)$d['stats']['today'] ?></b></div>
      <div class="card"><small>TOTAL EVENTS</small><b id="total"><?= (int)$d['stats']['total'] ?></b></div>
    </div>

    <div class="box">
      <h3>Recent Vibration Events</h3>
      <table>
        <tr><th>Time</th><th>Site</th><th>Intensity</th><th>Duration</th></tr>
        <tbody id="recent">
        <?php foreach ($recent as $r): ?>
        <tr>
          <td><?= e($r['when']) ?></td>
          <td><?= e($r['location']) ?></td>
          <td><?= e($r['intensity']) ?></td>
          <td><?= $r['duration'] === null ? '-' : (int)$r['duration'] . 's' ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="4">No vibration events yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
      <p class="small" id="status">Live updates every second.</p>
    </div>

    <p class="footer">
      Sensor-driven vibration monitoring. A binary vibration sensor reports each detected shake;
      <b>Intensity</b> (Low / Medium / High) is derived from trigger frequency, not a real earthquake magnitude.
      This is a school project, <b>not</b> an official warning system.
      Alarm stays on <?= (int)ALARM_HOLD_SEC ?> seconds after the last detected vibration.
    </p>
  </div>

  <script>
    function esc(text) { var d = document.createElement('div'); d.textContent = text; return d.innerHTML; }
    function setText(id, value) { document.getElementById(id).textContent = value; }

    function formatAge(sec) {
      if (sec === null || sec === undefined) return 'No events yet';
      sec = Math.max(0, parseInt(sec, 10) || 0);
      if (sec < 5) return 'Just now';
      if (sec < 60) return sec + ' seconds ago';
      var m = Math.floor(sec / 60);
      if (m < 60) return m + ' minute' + (m === 1 ? '' : 's') + ' ago';
      var h = Math.floor(m / 60);
      return h + ' hour' + (h === 1 ? '' : 's') + ' ago';
    }

    function render(d) {
      var on = d.alarm === 'on';
      var alarmEl = document.getElementById('alarm-status');
      alarmEl.textContent = on ? 'ON' : 'OFF';
      alarmEl.style.color = on ? '#c0392b' : '';   // red when ON
      setText('last-detected', formatAge(d.last_age_sec));
      setText('today', d.stats.today);
      setText('total', d.stats.total);

      var rows = '';
      d.recent.forEach(function (r) {
        rows += '<tr><td>' + esc(r.when) + '</td><td>' + esc(r.location) + '</td><td>' +
                esc(r.intensity) + '</td><td>' + (r.duration === null ? '-' : esc(r.duration) + 's') + '</td></tr>';
      });
      document.getElementById('recent').innerHTML = rows || '<tr><td colspan="4">No vibration events yet.</td></tr>';
      setText('status', 'Updated ' + d.checked);
    }

    function refresh() {
      fetch('live_status.php', {credentials: 'same-origin'})
        .then(function (res) { if (!res.ok) throw new Error('bad response'); return res.json(); })
        .then(render)
        .catch(function () { setText('status', 'Connection problem. Trying again soon...'); });
    }

    refresh();                          // right away
    setInterval(refresh, 1000);         // then every second (must stay <= ALARM_HOLD_SEC)
  </script>
</body>
</html>
