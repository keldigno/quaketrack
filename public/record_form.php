<?php
require __DIR__ . '/../app/config.php';
require_login();

$id = $_GET['id'] ?? null;
$errors = [];

$row = [
    'location' => '',
    'occurred_at' => date('Y-m-d H:i:s'),
    'magnitude' => '',
    'depth_km' => '',
    'description' => '',
    'latitude' => '',
    'longitude' => ''
];

// Handle Delete action from Recent Earthquakes card
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_id'])) {
    check_csrf();
    $deleteId = (int)$_POST['delete_id'];

    $stmt = $pdo->prepare('DELETE FROM earthquakes WHERE id = ?');
    $stmt->execute([$deleteId]);

    header('Location: record_form.php');
    exit;
}

// Load existing record when editing
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM earthquakes WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) {
        header('Location: records.php');
        exit;
    }
}

// Fetch all recent earthquakes for the right-side card
$recentStmt = $pdo->query('SELECT * FROM earthquakes ORDER BY occurred_at DESC, id DESC LIMIT 10');
$recentQuakes = $recentStmt->fetchAll();

// Save form (Add or Update)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['delete_id'])) {
    check_csrf();

    $row['location'] = trim($_POST['location']);
    $row['occurred_at'] = $_POST['occurred_at'];
    $row['magnitude'] = $_POST['magnitude'];
    $row['depth_km'] = $_POST['depth_km'];
    $row['description'] = trim($_POST['description']);
    $row['latitude'] = trim($_POST['latitude']);
    $row['longitude'] = trim($_POST['longitude']);

    if ($row['location'] == '') $errors[] = 'Location is required.';
    if (!strtotime($row['occurred_at'])) $errors[] = 'Invalid date and time.';
    if (!is_numeric($row['magnitude']) || $row['magnitude'] < 0 || $row['magnitude'] > 10) $errors[] = 'Magnitude must be 0 to 10.';
    if (!is_numeric($row['depth_km']) || $row['depth_km'] < 0 || $row['depth_km'] > 700) $errors[] = 'Depth must be 0 to 700 km.';

    if ($row['latitude'] !== '' && (!is_numeric($row['latitude']) || $row['latitude'] < -90 || $row['latitude'] > 90)) $errors[] = 'Invalid latitude.';
    if ($row['longitude'] !== '' && (!is_numeric($row['longitude']) || $row['longitude'] < -180 || $row['longitude'] > 180)) $errors[] = 'Invalid longitude.';

    if (!$errors) {
        $lat = $row['latitude'] === '' ? null : $row['latitude'];
        $lng = $row['longitude'] === '' ? null : $row['longitude'];
        $when = date('Y-m-d H:i:s', strtotime($row['occurred_at']));

        if ($id) {
            $stmt = $pdo->prepare('UPDATE earthquakes SET location=?, occurred_at=?, magnitude=?, depth_km=?, description=?, latitude=?, longitude=? WHERE id=?');
            $stmt->execute([$row['location'], $when, $row['magnitude'], $row['depth_km'], $row['description'], $lat, $lng, $id]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO earthquakes (location, occurred_at, magnitude, depth_km, description, latitude, longitude) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$row['location'], $when, $row['magnitude'], $row['depth_km'], $row['description'], $lat, $lng]);
        }

        header('Location: record_form.php');
        exit;
    }
}

// Helper for Recent Earthquake badge styling
function getMagBadge($mag) {
    if ($mag < 2) return ['Micro', '#e2e8f0', '#475569'];
    if ($mag < 4) return ['Minor', '#dcfce7', '#166534'];
    if ($mag < 5) return ['Light', '#fef9c3', '#854d0e'];
    if ($mag < 6) return ['Moderate', '#fecaca', '#991b1b'];
    if ($mag < 7) return ['Strong', '#fed7aa', '#9a3412'];
    if ($mag < 8) return ['Major', '#f5d0fe', '#86198f'];
    return ['Great', '#e9d5ff', '#6b21a8'];
}

$title = $id ? 'Edit Earthquake' : 'Add Earthquake';
$page = $id ? 'records' : 'add';
$head_extra = '
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
';

require __DIR__ . '/includes/header.php';
?>

<style>
.qt-wrapper {
    max-width: 1400px;
    margin: 0 auto;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    color: #0f172a;
}

/* Page Header */
.qt-page-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
}

.qt-header-icon {
    width: 30px;
    height: 30px;
    background: #1d63ed;
    color: #fff;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
}

.qt-page-header h2 {
    margin: 0;
    font-size: 23px;
    font-weight: 700;
    color: #0f172a;
}

/* Top Info Banner */
.qt-info-banner {
    background: #eff6ff;
    border: 1px solid #dbeafe;
    color: #1e3a8a;
    padding: 12px 16px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 13.5px;
    margin-bottom: 18px;
}

.qt-info-banner i {
    color: #1d63ed;
    font-size: 16px;
}

/* Main 2-Column Layout */
.add-layout {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    align-items: stretch;
}

.add-card {
    background: #ffffff;
    padding: 22px 24px;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
}

/* Form Elements */
.qt-field-group {
    margin-bottom: 14px;
}

.qt-label {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    font-weight: 600;
    color: #1e293b;
    margin-bottom: 6px;
}

.qt-label i {
    color: #334155;
    width: 14px;
    text-align: center;
    font-size: 12.5px;
}

.qt-input-group {
    display: flex;
    align-items: stretch;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    overflow: hidden;
    background: #ffffff;
    transition: border-color 0.15s, box-shadow 0.15s;
}

.qt-input-group:focus-within {
    border-color: #1d63ed;
    box-shadow: 0 0 0 3px rgba(29, 99, 237, 0.12);
}

.qt-input-prefix {
    background: #f8fafc;
    border-right: 1px solid #cbd5e1;
    color: #64748b;
    width: 38px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    flex-shrink: 0;
}

.qt-input-group input {
    border: none !important;
    outline: none !important;
    box-shadow: none !important;
    padding: 8.5px 12px;
    font-size: 13.5px;
    width: 100%;
    color: #0f172a;
    background: transparent;
    margin: 0 !important;
}

.qt-input-group input::placeholder {
    color: #94a3b8;
}

/* Disabled / Auto-computed Category Boxes */
.qt-input-group.readonly {
    background: #e2e8f0;
    border-color: #cbd5e1;
}

.qt-input-group.readonly .qt-input-prefix {
    background: #cbd5e1;
    color: #64748b;
}

.qt-input-group.readonly input {
    color: #64748b;
    font-weight: 500;
    cursor: default;
}

/* Map Picker */
#picker {
    height: 170px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    margin-bottom: 14px;
    z-index: 1;
}

.two-col {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}

/* Form Action Buttons */
.form-buttons {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 16px;
}

.btn-qt-primary {
    background: #1d63ed;
    color: #ffffff;
    border: none;
    padding: 9px 16px;
    border-radius: 6px;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    transition: background 0.15s;
}

.btn-qt-primary:hover {
    background: #1e40af;
}

.btn-qt-secondary {
    background: #64748b;
    color: #ffffff;
    border: none;
    padding: 9px 16px;
    border-radius: 6px;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    text-decoration: none;
    transition: background 0.15s;
}

.btn-qt-secondary:hover {
    background: #475569;
}

/* Right Side: Recent Earthquakes List */
.recent-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 16px;
}

.recent-header i {
    color: #0f172a;
    font-size: 17px;
}

.recent-header h3 {
    margin: 0;
    font-size: 17px;
    font-weight: 700;
    color: #0f172a;
}

.recent-quake-list {
    display: flex;
    flex-direction: column;
    gap: 14px;
    max-height: 680px;
    overflow-y: auto;
    padding-right: 4px;
}

.recent-quake-box {
    background: linear-gradient(135deg, #f5f3ff 0%, #eff6ff 100%);
    border: 1px solid #e0e7ff;
    border-radius: 12px;
    padding: 18px 20px;
    display: flex;
    align-items: center;
    gap: 18px;
    position: relative;
}

.recent-quake-box.active-edit {
    border: 2px solid #1d63ed;
    background: #eff6ff;
}

.waveform-box {
    width: 82px;
    height: 76px;
    background: #f8fafc;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}

.recent-details {
    flex: 1;
    min-width: 0;
}

.recent-top-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 8px;
}

.recent-mag-row {
    display: flex;
    align-items: center;
    gap: 10px;
}

.recent-mag-val {
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1;
}

.recent-badge {
    padding: 4px 11px;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 600;
}

/* Edit & Delete Icon/Text Buttons */
.recent-card-actions {
    display: flex;
    align-items: center;
    gap: 6px;
}

.btn-card-edit {
    background: #ffffff;
    color: #1d63ed;
    border: 1px solid #bfdbfe;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: all 0.15s;
}

.btn-card-edit:hover {
    background: #1d63ed;
    color: #ffffff;
    border-color: #1d63ed;
}

.btn-card-delete {
    background: #ffffff;
    color: #dc2626;
    border: 1px solid #fecaca;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: all 0.15s;
}

.btn-card-delete:hover {
    background: #dc2626;
    color: #ffffff;
    border-color: #dc2626;
}

.recent-meta-line {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13.5px;
    color: #1e293b;
    font-weight: 500;
    margin-bottom: 5px;
}

.recent-meta-line i {
    color: #0f172a;
    width: 14px;
    text-align: center;
}

.recent-bottom-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
}

.view-details-link {
    color: #1d63ed;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.view-details-link:hover {
    text-decoration: underline;
}

.alert.error {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #b91c1c;
    padding: 10px 14px;
    border-radius: 6px;
    font-size: 13.5px;
    margin-bottom: 14px;
}

@media (max-width: 900px) {
    .add-layout {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="qt-wrapper">

    <!-- Page Title Header -->
    <div class="qt-page-header">
        <div class="qt-header-icon">
            <i class="fa-solid <?= $id ? 'fa-pen' : 'fa-plus' ?>"></i>
        </div>
        <h2><?= $id ? 'Edit Earthquake' : 'Add Earthquake' ?></h2>
    </div>

    <!-- Info Banner -->
    <div class="qt-info-banner">
        <i class="fa-solid fa-circle-info"></i>
        <span><?= $id ? 'Update the details below to modify this earthquake record.' : 'Fill in the details below to add a new earthquake record.' ?></span>
    </div>

    <div class="add-layout">

        <!-- Left Card: Form -->
        <div class="add-card">
            <?php foreach ($errors as $err): ?>
                <div class="alert error"><?= e($err) ?></div>
            <?php endforeach; ?>

            <form method="post" id="earthquakeForm">
                <?= csrf_field() ?>

                <div class="qt-field-group">
                    <label class="qt-label">
                        <i class="fa-regular fa-calendar"></i> Date and time
                    </label>
                    <div class="qt-input-group">
                        <span class="qt-input-prefix"><i class="fa-regular fa-calendar"></i></span>
                        <input type="datetime-local" name="occurred_at"
                            value="<?= date('Y-m-d\TH:i', strtotime($row['occurred_at'])) ?>" required>
                    </div>
                </div>

                <div class="qt-field-group">
                    <label class="qt-label">
                        Location
                    </label>
                    <div class="qt-input-group">
                        <span class="qt-input-prefix"><i class="fa-solid fa-location-dot"></i></span>
                        <input type="text" name="location" maxlength="150"
                            value="<?= e($row['location']) ?>"
                            placeholder="e.g. Batangas, Philippines" required>
                    </div>
                </div>

                <div class="qt-field-group">
                    <label class="qt-label">
                        <i class="fa-solid fa-wave-square"></i> Magnitude (0 - 10)
                    </label>
                    <div class="qt-input-group">
                        <span class="qt-input-prefix"><i class="fa-solid fa-wave-square"></i></span>
                        <input type="number" name="magnitude" id="magnitude"
                            min="0" max="10" step="0.1"
                            value="<?= e($row['magnitude']) ?>"
                            placeholder="e.g. 5.2" required>
                    </div>
                </div>

                <div class="qt-field-group">
                    <label class="qt-label">
                        <i class="fa-solid fa-tag"></i> Magnitude Category
                    </label>
                    <div class="qt-input-group readonly">
                        <span class="qt-input-prefix"><i class="fa-solid fa-tag"></i></span>
                        <input type="text" id="magnitudeCategory" value="Not set" readonly tabindex="-1">
                    </div>
                </div>

                <div class="qt-field-group">
                    <label class="qt-label">
                        <i class="fa-solid fa-arrow-down-short-wide"></i> Depth (km)
                    </label>
                    <div class="qt-input-group">
                        <span class="qt-input-prefix"><i class="fa-solid fa-arrow-down"></i></span>
                        <input type="number" name="depth_km" id="depth"
                            min="0" max="700" step="0.1"
                            value="<?= e($row['depth_km']) ?>"
                            placeholder="e.g. 10" required>
                    </div>
                </div>

                <div class="qt-field-group">
                    <label class="qt-label">
                        <i class="fa-solid fa-layer-group"></i> Depth Category
                    </label>
                    <div class="qt-input-group readonly">
                        <span class="qt-input-prefix"><i class="fa-solid fa-layer-group"></i></span>
                        <input type="text" id="depthCategory" value="Not set" readonly tabindex="-1">
                    </div>
                </div>

                <div class="qt-field-group">
                    <label class="qt-label">
                        <i class="fa-regular fa-file-lines"></i> Notes (optional)
                    </label>
                    <div class="qt-input-group">
                        <span class="qt-input-prefix"><i class="fa-regular fa-file-lines"></i></span>
                        <input type="text" name="description" maxlength="300"
                            value="<?= e($row['description']) ?>"
                            placeholder="Additional notes...">
                    </div>
                </div>

                <div class="qt-field-group">
                    <label class="qt-label">
                        Map location (optional) - click the map to fill latitude and longitude
                    </label>
                    <div id="picker"></div>
                </div>

                <div class="two-col">
                    <div class="qt-field-group">
                        <label class="qt-label">Latitude</label>
                        <div class="qt-input-group">
                            <span class="qt-input-prefix"><i class="fa-solid fa-location-dot"></i></span>
                            <input type="text" name="latitude" id="lat"
                                value="<?= e($row['latitude']) ?>"
                                placeholder="e.g. 13.7563">
                        </div>
                    </div>

                    <div class="qt-field-group">
                        <label class="qt-label">Longitude</label>
                        <div class="qt-input-group">
                            <span class="qt-input-prefix"><i class="fa-solid fa-location-dot"></i></span>
                            <input type="text" name="longitude" id="lng"
                                value="<?= e($row['longitude']) ?>"
                                placeholder="e.g. 121.0583">
                        </div>
                    </div>
                </div>

                <div class="form-buttons">
                    <button type="submit" class="btn-qt-primary">
                        <i class="fa-regular fa-floppy-disk"></i> <?= $id ? 'Update Record' : 'Save Record' ?>
                    </button>
                    <button type="button" class="btn-qt-secondary" onclick="clearForm()">
                        <i class="fa-solid fa-rotate"></i> Clear Form
                    </button>
                    <?php if ($id): ?>
                        <a href="record_form.php" class="btn-qt-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Right Card: Recent Earthquakes -->
        <div class="add-card">
            <div class="recent-header">
                <i class="fa-solid fa-chart-simple"></i>
                <h3>Recent Earthquakes</h3>
            </div>

            <?php if (!empty($recentQuakes)): ?>
                <div class="recent-quake-list">
                    <?php foreach ($recentQuakes as $q): ?>
                        <?php [$badgeLabel, $badgeBg, $badgeColor] = getMagBadge((float)$q['magnitude']); ?>
                        <div class="recent-quake-box <?= ($id && (int)$id === (int)$q['id']) ? 'active-edit' : '' ?>">
                            <div class="waveform-box">
                                <!-- Red Seismic Waveform SVG -->
                                <svg width="64" height="44" viewBox="0 0 64 44" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M2 22H12L15 16L18 28L22 10L26 35L30 4L34 40L38 12L42 32L45 17L48 25L51 20L53 22H62"
                                          stroke="#ef4444" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </div>

                            <div class="recent-details">
                                <div class="recent-top-row">
                                    <div class="recent-mag-row">
                                        <span class="recent-mag-val">M <?= number_format((float)$q['magnitude'], 1) ?></span>
                                        <span class="recent-badge" style="background: <?= $badgeBg ?>; color: <?= $badgeColor ?>;">
                                            <?= e($badgeLabel) ?>
                                        </span>
                                    </div>

                                    <!-- Edit & Delete Buttons -->
                                    <div class="recent-card-actions">
                                        <a href="record_form.php?id=<?= (int)$q['id'] ?>" class="btn-card-edit" title="Edit record">
                                            <i class="fa-solid fa-pen-to-square"></i> Edit
                                        </a>
                                        <form method="post" style="margin: 0;" onsubmit="return confirm('Delete this earthquake record (M <?= number_format((float)$q['magnitude'], 1) ?> - <?= e(addslashes($q['location'])) ?>)?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="delete_id" value="<?= (int)$q['id'] ?>">
                                            <button type="submit" class="btn-card-delete" title="Delete record">
                                                <i class="fa-solid fa-trash-can"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                <div class="recent-meta-line">
                                    <i class="fa-solid fa-location-dot"></i>
                                    <span><?= e($q['location']) ?></span>
                                </div>

                                <div class="recent-bottom-row">
                                    <div class="recent-meta-line" style="margin-bottom: 0;">
                                        <i class="fa-regular fa-clock"></i>
                                        <span><?= date('M j, Y • g:i A', strtotime($q['occurred_at'])) ?></span>
                                    </div>

                                    <a href="records.php?search=<?= urlencode($q['location']) ?>" class="view-details-link">
                                        View Details <i class="fa-solid fa-arrow-right"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="recent-quake-box" style="justify-content: center; color: #64748b; font-size: 14px;">
                    No earthquake records found yet.
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>

<script>
var magnitude = document.getElementById('magnitude');
var depth = document.getElementById('depth');

function updateCategories() {
    var mag = parseFloat(magnitude.value);
    var dep = parseFloat(depth.value);

    var magText = 'Not set';
    var depText = 'Not set';

    if (!isNaN(mag)) {
        if (mag < 2) magText = 'Micro';
        else if (mag < 4) magText = 'Minor';
        else if (mag < 5) magText = 'Light';
        else if (mag < 6) magText = 'Moderate';
        else if (mag < 7) magText = 'Strong';
        else if (mag < 8) magText = 'Major';
        else magText = 'Great';
    }

    if (!isNaN(dep)) {
        if (dep <= 70) depText = 'Shallow';
        else if (dep <= 300) depText = 'Intermediate';
        else depText = 'Deep';
    }

    document.getElementById('magnitudeCategory').value = magText;
    document.getElementById('depthCategory').value = depText;
}

magnitude.addEventListener('input', updateCategories);
depth.addEventListener('input', updateCategories);

updateCategories();

// Map
var latInput = document.getElementById('lat');
var lngInput = document.getElementById('lng');

var picker = L.map('picker').setView([12.8, 122], 5);

L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 18,
    attribution: '&copy; OpenStreetMap contributors'
}).addTo(picker);

var pin = null;

function placePin(lat, lng) {
    if (pin) {
        pin.setLatLng([lat, lng]);
    } else {
        pin = L.marker([lat, lng]).addTo(picker);
    }
}

if (latInput.value !== '' && lngInput.value !== '') {
    placePin(Number(latInput.value), Number(lngInput.value));
    picker.setView([Number(latInput.value), Number(lngInput.value)], 8);
}

picker.on('click', function(ev) {
    latInput.value = ev.latlng.lat.toFixed(6);
    lngInput.value = ev.latlng.lng.toFixed(6);
    placePin(ev.latlng.lat, ev.latlng.lng);
});

// Clear form
function clearForm() {
    document.getElementById('earthquakeForm').reset();

    if (pin) {
        picker.removeLayer(pin);
        pin = null;
    }

    updateCategories();
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>