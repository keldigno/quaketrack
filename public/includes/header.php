<?php /* header.php - top part of every admin page. Each page sets $title and $page first. */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> | QuakeTrack</title>
  <link rel="stylesheet" href="assets/style.css?v=<?= @filemtime(__DIR__ . '/../assets/style.css') ?: 1 ?>">
  <?= $head_extra ?? '' ?>
</head>
<body>
<div class="layout">
  <div class="sidebar">
    <div class="brand">Quake<span>Track</span></div>
    <a href="dashboard.php"   class="<?= $page == 'dashboard' ? 'active' : '' ?>">Dashboard</a>
    <a href="records.php"     class="<?= $page == 'records'   ? 'active' : '' ?>">Earthquake Records</a>
    <a href="record_form.php" class="<?= $page == 'add'       ? 'active' : '' ?>">Add Earthquake</a>
    <a href="history.php"     class="<?= $page == 'history'   ? 'active' : '' ?>">History</a>
    <a href="index.php">Live Map (public)</a>
    <a href="settings.php"    class="<?= $page == 'settings'  ? 'active' : '' ?>">Settings</a>
    <a href="logout.php">Log Out</a>
  </div>
  <div class="main">
    <h1><?= e($title) ?></h1>
    <?php if (!empty($_SESSION['default_pw'])): ?>
      <div class="alert error">You are still using the default password. <a href="settings.php">Change it now</a>.</div>
    <?php endif; ?>
