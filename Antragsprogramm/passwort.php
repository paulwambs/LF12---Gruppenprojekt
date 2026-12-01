<?php
/** Eigenes Passwort ändern (alle Rollen; das aktuelle Passwort muss bestätigt werden). */
require_once __DIR__ . '/admin_funktionen.php';
$u = require_login();
$active = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $s = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $s->execute([$u['id']]);
    if (!password_verify((string)($_POST['aktuell'] ?? ''), (string)$s->fetchColumn())) {
        $errors[] = 'Das aktuelle Passwort ist falsch.';
    } elseif ($f = pruefe_passwort((string)($_POST['passwort'] ?? ''), (string)($_POST['passwort2'] ?? ''))) {
        $errors[] = $f;
    } else {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($_POST['passwort'], PASSWORD_DEFAULT), $u['id']]);
        admin_log($u, 'eigenes_passwort', $u);
        session_regenerate_id(true);
        flash('ok', 'Dein Passwort wurde geändert.');
        redirect($u['role'] === 'Admin' ? 'admin.php' : 'index.php');
    }
}

require __DIR__ . '/_header.php';
?>
<div class="card" style="max-width:420px;margin:30px auto;">
  <h2>Passwort ändern</h2>
  <?php foreach ($errors as $e): ?><div class="msg err"><?= h($e) ?></div><?php endforeach; ?>
  <form method="post" action="passwort.php" autocomplete="off">
    <?= csrf_field() ?>
    <label>Aktuelles Passwort</label><input type="password" name="aktuell" required autocomplete="current-password">
    <label>Neues Passwort (mind. 8 Zeichen)</label><input type="password" name="passwort" minlength="8" required autocomplete="new-password">
    <label>Neues Passwort wiederholen</label><input type="password" name="passwort2" minlength="8" required autocomplete="new-password">
    <button class="btn" type="submit">Passwort ändern</button>
    <a class="btn secondary" href="<?= $u['role'] === 'Admin' ? 'admin.php' : 'index.php' ?>">Abbrechen</a>
  </form>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
