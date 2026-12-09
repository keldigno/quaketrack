<?php
// Sensor Sites page (admin): manage site names for vibration sensors.
// A site's device_key must match the sensor_id the ESP32 sends.
require __DIR__ . '/../app/config.php';
require_login();

$errors = [];
$edit = null;

// -------------------- CREATE / UPDATE / DELETE --------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM sites WHERE id = ?');
        $stmt->execute([(int)($_POST['id'] ?? 0)]);
        header('Location: sites.php');
        exit;

    } elseif ($action === 'add' || $action === 'edit') {
        $id   = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $key  = trim((string)($_POST['device_key'] ?? ''));
        $note = trim((string)($_POST['notes'] ?? ''));

        if ($name === '')                    $errors[] = 'Site name is required.';
        if (mb_strlen($name) > 100)          $errors[] = 'Site name is too long (maximum 100 characters).';
        if (mb_strlen($key) > 60)            $errors[] = 'Device key is too long (maximum 60 characters).';
        if (mb_strlen($note) > 300)          $errors[] = 'Notes are too long (maximum 300 characters).';

        if (!$errors) {
            try {
                if ($action === 'edit') {
                    $stmt = $pdo->prepare('UPDATE sites SET name = ?, device_key = ?, notes = ? WHERE id = ?');
                    $stmt->execute([$name, $key === '' ? null : $key, $note === '' ? null : $note, $id]);
                } else {
                    $stmt = $pdo->prepare('INSERT INTO sites (name, device_key, notes) VALUES (?, ?, ?)');
                    $stmt->execute([$name, $key === '' ? null : $key, $note === '' ? null : $note]);
                }
                header('Location: sites.php');
                exit;
            } catch (PDOException $e) {
                error_log('Save site failed: ' . $e->getMessage());
                if ((string)$e->getCode() === '23000' || ($e->errorInfo[1] ?? null) == 1062) {
                    $errors[] = 'That site name or device key is already used by another site.';
                } else {
                    $errors[] = 'Could not save the site.';
                }
            }
        }

        // Re-show the form with what was entered.
        $edit = [
            'id'         => $id,
            'name'       => $name,
            'device_key' => $key,
            'notes'      => $note,
        ];
    }
}

// -------------------- LIST + EDIT FORM DATA --------------------
$sites = $pdo->query('SELECT * FROM sites ORDER BY name')->fetchAll();

if ($edit === null && isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM sites WHERE id = ?');
    $stmt->execute([(int)$_GET['edit']]);
    $found = $stmt->fetch();
    if ($found) $edit = $found;
}
$isEdit = $edit !== null && (int)($edit['id'] ?? 0) > 0;

$title = 'Sensor Sites';
$page = 'sites';
require __DIR__ . '/includes/header.php';
?>
<div class="box">
  <h3>Add a site</h3>
  <p class="small">
    One vibration sensor per site. <b>Site name</b> is shown in records.
    <b>Device key</b> must match the <code>SENSOR_ID</code> your ESP32 sends
    (e.g. <code>sensor-a-01</code>); leave it empty if you only want a label.
  </p>

  <?php if ($errors): ?>
    <div class="alert error"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $isEdit ? 'edit' : 'add' ?>">
    <input type="hidden" name="id" value="<?= $isEdit ? (int)$edit['id'] : 0 ?>">

    <label>Site name</label>
    <input type="text" name="name" maxlength="100" required
           value="<?= e($edit['name'] ?? '') ?>" placeholder="e.g. Sensor Site A">

    <label>Device key (sensor_id) - optional</label>
    <input type="text" name="device_key" maxlength="60"
           value="<?= e($edit['device_key'] ?? '') ?>" placeholder="e.g. sensor-a-01">

    <label>Notes - optional</label>
    <input type="text" name="notes" maxlength="300"
           value="<?= e($edit['notes'] ?? '') ?>" placeholder="e.g. Main vibration sensor">

    <div class="form-buttons">
      <button type="submit"><?= $isEdit ? 'Update Site' : 'Add Site' ?></button>
      <?php if ($isEdit): ?><a href="sites.php" class="btn gray">Cancel</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="box">
  <h3>Sensor Sites</h3>
  <table>
    <tr><th>Site name</th><th>Device key</th><th>Notes</th><th>Actions</th></tr>
    <?php foreach ($sites as $s): ?>
    <tr>
      <td><?= e($s['name']) ?></td>
      <td><?= e($s['device_key']) ?></td>
      <td><?= e($s['notes']) ?></td>
      <td class="actions">
        <a href="sites.php?edit=<?= (int)$s['id'] ?>" class="btn">Edit</a>
        <form method="post" onsubmit="return confirm('Delete this site?');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <button type="submit" class="red">Delete</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$sites): ?><tr><td colspan="4">No sites yet. Add your first sensor site above.</td></tr><?php endif; ?>
  </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
