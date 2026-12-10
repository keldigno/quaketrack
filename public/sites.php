<?php
// Sensor Sites page (admin): manage site names for vibration sensors.
// Each site has its own device token; the ESP32 sends it with every reading.
require __DIR__ . '/../app/config.php';
require_login();

$errors = [];
$edit = null;

// The plaintext token is shown once after a create/regenerate, then forgotten.
$tokenFlash = $_SESSION['token_flash'] ?? null;
unset($_SESSION['token_flash']);

// Human-friendly label for the "last seen" column.
function last_seen_label($value) {
    if (empty($value)) return 'Never';
    $ts = strtotime($value);
    if ($ts === false) return 'Never';
    $diff = time() - $ts;
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' h ago';
    if ($diff < 7 * 86400) return floor($diff / 86400) . ' d ago';
    return date('M d, Y h:i A', $ts);
}

// Make a usable device key when the admin leaves it empty.
function auto_device_key($name) {
    $slug = strtolower((string)preg_replace('/[^A-Za-z0-9]+/', '-', $name));
    $slug = trim(substr($slug, 0, 40), '-');
    if ($slug === '') $slug = 'sensor';
    return $slug . '-' . bin2hex(random_bytes(2));
}

// -------------------- CREATE / UPDATE / DELETE --------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM sites WHERE id = ?');
        $stmt->execute([(int)($_POST['id'] ?? 0)]);
        header('Location: sites.php');
        exit;

    } elseif ($action === 'regenerate_token' || $action === 'revoke_token' || $action === 'toggle_active') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM sites WHERE id = ?');
        $stmt->execute([$id]);
        $site = $stmt->fetch();

        if (!$site) {
            header('Location: sites.php');
            exit;
        }

        if ($action === 'regenerate_token') {
            if (empty($site['device_key'])) {
                $errors[] = 'Set a device key for "' . $site['name'] . '" before generating a token.';
            } else {
                $token = new_device_token();
                $pdo->prepare('UPDATE sites SET device_token_hash = ?, device_token_hint = ?, device_token_created_at = NOW() WHERE id = ?')
                    ->execute([password_hash($token, PASSWORD_BCRYPT), device_token_hint($token), $id]);
                $_SESSION['token_flash'] = [
                    'site'       => $site['name'],
                    'device_key' => $site['device_key'],
                    'token'      => $token,
                ];
                header('Location: sites.php');
                exit;
            }
        } elseif ($action === 'revoke_token') {
            $pdo->prepare('UPDATE sites SET device_token_hash = NULL, device_token_hint = NULL, device_token_created_at = NULL WHERE id = ?')
                ->execute([$id]);
            header('Location: sites.php');
            exit;
        } else {   // toggle_active
            $pdo->prepare('UPDATE sites SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
            header('Location: sites.php');
            exit;
        }

    } elseif ($action === 'add' || $action === 'edit') {
        $id     = (int)($_POST['id'] ?? 0);
        $name   = trim((string)($_POST['name'] ?? ''));
        $key    = trim((string)($_POST['device_key'] ?? ''));
        $note   = trim((string)($_POST['notes'] ?? ''));
        $active = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '')                    $errors[] = 'Site name is required.';
        if (mb_strlen($name) > 100)          $errors[] = 'Site name is too long (maximum 100 characters).';
        if (mb_strlen($key) > 60)            $errors[] = 'Device key is too long (maximum 60 characters).';
        if (mb_strlen($note) > 300)          $errors[] = 'Notes are too long (maximum 300 characters).';

        if (!$errors) {
            try {
                if ($action === 'edit') {
                    $stmt = $pdo->prepare('UPDATE sites SET name = ?, device_key = ?, notes = ?, is_active = ? WHERE id = ?');
                    $stmt->execute([$name, $key === '' ? null : $key, $note === '' ? null : $note, $active, $id]);
                    header('Location: sites.php');
                    exit;
                }

                // New sites always get a device key and a token, so the ESP32 is ready to go.
                if ($key === '') $key = auto_device_key($name);
                $token = new_device_token();
                $stmt = $pdo->prepare('INSERT INTO sites
                    (name, device_key, notes, is_active, device_token_hash, device_token_hint, device_token_created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())');
                $stmt->execute([
                    $name,
                    $key,
                    $note === '' ? null : $note,
                    $active,
                    password_hash($token, PASSWORD_BCRYPT),
                    device_token_hint($token),
                ]);

                // Show the token once on the next page load.
                $_SESSION['token_flash'] = [
                    'site'       => $name,
                    'device_key' => $key,
                    'token'      => $token,
                ];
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
            'is_active'  => $active,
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
$head_extra = <<<'CSS'
<style>
.token-code { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 10px 0; }
.token-code code { flex: 1 1 320px; word-break: break-all; background: #f4f1ec; border: 1px dashed #b9a79a; border-radius: 6px; padding: 12px; font-size: 15px; }
.token-code .btn { margin-top: 0; white-space: nowrap; }
.status-on  { color: #17663a; font-weight: 600; }
.status-off { color: #9b1c1c; font-weight: 600; }
</style>
CSS;
require __DIR__ . '/includes/header.php';
?>

<?php if ($tokenFlash): ?>
<div class="box">
  <h3>Device token for <?= e($tokenFlash['site']) ?></h3>
  <p class="small">
    Copy this token now — it is shown only once and cannot be recovered.
  </p>
  <div class="token-code">
    <code id="newDeviceToken"><?= e($tokenFlash['token']) ?></code>
    <button type="button" class="btn green" onclick="copyDeviceToken()">Copy token</button>
  </div>
  <p class="small">
    Paste it into the ESP32 sketch as <code>API_TOKEN</code>, and set
    <code>DEVICE_KEY</code> to <code><?= e($tokenFlash['device_key']) ?></code>.
  </p>
</div>
<script>
function copyDeviceToken() {
  var text = document.getElementById('newDeviceToken').textContent;
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(text).then(function () { alert('Token copied.'); });
  } else {
    var range = document.createRange();
    range.selectNodeContents(document.getElementById('newDeviceToken'));
    var sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
    try { document.execCommand('copy'); alert('Token copied.'); } catch (e) {}
  }
}
</script>
<?php endif; ?>

<?php if ($errors): ?>
  <div class="alert error"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="box">
  <h3>Add a site</h3>
  <p class="small">
    One vibration sensor per site. <b>Site name</b> is shown in records.
    <b>Device key</b> must match the <code>DEVICE_KEY</code> in your ESP32 sketch
    (e.g. <code>sensor-a-01</code>); leave it empty and one will be generated.
    A device token is created automatically and shown once after saving.
  </p>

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

    <label style="display:flex; align-items:center; gap:8px;">
      <input type="checkbox" name="is_active" value="1" style="width:auto; margin:0;"
             <?= (!$isEdit || (int)($edit['is_active'] ?? 1)) ? 'checked' : '' ?>>
      Active (accept readings from this device)
    </label>

    <div class="form-buttons">
      <button type="submit"><?= $isEdit ? 'Update Site' : 'Add Site' ?></button>
      <?php if ($isEdit): ?><a href="sites.php" class="btn gray">Cancel</a><?php endif; ?>
    </div>
    <?php if ($isEdit && !empty($edit['device_token_hint'])): ?>
      <p class="small">This site's current token hint is <code><?= e($edit['device_token_hint']) ?></code>.
         Use <b>Regenerate</b> below to replace it.</p>
    <?php endif; ?>
  </form>
</div>

<div class="box">
  <h3>Sensor Sites</h3>
  <table>
    <tr>
      <th>Site name</th><th>Device key</th><th>Token</th>
      <th>Status</th><th>Last seen</th><th>Notes</th><th>Actions</th>
    </tr>
    <?php foreach ($sites as $s): ?>
    <tr>
      <td><?= e($s['name']) ?></td>
      <td><?= e($s['device_key']) ?></td>
      <td><?= $s['device_token_hint'] ? '<code>' . e($s['device_token_hint']) . '</code>' : 'None' ?></td>
      <td>
        <span class="<?= (int)$s['is_active'] ? 'status-on' : 'status-off' ?>">
          <?= (int)$s['is_active'] ? 'Active' : 'Disabled' ?>
        </span>
      </td>
      <td><?= e(last_seen_label($s['last_seen_at'] ?? null)) ?></td>
      <td><?= e($s['notes']) ?></td>
      <td class="actions">
        <a href="sites.php?edit=<?= (int)$s['id'] ?>" class="btn">Edit</a>

        <?php if (!empty($s['device_key'])): ?>
        <form method="post" onsubmit="return confirm(<?= $s['device_token_hash'] ? "'Replace this token? The old one will stop working immediately.'" : "'Generate a device token for this site?'" ?>);">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="regenerate_token">
          <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <button type="submit" class="btn green"><?= $s['device_token_hash'] ? 'Regenerate' : 'Generate token' ?></button>
        </form>
        <?php endif; ?>

        <?php if ($s['device_token_hash']): ?>
        <form method="post" onsubmit="return confirm('Revoke this token? The device will stop sending readings until a new token is generated.');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="revoke_token">
          <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <button type="submit" class="btn gray">Revoke</button>
        </form>
        <?php endif; ?>

        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="toggle_active">
          <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <button type="submit" class="btn gray"><?= (int)$s['is_active'] ? 'Disable' : 'Enable' ?></button>
        </form>

        <form method="post" onsubmit="return confirm('Delete this site? Its token will also be removed.');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <button type="submit" class="red">Delete</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$sites): ?><tr><td colspan="7">No sites yet. Add your first sensor site above.</td></tr><?php endif; ?>
  </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
