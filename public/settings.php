<?php
// Settings page: change your password, and create additional admin accounts.
require __DIR__ . '/../app/config.php';
require_login();

// Messages are kept separate so each card only shows its own result.
$pw_message = '';
$pw_type = 'success';

$admin_message = '';
$admin_type = 'error';
$admin_open = false;        // re-open the modal when a create attempt failed

// The signed-in admin (used to check their current password).
$stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
$stmt->execute([$_SESSION['username']]);
$current = $stmt->fetch();

$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    check_csrf();

    // -------------------- CHANGE MY PASSWORD --------------------
    if ($action === 'change_password') {
        $old = (string)($_POST['old_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');

        if (!$current || !password_verify($old, $current['password'])) {
            $pw_message = 'Current password is incorrect.';
            $pw_type = 'error';

        } elseif (strlen($new) < 10) {
            $pw_message = 'New password must be at least 10 characters.';
            $pw_type = 'error';

        } else {
            $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
            $stmt->execute([
                password_hash($new, PASSWORD_DEFAULT),
                $current['id']
            ]);

            $_SESSION['default_pw'] = false;
            $pw_message = 'Password updated.';
        }

    // -------------------- CREATE A NEW ADMIN --------------------
    } elseif ($action === 'create_admin') {
        $admin_open = true;   // keep the modal open to show any error below

        $full_name = trim((string)($_POST['full_name'] ?? ''));
        $username  = trim((string)($_POST['username'] ?? ''));
        $password  = (string)($_POST['password'] ?? '');
        $confirm   = (string)($_POST['confirm_password'] ?? '');
        $my_pass   = (string)($_POST['admin_password'] ?? '');

        if (!$current || !password_verify($my_pass, $current['password'])) {
            $admin_message = 'Your current password is incorrect.';

        } elseif (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
            $admin_message = 'Username must be 3-30 characters (letters, numbers or underscore only).';

        } elseif (strlen($password) < 10) {
            $admin_message = 'Password must be at least 10 characters.';

        } elseif ($password !== $confirm) {
            $admin_message = 'The two passwords do not match.';

        } elseif (mb_strlen($full_name) > 80) {
            $admin_message = 'Full name is too long (maximum 80 characters).';

        } else {
            try {
                $exists = $pdo->prepare('SELECT 1 FROM users WHERE username = ?');
                $exists->execute([$username]);

                if ($exists->fetchColumn()) {
                    $admin_message = 'That username is already taken.';
                } else {
                    $stmt = $pdo->prepare('INSERT INTO users (username, name, password) VALUES (?, ?, ?)');
                    $stmt->execute([
                        $username,
                        $full_name === '' ? null : $full_name,
                        password_hash($password, PASSWORD_DEFAULT),
                    ]);

                    // Success: redirect so a page refresh cannot create a duplicate.
                    header('Location: settings.php?created=' . urlencode($username));
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Create admin failed: ' . $e->getMessage());
                $admin_message = 'Could not create the admin. The username may already be taken.';
            }
        }
    }
}

// Success message shown after the create-admin redirect.
if (isset($_GET['created']) && $_GET['created'] !== '') {
    $admin_message = 'Admin "' . $_GET['created'] . '" created successfully.';
    $admin_type = 'success';
}

// Name to show in Account Information (falls back to the username).
$display_name = ($current && !empty($current['name'])) ? $current['name'] : $_SESSION['username'];

$title = 'Settings';
$page = 'settings';
$head_extra = <<<'CSS'
<style>
/* Create Admin modal (kept inline so a cached stylesheet cannot break it). */
.modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(18, 32, 58, 0.55);
    z-index: 1000;
    padding: 20px;
    overflow-y: auto;
}
.modal-backdrop.open {
    display: flex;
    align-items: flex-start;
    justify-content: center;
}
.modal-box {
    background: #fff;
    border-radius: 12px;
    width: 100%;
    max-width: 440px;
    margin: 40px auto;
    padding: 22px 24px;
    box-shadow: 0 18px 50px rgba(0, 0, 0, 0.3);
}
.modal-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.modal-head h3 { margin: 0; }
.modal-close {
    background: transparent;
    color: #667;
    border: 0;
    font-size: 24px;
    line-height: 1;
    padding: 0 4px;
    margin: 0;
    cursor: pointer;
}
.modal-close:hover { color: #222; }
.modal-actions { display: flex; align-items: center; gap: 10px; }
.modal-actions .btn,
.modal-actions button { margin-top: 14px; }
</style>
CSS;
require __DIR__ . '/includes/header.php';
?>

<div class="settings-layout">

    <!-- CHANGE PASSWORD -->
    <div class="box settings-card">
        <h3>Change Password</h3>

        <?php if ($pw_message): ?>
            <div class="alert <?= e($pw_type) ?>">
                <?= e($pw_message) ?>
            </div>
        <?php endif; ?>

        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">

            <label>Current Password</label>
            <input type="password" name="old_password" required>

            <label>New Password (at least 10 characters)</label>
            <input type="password" name="new_password"
                   minlength="10" required>

            <button type="submit">Update Password</button>
        </form>
    </div>

    <!-- ACCOUNT INFORMATION -->
    <div class="box settings-card">
        <h3>Account Information</h3>

        <div class="account-info">
            <span>Name</span>
            <strong><?= e($display_name) ?></strong>
        </div>

        <div class="account-info">
            <span>Username</span>
            <strong><?= e($_SESSION['username']) ?></strong>
        </div>

        <div class="account-info">
            <span>Role</span>
            <strong>Administrator</strong>
        </div>

        <div class="account-info">
            <span>Status</span>
            <strong class="active-status">● Active</strong>
        </div>
    </div>

    <!-- ADMIN ACCOUNTS -->
    <div class="box settings-card">
        <h3>Admin Accounts</h3>
        <p class="small">Create an additional administrator login for the system.</p>

        <?php if ($admin_message && !$admin_open): ?>
            <div class="alert <?= e($admin_type) ?>">
                <?= e($admin_message) ?>
            </div>
        <?php endif; ?>

        <button type="button" class="btn" onclick="openAdminModal()">+ Create Admin</button>
    </div>

    <!-- SYSTEM PREFERENCES -->
    <div class="box settings-card system-preferences">
        <h3>System Preferences</h3>

        <div class="preference-item">
            <div>
                <strong>System Name</strong>
                <p>QuakeTrack Vibration Monitor</p>
            </div>
            <span>🌐</span>
        </div>

        <div class="preference-item">
            <div>
                <strong>System Version</strong>
                <p>Version 1.0</p>
            </div>
            <span>ℹ️</span>
        </div>

        <div class="preference-item">
            <div>
                <strong>Data Source</strong>
                <p>Vibration Sensor (ESP32)</p>
            </div>
            <span>📊</span>
        </div>
    </div>

</div>

<!-- CREATE ADMIN MODAL -->
<div class="modal-backdrop <?= $admin_open ? 'open' : '' ?>" id="createAdminModal">
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="createAdminTitle">
        <div class="modal-head">
            <h3 id="createAdminTitle">Create Admin</h3>
            <button type="button" class="modal-close" onclick="closeAdminModal()" aria-label="Close">&times;</button>
        </div>

        <?php if ($admin_message): ?>
            <div class="alert <?= e($admin_type) ?>">
                <?= e($admin_message) ?>
            </div>
        <?php endif; ?>

        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_admin">

            <label>Full Name (optional)</label>
            <input type="text" name="full_name" maxlength="80"
                   placeholder="e.g. Juan Dela Cruz">

            <label>Username</label>
            <input type="text" name="username" maxlength="30"
                   pattern="[A-Za-z0-9_]{3,30}"
                   title="3-30 characters: letters, numbers or underscore" required>

            <label>Password (at least 10 characters)</label>
            <input type="password" name="password" minlength="10" required>

            <label>Confirm Password</label>
            <input type="password" name="confirm_password" minlength="10" required>

            <label>Your Current Password</label>
            <input type="password" name="admin_password" required>

            <div class="modal-actions">
                <button type="submit">Create Admin</button>
                <button type="button" class="btn gray" onclick="closeAdminModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAdminModal() {
    document.getElementById('createAdminModal').classList.add('open');
}
function closeAdminModal() {
    document.getElementById('createAdminModal').classList.remove('open');
}
// Click the dark background or press Escape to close.
document.getElementById('createAdminModal').addEventListener('click', function (ev) {
    if (ev.target === this) closeAdminModal();
});
document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') closeAdminModal();
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
