<?php
// Admin dashboard: LIVE vibration event numbers + 5 latest records.
require __DIR__ . '/../app/config.php';
require_login();

$d = dashboard_data($pdo);      // first load; after that the page refreshes itself with JavaScript

$title = 'Dashboard';
$page = 'dashboard';

$highestRaw = $d['stats']['highest'];
$highestIntensity = $highestRaw === '-' ? '-' : intensity_label($highestRaw);

require __DIR__ . '/includes/header.php';
?>
<div class="box livebar">
  <span class="dot" id="dot"></span>
  <b id="alarm-badge" style="<?= $d['alarm'] == 'on' ? 'color:#c0392b' : '' ?>"><?= $d['alarm'] == 'on' ? 'ALARM ON' : 'ALARM OFF' ?></b>
  <span class="small" id="statusinfo">Checking live vibration events...</span>
</div>

<div class="cards">
  <div class="card"><small>TOTAL VIBRATION EVENTS</small><b id="s-total"><?= (int)$d['stats']['total'] ?></b></div>
  <div class="card"><small>EVENTS TODAY</small><b id="s-today"><?= (int)$d['stats']['today'] ?></b></div>
  <div class="card"><small>HIGHEST INTENSITY</small><b id="s-highest"><?= e($highestIntensity) ?></b></div>
  <div class="card"><small>LAST DETECTED</small><b id="s-last"><?= $d['last_age_sec'] === null ? 'No events yet' : 'Just now' ?></b></div>
</div>

<div class="box">
  <h3>Recent Vibration Events</h3>
  <table>
    <tr><th>Date</th><th>Location</th><th>Intensity</th><th>Duration</th></tr>
    <tbody id="recent">
    <?php foreach ($d['recent'] as $r): ?>
    <tr>
      <td><?= e($r['when']) ?></td>
      <td><?= e($r['location']) ?></td>
      <td><?= e($r['intensity']) ?></td>
      <td><?= $r['duration'] === null ? '-' : (int)$r['duration'] . 's' ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$d['recent']): ?><tr><td colspan="4">No records yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
  <p class="small">Each <code>0 → 1</code> vibration detection from a connected sensor adds an event. Numbers on this page refresh every second.</p>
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

  function intensityLabel(mag) {
    mag = parseFloat(mag);
    if (isNaN(mag)) return '-';
    if (mag >= 5) return 'High';
    if (mag >= 3) return 'Medium';
    return 'Low';
  }

  // Put the fresh numbers from api_stats.php on the page.
  function render(d) {
    var on = d.alarm === 'on';
    var badge = document.getElementById('alarm-badge');
    badge.textContent = on ? 'ALARM ON' : 'ALARM OFF';
    badge.style.color = on ? '#c0392b' : '';
    document.getElementById('dot').className = on ? 'dot' : 'dot off';

    setText('s-total', d.stats.total);
    setText('s-today', d.stats.today);
    setText('s-highest', d.stats.highest === '-' ? '-' : intensityLabel(d.stats.highest));
    setText('s-last', formatAge(d.last_age_sec));

    var rows = '';
    d.recent.forEach(function (r) {
      rows += '<tr><td>' + esc(r.when) + '</td><td>' + esc(r.location) + '</td><td>' + esc(r.intensity) +
              '</td><td>' + (r.duration === null ? '-' : esc(r.duration) + 's') + '</td></tr>';
    });
    document.getElementById('recent').innerHTML = rows || '<tr><td colspan="4">No records yet.</td></tr>';

    setText('statusinfo', 'Updated ' + d.checked + (on ? ' - vibration detected!' : ''));
  }

  function refresh() {
    fetch('api_stats.php', {credentials: 'same-origin'})
      .then(function (res) {
        if (res.status === 401) { location.href = 'login.php'; return null; }   // session ended
        if (!res.ok) throw new Error('bad response');
        return res.json();
      })
      .then(function (d) { if (d) render(d); })
      .catch(function () {
        setText('statusinfo', 'Connection problem. Trying again soon...');
        document.getElementById('dot').className = 'dot off';
      });
  }

  refresh();                                       // right away
  setInterval(refresh, 1000);                      // then every second
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
