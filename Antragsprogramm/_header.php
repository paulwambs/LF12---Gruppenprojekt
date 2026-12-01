<?php
// Erwartet: $u = current_user() (kann null sein), $active = aktiver Navi-Key
$u = $u ?? current_user();
$active = $active ?? '';
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Unterrichtsorganisation – Antragssystem</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="topbar">
  <h1>Unterrichtsorganisation – Antragssystem</h1>
  <div class="userbox">
    <?php if ($u): ?>
      <span><?= h($u['display_name']) ?> — <?= h(ROLE_LABELS[$u['role']] ?? $u['role']) ?><?= !empty($u['ist_root']) ? ' (Root)' : '' ?></span>
      <a href="passwort.php">Passwort ändern</a>
      <a href="logout.php">Abmelden</a>
    <?php else: ?>
      <span>Nicht angemeldet</span>
    <?php endif; ?>
  </div>
</div>
<?php if ($u): ?>
<div class="nav">
  <?php if ($u['role'] === 'Admin'): ?>
    <a href="admin.php" class="<?= $active==='admin'?'active':'' ?>">Nutzerverwaltung</a>
    <a href="admin_benutzer.php" class="<?= $active==='admin_neu'?'active':'' ?>">Neues Konto</a>
    <?php if (!empty($u['ist_root'])): ?>
      <a href="admin_abteilungen.php" class="<?= $active==='abteilungen'?'active':'' ?>">Abteilungen</a>
    <?php endif; ?>
  <?php else: ?>
    <a href="index.php" class="<?= $active==='dashboard'?'active':'' ?>">Übersicht</a>
    <a href="neuer_antrag.php" class="<?= $active==='neu'?'active':'' ?>">Neuer Antrag</a>
    <a href="meine_antraege.php" class="<?= $active==='meine'?'active':'' ?>">Meine Anträge</a>
    <?php if (in_array($u['role'], ['AL','StSL','SL'], true)): ?>
      <a href="bearbeitung.php" class="<?= $active==='bearbeitung'?'active':'' ?>">Zu bearbeiten</a>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php endif; ?>
<div class="wrap <?= h($wrapClass ?? '') ?>">
<?php
// Flash-Meldung anzeigen (einmalig)
if (!empty($_SESSION['flash'])) {
    foreach ($_SESSION['flash'] as $f) {
        echo '<div class="msg ' . h($f['type']) . '">' . h($f['text']) . '</div>';
    }
    unset($_SESSION['flash']);
}
