<?php
/**
 * Abteilungen verwalten – NUR der Root-Admin.
 * Anlegen, umbenennen, löschen (nur wenn von keinem Konto und keinem Antrag genutzt).
 * Bestehende Anträge behalten ihren Abteilungsnamen (steht im Antrag unter daten.kopf).
 */
require_once __DIR__ . '/admin_funktionen.php';
$u = require_role('Admin');
if (!$u['ist_root']) {
    http_response_code(403);
    exit('Abteilungen kann nur der Root-Admin verwalten.');
}
$active = 'abteilungen';
$pdo = db();
$errors = [];

/** Name prüfen: 1–40 Zeichen, eindeutig (ohne Rücksicht auf Groß-/Kleinschreibung). */
function pruefe_abteilungsname(string $name, int $eigeneId = 0): ?string
{
    if ($name === '' || mb_strlen($name) > 40) {
        return 'Der Name muss 1–40 Zeichen lang sein.';
    }
    $s = db()->prepare('SELECT COUNT(*) FROM abteilung WHERE LOWER(name) = LOWER(?) AND id <> ?');
    $s->execute([$name, $eigeneId]);
    return $s->fetchColumn() ? "Eine Abteilung „{$name}“ gibt es bereits." : null;
}

function abteilung_laden(int $id): ?array
{
    $s = db()->prepare('SELECT * FROM abteilung WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $name = trim(preg_replace('/\s+/u', ' ', (string)($_POST['name'] ?? '')));
    $abt = isset($_POST['id']) ? abteilung_laden((int)$_POST['id']) : null;

    if ($action === 'anlegen') {
        if ($f = pruefe_abteilungsname($name)) {
            $errors[] = $f;
        } else {
            $pdo->prepare('INSERT INTO abteilung (name) VALUES (?)')->execute([$name]);
            admin_log($u, 'abteilung_angelegt', null, "Abteilung „{$name}“");
            flash('ok', "Abteilung „{$name}“ angelegt.");
            redirect('admin_abteilungen.php');
        }
    } elseif ($action === 'umbenennen' && $abt) {
        if ($f = pruefe_abteilungsname($name, (int)$abt['id'])) {
            $errors[] = $f;
        } else {
            $pdo->prepare('UPDATE abteilung SET name = ? WHERE id = ?')->execute([$name, $abt['id']]);
            admin_log($u, 'abteilung_umbenannt', null, "„{$abt['name']}“ → „{$name}“");
            flash('ok', "Abteilung „{$abt['name']}“ heißt jetzt „{$name}“.");
            redirect('admin_abteilungen.php');
        }
    } elseif ($action === 'loeschen' && $abt) {
        $s = $pdo->prepare('SELECT (SELECT COUNT(*) FROM users WHERE abteilung_id = ?) + (SELECT COUNT(*) FROM antraege WHERE abteilung_id = ?)');
        $s->execute([$abt['id'], $abt['id']]);
        if ($s->fetchColumn() > 0) {
            flash('err', "Abteilung „{$abt['name']}“ wird noch von Konten oder Anträgen genutzt und kann nicht gelöscht werden.");
        } else {
            $pdo->prepare('DELETE FROM abteilung WHERE id = ?')->execute([$abt['id']]);
            admin_log($u, 'abteilung_geloescht', null, "Abteilung „{$abt['name']}“");
            flash('ok', "Abteilung „{$abt['name']}“ gelöscht.");
        }
        redirect('admin_abteilungen.php');
    } else {
        redirect('admin_abteilungen.php');
    }
}

$abteilungen = $pdo->query(
    'SELECT ab.*,
            (SELECT COUNT(*) FROM users u WHERE u.abteilung_id = ab.id) AS konten,
            (SELECT COUNT(*) FROM antraege a WHERE a.abteilung_id = ab.id) AS antraege
     FROM abteilung ab ORDER BY ab.name'
)->fetchAll();

require __DIR__ . '/_header.php';
?>
<div class="card">
  <h2>Abteilungen</h2>
  <?php foreach ($errors as $e): ?><div class="msg err"><?= h($e) ?></div><?php endforeach; ?>
  <p class="hint">Nur der Root-Admin kann Abteilungen verwalten. Umbenennen ändert nicht den Namen in bereits
    gestellten Anträgen. Löschen ist nur möglich, wenn kein Konto und kein Antrag die Abteilung nutzt.</p>

  <form method="post" action="admin_abteilungen.php" class="inline-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="anlegen">
    <div><label>Neue Abteilung</label><input type="text" name="name" maxlength="40" required placeholder="z. B. BFS"
         value="<?= h(($_POST['action'] ?? '') === 'anlegen' ? (string)($_POST['name'] ?? '') : '') ?>"></div>
    <button class="btn accent" type="submit">+ Anlegen</button>
  </form>

  <table>
    <tr><th>Name</th><th>Konten</th><th>Anträge</th><th>Umbenennen</th><th></th></tr>
    <?php foreach ($abteilungen as $ab): $benutzt = $ab['konten'] + $ab['antraege'] > 0; ?>
      <tr>
        <td><strong><?= h($ab['name']) ?></strong></td>
        <td><?= (int)$ab['konten'] ?></td>
        <td><?= (int)$ab['antraege'] ?></td>
        <td>
          <form method="post" action="admin_abteilungen.php" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="umbenennen"><input type="hidden" name="id" value="<?= (int)$ab['id'] ?>">
            <input type="text" name="name" maxlength="40" required value="<?= h($ab['name']) ?>" style="max-width:180px">
            <button class="btn secondary small" type="submit">Speichern</button>
          </form>
        </td>
        <td>
          <form method="post" action="admin_abteilungen.php" class="inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?= (int)$ab['id'] ?>">
            <button class="btn red small" type="submit" <?= $benutzt ? 'disabled title="Wird noch genutzt"' : '' ?>
                    onclick="return confirm('Abteilung „<?= h($ab['name']) ?>“ löschen?')">Löschen</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
