<?php
/** Nutzerverwaltung: Übersicht aller Konten + Sicherheitsprotokoll (nur Admins). */
require_once __DIR__ . '/admin_funktionen.php';
$u = require_role('Admin');
$active = 'admin';
$pdo = db();

$q = trim($_GET['q'] ?? '');
$sql = 'SELECT u.*, ab.name AS abteilung,
               (SELECT COUNT(*) FROM antraege a WHERE a.antragsteller_id = u.id) AS antraege
        FROM users u LEFT JOIN abteilung ab ON ab.id = u.abteilung_id';
$params = [];
if ($q !== '') {
    $sql .= ' WHERE u.nachname LIKE ? OR u.vorname LIKE ? OR u.username LIKE ? OR u.email LIKE ?';
    $params = array_fill(0, 4, '%' . $q . '%');
}
$sql .= ' ORDER BY u.ist_root DESC, u.aktiv DESC, u.nachname, u.vorname';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$konten = $stmt->fetchAll();

$log = $pdo->query(
    'SELECT l.*, a.display_name AS admin_name FROM admin_log l LEFT JOIN users a ON a.id = l.admin_id
     ORDER BY l.id DESC LIMIT 30'
)->fetchAll();
$versuche = (int)$pdo->query('SELECT COUNT(*) FROM admin_log WHERE blockiert = 1')->fetchColumn();

const ADMIN_AKTIONEN = [
    'angelegt' => 'Konto angelegt', 'geaendert' => 'Konto geändert', 'passwort' => 'Passwort gesetzt',
    'gesperrt' => 'Konto gesperrt', 'entsperrt' => 'Konto entsperrt', 'geloescht' => 'Konto gelöscht',
    'root_versuch' => 'Versuch am Root-Admin', 'eigenes_passwort' => 'Eigenes Passwort geändert',
    'abteilung_angelegt' => 'Abteilung angelegt', 'abteilung_umbenannt' => 'Abteilung umbenannt',
    'abteilung_geloescht' => 'Abteilung gelöscht',
];

$wrapClass = 'wide';
require __DIR__ . '/_header.php';
?>
<div class="card">
  <h2>Nutzerverwaltung</h2>
  <form method="get" action="admin.php" class="inline-form">
    <div><label>Suche (Name, Benutzername, E-Mail)</label><input type="text" name="q" value="<?= h($q) ?>"></div>
    <button class="btn secondary" type="submit">Suchen</button>
    <a class="btn accent" href="admin_benutzer.php">+ Neues Konto</a>
  </form>

  <div class="table-scroll">
  <table>
    <tr><th>Name</th><th>Benutzername</th><th>Amtsbez.</th><th>Rolle</th><th>Abteilung</th>
        <th>E-Mail</th><th>Untis-ID</th><th>Anträge</th><th>Status</th><th></th></tr>
    <?php foreach ($konten as $k):
        $geschuetzt = $k['ist_root'] && !$u['ist_root']; ?>
      <tr<?= !$k['aktiv'] ? ' class="zeile-gesperrt"' : '' ?>>
        <td><strong><?= h($k['display_name']) ?></strong></td>
        <td class="nowrap"><?= h($k['username']) ?></td>
        <td><?= h($k['amtsbezeichnung'] ?? '') ?></td>
        <td class="nowrap"><?= h(ROLE_LABELS[$k['role']] ?? $k['role']) ?>
          <?php if ($k['ist_root']): ?><br><span class="badge root">Root-Admin</span><?php endif; ?></td>
        <td><?= h($k['abteilung'] ?? '–') ?></td>
        <td><?= h($k['email'] ?? '') ?></td>
        <td><?= $k['untis_user_id'] !== null ? (int)$k['untis_user_id'] : '' ?></td>
        <td><?= (int)$k['antraege'] ?></td>
        <td><?= $k['aktiv'] ? '<span class="badge genehmigt">aktiv</span>' : '<span class="badge vorbei">gesperrt</span>' ?></td>
        <td class="nowrap">
          <?php if ($geschuetzt): ?>
            <span class="hint" title="Den Root-Admin kann nur er selbst bearbeiten">geschützt</span>
          <?php else: ?>
            <a class="btn secondary small" href="admin_benutzer.php?id=<?= (int)$k['id'] ?>">Bearbeiten</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$konten): ?><tr><td colspan="10">Keine Konten gefunden.</td></tr><?php endif; ?>
  </table>
  </div>
</div>

<div class="card">
  <h2>Sicherheitsprotokoll</h2>
  <?php if ($versuche): ?>
    <div class="msg err">Es wurden bisher <strong><?= $versuche ?></strong> Versuche am Root-Admin abgewehrt (rot markiert).</div>
  <?php endif; ?>
  <?php if (!$log): ?>
    <p class="hint">Noch keine Einträge.</p>
  <?php else: ?>
    <div class="table-scroll"><table class="logtable">
      <tr><th>Zeitpunkt</th><th>Durch</th><th>Aktion</th><th>Konto</th><th>Details</th><th>IP</th></tr>
      <?php foreach ($log as $l): ?>
        <tr<?= $l['blockiert'] ? ' class="zeile-dringend"' : '' ?>>
          <td class="nowrap"><?= h(date('d.m.Y H:i', strtotime($l['created_at']))) ?></td>
          <td><?= h($l['admin_name'] ?? '–') ?></td>
          <td><?= h(ADMIN_AKTIONEN[$l['aktion']] ?? $l['aktion']) ?></td>
          <td><?= h($l['ziel_name'] ?? '–') ?></td>
          <td><?= h($l['details'] ?? '') ?></td>
          <td class="nowrap"><?= h($l['ip'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
    </table></div>
    <p class="hint">Die letzten 30 Einträge.</p>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
