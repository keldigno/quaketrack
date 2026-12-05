<?php
// History page: earthquakes as a timeline, optionally for one year.
require __DIR__ . '/../app/config.php';
require_login();

$year = $_GET['year'] ?? '';

// Years that have records (for the dropdown).
$years = $pdo->query('SELECT DISTINCT YEAR(occurred_at) AS y FROM earthquakes ORDER BY y DESC')->fetchAll();

if ($year != '') {
    $stmt = $pdo->prepare('SELECT * FROM earthquakes WHERE YEAR(occurred_at) = ? ORDER BY occurred_at DESC');
    $stmt->execute([$year]);
} else {
    $stmt = $pdo->query('SELECT * FROM earthquakes ORDER BY occurred_at DESC');
}
$rows = $stmt->fetchAll();

$title = 'Earthquake History';
$page = 'history';
require __DIR__ . '/includes/header.php';
?>
<div class="box">
  <form method="get" class="filters">
    <select name="year" onchange="this.form.submit()">
      <option value="">All years</option>
      <?php foreach ($years as $y): ?>
        <option value="<?= (int)$y['y'] ?>" <?= $year == $y['y'] ? 'selected' : '' ?>><?= (int)$y['y'] ?></option>
      <?php endforeach; ?>
    </select>
  </form>

  <?php foreach ($rows as $r): ?>
    <div class="timeline-item">
      <b><?= date('M d, Y h:i A', strtotime($r['occurred_at'])) ?> - <?= e($r['location']) ?></b>
      <div class="small">Magnitude <?= number_format($r['magnitude'], 1) ?> | Depth <?= number_format($r['depth_km'], 1) ?> km</div>
      <div><?= e($r['description']) ?></div>
    </div>
  <?php endforeach; ?>
  <?php if (!$rows): ?><p>No earthquake history found.</p><?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
