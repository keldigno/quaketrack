<?php
// Records page: list, search, filter by magnitude, delete.
require __DIR__ . '/../app/config.php';
require_login();

// DELETE: runs when the Delete button (a small form) is submitted.
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    check_csrf();
    $stmt = $pdo->prepare('DELETE FROM earthquakes WHERE id = ?');
    $stmt->execute([$_POST['id']]);
    header('Location: records.php');
    exit;
}

// SEARCH + FILTER: values come from the form in the URL (?q=...&mag=...)
$q = trim($_GET['q'] ?? '');
$mag = $_GET['mag'] ?? '';

$sql = 'SELECT * FROM earthquakes WHERE (location LIKE ? OR description LIKE ?)';
$params = ['%' . $q . '%', '%' . $q . '%'];
if ($mag == 'low')       $sql .= ' AND magnitude < 3';
elseif ($mag == 'mid')   $sql .= ' AND magnitude >= 3 AND magnitude < 5';
elseif ($mag == 'high')  $sql .= ' AND magnitude >= 5';
$sql .= ' ORDER BY occurred_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$title = 'Earthquake Records';
$page = 'records';
require __DIR__ . '/includes/header.php';
?>
<div class="box">
  <form method="get" class="filters">
    <input type="text" name="q" placeholder="Search location or notes..." value="<?= e($q) ?>">
    <select name="mag">
      <option value="">All magnitudes</option>
      <option value="low"  <?= $mag == 'low'  ? 'selected' : '' ?>>Below 3.0</option>
      <option value="mid"  <?= $mag == 'mid'  ? 'selected' : '' ?>>3.0 - 4.9</option>
      <option value="high" <?= $mag == 'high' ? 'selected' : '' ?>>5.0 and above</option>
    </select>
    <button type="submit">Search</button>
  </form>

  <table>
    <tr><th>Date / Time</th><th>Location</th><th>Magnitude</th><th>Depth (km)</th><th>Notes</th><th>Actions</th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= date('M d, Y h:i A', strtotime($r['occurred_at'])) ?></td>
      <td><?= e($r['location']) ?></td>
      <td><?= number_format($r['magnitude'], 1) ?></td>
      <td><?= number_format($r['depth_km'], 1) ?></td>
      <td><?= e($r['description']) ?></td>
      <td class="actions">
        <a href="record_form.php?id=<?= (int)$r['id'] ?>" class="btn">Edit</a>
        <form method="post" onsubmit="return confirm('Delete this record?');">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <button type="submit" class="red">Delete</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6">No matching records.</td></tr><?php endif; ?>
  </table>
  <p class="small">Showing <?= count($rows) ?> record(s).</p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
