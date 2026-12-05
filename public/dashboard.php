<?php
// Admin dashboard: LIVE earthquake numbers (auto-added from USGS) and 5 latest records.
require __DIR__ . '/../app/config.php';
require_login();

$d = dashboard_data($pdo);      // first load; after that the page refreshes itself with JavaScript

$title = 'Dashboard';
$page = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="box livebar">
  <span class="dot" id="dot"></span>
  <b>LIVE</b>
  <span class="small" id="syncinfo">Checking USGS for new Batangas earthquakes...</span>
  <button type="button" id="syncnow">Check USGS now</button>
</div>

<div class="cards">
  <div class="card"><small>TOTAL EARTHQUAKES</small><b id="s-total"><?= (int)$d['stats']['total'] ?></b></div>
  <div class="card"><small>HIGHEST MAGNITUDE</small><b id="s-highest"><?= e($d['stats']['highest']) ?></b></div>
  <div class="card"><small>AVERAGE MAGNITUDE</small><b id="s-average"><?= e($d['stats']['average']) ?></b></div>
  <div class="card"><small>MAGNITUDE 5.0 AND UP</small><b id="s-strong"><?= (int)$d['stats']['strong'] ?></b></div>
</div>

<div class="box">
  <h3>Recent Earthquakes</h3>
  <table>
    <tr><th>Date</th><th>Location</th><th>Magnitude</th><th>Depth</th></tr>
    <tbody id="recent">
    <?php foreach ($d['recent'] as $r): ?>
    <tr>
      <td><?= e($r['when']) ?></td>
      <td><?= e($r['location']) ?></td>
      <td><?= e($r['mag']) ?></td>
      <td><?= e($r['depth']) ?> km</td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$d['recent']): ?><tr><td colspan="4">No records yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
  <p class="small">New earthquakes inside Batangas (magnitude <?= SYNC_MIN_MAG ?> and up, from USGS) are added automatically. The numbers on this page refresh every 30 seconds.</p>
</div>

<script>
  var CSRF = <?= json_encode(csrf_token()) ?>;

  function esc(text) { var d = document.createElement('div'); d.textContent = text; return d.innerHTML; }
  function setText(id, value) { document.getElementById(id).textContent = value; }

  // Put the fresh numbers from api_stats.php on the page.
  function render(d) {
    setText('s-total', d.stats.total);   setText('s-highest', d.stats.highest);
    setText('s-average', d.stats.average); setText('s-strong', d.stats.strong);

    var rows = '';
    d.recent.forEach(function (r) {
      rows += '<tr><td>' + esc(r.when) + '</td><td>' + esc(r.location) + '</td><td>' + esc(r.mag) + '</td><td>' + esc(r.depth) + ' km</td></tr>';
    });
    document.getElementById('recent').innerHTML = rows || '<tr><td colspan="4">No records yet.</td></tr>';

    var info = 'Updated ' + d.checked + '. ';
    if (d.sync.error) info += d.sync.error + ' ';
    info += d.sync.last_ok ? 'Last USGS check: ' + d.sync.last_ok + ' (' + d.sync.last_added + ' new).' : 'No USGS check yet.';
    if (d.sync.added_now > 0) info += ' +' + d.sync.added_now + ' new earthquake(s) just added!';
    setText('syncinfo', info);
    document.getElementById('dot').className = d.sync.error ? 'dot off' : 'dot';
  }

  function refresh(force) {
    var options = {credentials: 'same-origin'};
    if (force) {
      options.method = 'POST';
      options.headers = {'Content-Type': 'application/x-www-form-urlencoded'};
      options.body = 'csrf=' + encodeURIComponent(CSRF);
    }
    fetch('api_stats.php', options)
      .then(function (res) {
        if (res.status === 401) { location.href = 'login.php'; return null; }   // session ended
        if (!res.ok) throw new Error('bad response');
        return res.json();
      })
      .then(function (d) { if (d) render(d); })
      .catch(function () {
        setText('syncinfo', 'Connection problem. Trying again soon...');
        document.getElementById('dot').className = 'dot off';
      });
  }

  refresh(false);                                   // right away (this also auto-adds new earthquakes)
  setInterval(function () { refresh(false); }, 30000);   // then every 30 seconds
  document.getElementById('syncnow').onclick = function () { refresh(true); };
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
