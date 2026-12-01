<?php
/**
 * Konto anlegen / bearbeiten / Passwort setzen / sperren / löschen (nur Admins).
 * Alle Schutzregeln werden auf dem SERVER geprüft – ausgeblendete Knöpfe allein reichen nicht.
 */
require_once __DIR__ . '/admin_funktionen.php';
$u = require_role('Admin');
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$ziel = $id ? lade_konto($id) : null;
if ($id && !$ziel) {
    flash('err', 'Konto nicht gefunden.');
    redirect('admin.php');
}
$active = $ziel ? 'admin' : 'admin_neu';
$selbst = $ziel && (int)$ziel['id'] === $u['id'];
$errors = [];

/* ------------------------------------------------------------------ */
/*  Aktionen                                                           */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // Root-Schutz zuerst – blockiert, protokolliert und warnt sofort
    if ($ziel) {
        $neu = $action === 'speichern' ? ['role' => $_POST['role'] ?? ($ziel['ist_root'] ? 'Admin' : '')] : [];
        if ($fehler = root_schutz($u, $ziel, $action, $neu)) {
            flash('err', $fehler);
            redirect('admin.php');
        }
    }

    switch ($action) {
        case 'speichern':
            $post = $_POST;
            if ($ziel && $ziel['ist_root']) {
                $post['role'] = 'Admin'; // Root ist immer Admin
            }
            [$d, $errors] = pruefe_konto($post, $ziel['id'] ?? null);
            if ($selbst && $d['role'] !== $ziel['role']) {
                $errors[] = 'Deine eigene Rolle kannst du nicht ändern (sonst sperrst du dich aus der Nutzerverwaltung aus).';
            }
            if (!$ziel) {
                if ($f = pruefe_passwort((string)($_POST['passwort'] ?? ''), (string)($_POST['passwort2'] ?? ''))) {
                    $errors[] = $f;
                }
            }
            if ($errors) {
                break; // Formular mit Fehlern erneut anzeigen
            }
            if ($ziel) {
                $aenderungen = [];
                foreach ($d as $k => $v) {
                    if ((string)($ziel[$k] ?? '') !== (string)($v ?? '')) {
                        $aenderungen[] = $k;
                    }
                }
                $pdo->prepare(
                    'UPDATE users SET username=?, nachname=?, vorname=?, amtsbezeichnung=?, role=?, abteilung_id=?, email=?, untis_user_id=?
                     WHERE id = ?'
                )->execute([$d['username'], $d['nachname'], $d['vorname'], $d['amtsbezeichnung'], $d['role'],
                            $d['abteilung_id'], $d['email'], $d['untis_user_id'], $ziel['id']]);
                $ziel = lade_konto($ziel['id']);
                admin_log($u, 'geaendert', $ziel, $aenderungen ? 'Geändert: ' . implode(', ', $aenderungen) : 'keine Änderung');
                flash('ok', 'Konto ' . $ziel['display_name'] . ' gespeichert.');
            } else {
                $pdo->prepare(
                    'INSERT INTO users (username, password_hash, nachname, vorname, amtsbezeichnung, role, abteilung_id, email, untis_user_id)
                     VALUES (?,?,?,?,?,?,?,?,?)'
                )->execute([$d['username'], password_hash($_POST['passwort'], PASSWORD_DEFAULT), $d['nachname'], $d['vorname'],
                            $d['amtsbezeichnung'], $d['role'], $d['abteilung_id'], $d['email'], $d['untis_user_id']]);
                $neuesKonto = lade_konto((int)$pdo->lastInsertId());
                admin_log($u, 'angelegt', $neuesKonto, 'Rolle: ' . ROLE_LABELS[$d['role']]);
                flash('ok', 'Konto ' . $neuesKonto['display_name'] . ' angelegt.');
            }
            redirect('admin.php');

        case 'passwort':
            if (!$ziel) {
                redirect('admin.php');
            }
            if ($f = pruefe_passwort((string)($_POST['passwort'] ?? ''), (string)($_POST['passwort2'] ?? ''))) {
                $errors[] = $f;
                break;
            }
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($_POST['passwort'], PASSWORD_DEFAULT), $ziel['id']]);
            admin_log($u, 'passwort', $ziel, 'Neues Passwort gesetzt');
            flash('ok', 'Neues Passwort für ' . $ziel['display_name'] . ' gesetzt.');
            redirect('admin_benutzer.php?id=' . $ziel['id']);

        case 'sperren':
        case 'entsperren':
            if (!$ziel) {
                redirect('admin.php');
            }
            if ($selbst) {
                flash('err', 'Du kannst dein eigenes Konto nicht sperren.');
                redirect('admin_benutzer.php?id=' . $ziel['id']);
            }
            $pdo->prepare('UPDATE users SET aktiv = ? WHERE id = ?')->execute([$action === 'sperren' ? 0 : 1, $ziel['id']]);
            admin_log($u, $action === 'sperren' ? 'gesperrt' : 'entsperrt', $ziel);
            flash('ok', 'Konto ' . $ziel['display_name'] . ($action === 'sperren' ? ' gesperrt.' : ' entsperrt.'));
            redirect('admin_benutzer.php?id=' . $ziel['id']);

        case 'loeschen':
            if (!$ziel) {
                redirect('admin.php');
            }
            $s = $pdo->prepare('SELECT COUNT(*) FROM antraege WHERE antragsteller_id = ?');
            $s->execute([$ziel['id']]);
            if ($selbst) {
                flash('err', 'Du kannst dein eigenes Konto nicht löschen.');
            } elseif ($s->fetchColumn() > 0) {
                flash('err', 'Konto hat Anträge und kann nicht gelöscht werden (die Anträge würden mitgelöscht). Bitte stattdessen sperren.');
            } else {
                admin_log($u, 'geloescht', $ziel, 'Benutzername: ' . $ziel['username']);
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$ziel['id']]);
                flash('ok', 'Konto ' . $ziel['display_name'] . ' gelöscht.');
                redirect('admin.php');
            }
            redirect('admin_benutzer.php?id=' . $ziel['id']);

        default:
            redirect('admin.php');
    }
}

/* ------------------------------------------------------------------ */
/*  Anzeige                                                            */
/* ------------------------------------------------------------------ */
$abteilungen = $pdo->query('SELECT id, name FROM abteilung ORDER BY name')->fetchAll();
$wert = fn(string $k) => $_SERVER['REQUEST_METHOD'] === 'POST' ? (string)($_POST[$k] ?? '') : (string)($ziel[$k] ?? '');
$nurAnsicht = $ziel && $ziel['ist_root'] && !$selbst; // Root nur durch sich selbst änderbar
$antraege = 0;
if ($ziel) {
    $s = $pdo->prepare('SELECT COUNT(*) FROM antraege WHERE antragsteller_id = ?');
    $s->execute([$ziel['id']]);
    $antraege = (int)$s->fetchColumn();
}

require __DIR__ . '/_header.php';
?>
<div class="card">
  <h2><?= $ziel ? 'Konto bearbeiten: ' . h($ziel['display_name']) : 'Neues Konto anlegen' ?>
    <?php if ($ziel && $ziel['ist_root']): ?><span class="badge root">Root-Admin</span><?php endif; ?></h2>
  <?php foreach ($errors as $e): ?><div class="msg err"><?= h($e) ?></div><?php endforeach; ?>

  <?php if ($nurAnsicht): ?>
    <div class="msg info">Der Root-Admin kann nur von sich selbst bearbeitet werden. Versuche, ihn zu ändern,
      zu sperren oder zu löschen, werden blockiert und sofort gemeldet.</div>
    <a class="btn secondary" href="admin.php">Zurück</a>
  <?php else: ?>
  <form method="post" action="admin_benutzer.php<?= $ziel ? '?id=' . (int)$ziel['id'] : '' ?>" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="speichern">
    <div class="felder">
      <div class="feld halb"><label>Nachname <span class="pflicht">*</span></label>
        <input type="text" name="nachname" maxlength="60" required value="<?= h($wert('nachname')) ?>"></div>
      <div class="feld halb"><label>Vorname <span class="pflicht">*</span></label>
        <input type="text" name="vorname" maxlength="60" required value="<?= h($wert('vorname')) ?>"></div>
      <div class="feld halb"><label>Benutzername <span class="pflicht">*</span></label>
        <input type="text" name="username" maxlength="60" required pattern="[a-z0-9._\-]{3,60}" value="<?= h($wert('username')) ?>"></div>
      <div class="feld halb"><label>Amtsbezeichnung</label>
        <input type="text" name="amtsbezeichnung" maxlength="60" placeholder="z. B. StR, OStR" value="<?= h($wert('amtsbezeichnung')) ?>"></div>
      <div class="feld halb"><label>Rolle <span class="pflicht">*</span></label>
        <?php if ($ziel && $ziel['ist_root']): ?>
          <input type="text" value="Administrator (Root – nicht änderbar)" disabled>
        <?php else: ?>
          <select name="role" required <?= $selbst ? 'disabled' : '' ?>>
            <option value="">– bitte wählen –</option>
            <?php foreach (ROLE_LABELS as $r => $label): ?>
              <option value="<?= h($r) ?>" <?= $wert('role') === $r ? 'selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($selbst): ?><input type="hidden" name="role" value="<?= h($ziel['role']) ?>">
            <p class="hint">Deine eigene Rolle kannst du nicht ändern.</p><?php endif; ?>
        <?php endif; ?></div>
      <div class="feld halb"><label>Abteilung (Pflicht für Lehrkraft/AL)</label>
        <select name="abteilung_id">
          <option value="">– keine –</option>
          <?php foreach ($abteilungen as $ab): ?>
            <option value="<?= (int)$ab['id'] ?>" <?= $wert('abteilung_id') === (string)$ab['id'] ? 'selected' : '' ?>><?= h($ab['name']) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="feld halb"><label>E-Mail</label>
        <input type="email" name="email" maxlength="255" value="<?= h($wert('email')) ?>"></div>
      <div class="feld halb"><label>WebUntis-User-ID (für Benachrichtigungen)</label>
        <input type="text" name="untis_user_id" inputmode="numeric" pattern="[0-9]*" value="<?= h($wert('untis_user_id')) ?>"></div>
      <?php if (!$ziel): ?>
        <div class="feld halb"><label>Passwort <span class="pflicht">*</span></label>
          <input type="password" name="passwort" minlength="8" required autocomplete="new-password"></div>
        <div class="feld halb"><label>Passwort wiederholen <span class="pflicht">*</span></label>
          <input type="password" name="passwort2" minlength="8" required autocomplete="new-password"></div>
      <?php endif; ?>
    </div>
    <button class="btn" type="submit"><?= $ziel ? 'Speichern' : 'Konto anlegen' ?></button>
    <a class="btn secondary" href="admin.php">Abbrechen</a>
  </form>
  <?php endif; ?>
</div>

<?php if ($ziel && !$nurAnsicht): ?>
<div class="card">
  <h2>Neues Passwort setzen</h2>
  <form method="post" action="admin_benutzer.php?id=<?= (int)$ziel['id'] ?>" class="inline-form" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="action" value="passwort">
    <div><label>Neues Passwort</label><input type="password" name="passwort" minlength="8" required autocomplete="new-password"></div>
    <div><label>Wiederholen</label><input type="password" name="passwort2" minlength="8" required autocomplete="new-password"></div>
    <button class="btn" type="submit">Passwort setzen</button>
  </form>
</div>

<div class="card gefahr">
  <h2>Sperren / Löschen</h2>
  <?php if ($ziel['ist_root']): ?>
    <p class="hint">Der Root-Admin kann weder gesperrt noch gelöscht werden.</p>
  <?php elseif ($selbst): ?>
    <p class="hint">Dein eigenes Konto kannst du nicht sperren oder löschen.</p>
  <?php else: ?>
    <p class="hint">Gesperrte Konten können sich nicht mehr anmelden; ihre Anträge bleiben erhalten.
      Löschen ist nur bei Konten ohne Anträge möglich (dieses Konto hat <?= $antraege ?>).</p>
    <form method="post" action="admin_benutzer.php?id=<?= (int)$ziel['id'] ?>" class="inline">
      <?= csrf_field() ?>
      <?php if ($ziel['aktiv']): ?>
        <input type="hidden" name="action" value="sperren">
        <button class="btn secondary" type="submit" onclick="return confirm('Konto wirklich sperren?')">Konto sperren</button>
      <?php else: ?>
        <input type="hidden" name="action" value="entsperren">
        <button class="btn green" type="submit">Konto entsperren</button>
      <?php endif; ?>
    </form>
    <form method="post" action="admin_benutzer.php?id=<?= (int)$ziel['id'] ?>" class="inline">
      <?= csrf_field() ?><input type="hidden" name="action" value="loeschen">
      <button class="btn red" type="submit" <?= $antraege ? 'disabled title="Konto hat Anträge – bitte sperren"' : '' ?>
              onclick="return confirm('Konto endgültig löschen? Das kann nicht rückgängig gemacht werden.')">Konto löschen</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
