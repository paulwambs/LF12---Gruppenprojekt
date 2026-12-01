<?php
require_once __DIR__ . '/db.php';
$u = require_login();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT a.*, ut.display_name AS antragsteller_name, ut.role AS antragsteller_rolle, ab.name AS abteilung_name
     FROM antraege a
     JOIN users ut ON ut.id = a.antragsteller_id
     LEFT JOIN abteilung ab ON ab.id = a.abteilung_id
     WHERE a.id = ?'
);
$stmt->execute([$id]);
$a = $stmt->fetch();

if (!$a) {
    http_response_code(404);
    $active = '';
    require __DIR__ . '/_header.php';
    echo '<div class="card"><h2>Nicht gefunden</h2><p>Dieser Antrag existiert nicht.</p></div>';
    require __DIR__ . '/_footer.php';
    exit;
}

// Zugriffsschutz: Lehrkräfte sehen nur eigene Anträge, Leitungen alle
$eigener = (int)$a['antragsteller_id'] === $u['id'];
if (!darf_antrag_sehen($u, $a)) {
    http_response_code(403);
    exit('Kein Zugriff auf diesen Antrag.');
}

// "In Untis eingetragen" nachträglich setzen (StSL/SL, z. B. wenn es beim Abzeichnen vergessen wurde)
$darfUntis = darf_untis_markieren($u, $a);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'untis') {
    csrf_check();
    if ($darfUntis && untis_markieren($id, $u['id'])) {
        flash('ok', 'Antrag ' . $a['antragsnummer'] . ' als „in Untis eingetragen“ markiert.');
    }
    redirect('antrag.php?id=' . $id);
}

// Hinweis, falls die zuständige Stufe gerade abwesend ist
$abwesenheitsHinweis = '';
if ($a['status'] === 'offen' && isset(VERTRETUNG[$a['stufe']]) && !rolle_anwesend($a['stufe'])) {
    $vertreterRolle = VERTRETUNG[$a['stufe']];
    $vertreterIstAntragsteller = $a['antragsteller_rolle'] === $vertreterRolle;
    $abwesenheitsHinweis = 'Die ' . STUFE_LABELS[$a['stufe']] . ' ist derzeit abwesend. '
        . (rolle_anwesend($vertreterRolle) && !$vertreterIstAntragsteller
            ? 'Der Antrag wird in Vertretung von der ' . STUFE_LABELS[$vertreterRolle] . ' bearbeitet.'
            : 'Der Antrag wartet auf ihre Rückkehr.');
}

$daten = json_decode($a['daten'], true) ?: [];
$kopf = $daten['kopf'] ?? [];

// Wer hat "in Untis eingetragen" gesetzt?
$untisVon = null;
if ($a['untis_eingetragen']) {
    $s = $pdo->prepare('SELECT display_name FROM users WHERE id = ?');
    $s->execute([$a['untis_eingetragen_von']]);
    $untisVon = $s->fetchColumn() ?: null;
}

// Log laden
$logStmt = $pdo->prepare(
    'SELECT l.*, us.display_name AS user_name
     FROM antrag_log l LEFT JOIN users us ON us.id = l.user_id
     WHERE l.antrag_id = ? ORDER BY l.created_at ASC, l.id ASC'
);
$logStmt->execute([$id]);
$logs = $logStmt->fetchAll();

// PDF-Anhänge
$anStmt = $pdo->prepare('SELECT * FROM antrag_anhang WHERE antrag_id = ? ORDER BY id');
$anStmt->execute([$id]);
$anhaenge = $anStmt->fetchAll();

// Untis-Benachrichtigungen zu diesem Antrag
$bStmt = $pdo->prepare('SELECT * FROM benachrichtigung WHERE antrag_id = ? ORDER BY id');
$bStmt->execute([$id]);
$benachrichtigungen = $bStmt->fetchAll();

$active = $eigener ? 'meine' : 'bearbeitung';
require __DIR__ . '/_header.php';
?>
<div class="card">
  <h2>Antrag <?= h($a['antragsnummer']) ?></h2>
  <div class="progress">
    <?php foreach (progress_steps($a) as $s): ?>
      <div class="step <?= h($s['cls']) ?>"><?= h($s['label']) ?></div>
    <?php endforeach; ?>
  </div>
  <p>Status: <span class="badge <?= h(status_class($a)) ?>"><?= h(status_text($a)) ?></span></p>
  <?php if ($abwesenheitsHinweis): ?><div class="msg info"><?= h($abwesenheitsHinweis) ?></div><?php endif; ?>

  <dl class="detail">
    <dt>Antragsteller</dt><dd><?= h($a['antragsteller_name']) ?>
      <?= !empty($kopf['amtsbezeichnung']) ? '(' . h($kopf['amtsbezeichnung']) . ')' : '' ?></dd>
    <dt>Abteilung</dt><dd><?= h($kopf['abteilung'] ?? $a['abteilung_name'] ?? '–') ?></dd>
    <dt>Eingereicht am</dt><dd><?= h(date('d.m.Y H:i', strtotime($a['created_at']))) ?></dd>
    <dt>1. Anlass</dt><dd><strong><?= h(ANLASS_LABELS[$a['anlass']] ?? $a['anlass']) ?></strong></dd>
    <dt>Untis</dt><dd>
      <?php if ($a['untis_eingetragen']): ?>
        <span class="badge genehmigt">in Untis eingetragen</span>
        <span class="hint"><?= h(date('d.m.Y H:i', strtotime($a['untis_eingetragen_am']))) ?><?= $untisVon ? ' · ' . h($untisVon) : '' ?></span>
      <?php else: ?>
        <span class="hint">noch nicht als eingetragen markiert</span>
        <?php if ($darfUntis): ?>
          <form method="post" action="antrag.php?id=<?= (int)$id ?>" class="inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="untis">
            <button class="btn secondary small" type="submit">Als in Untis eingetragen markieren</button>
          </form>
        <?php endif; ?>
      <?php endif; ?></dd>
  </dl>

  <?php foreach (ANLASS_ABSCHNITTE[$a['anlass']] ?? [] as $abs):
      $def = ABSCHNITTE[$abs];
      $werte = $daten[$abs] ?? []; ?>
    <h3 class="subhead"><?= h($def['nr'] . ' ' . $def['titel']) ?></h3>
    <?php if (empty($def['zeilen'])): ?>
      <dl class="detail">
        <?php foreach (abschnitt_liste($abs, $werte) as $label => $text): ?>
          <dt><?= h($label) ?></dt><dd><?= h($text) ?></dd>
        <?php endforeach; ?>
      </dl>
    <?php elseif (!$werte): ?>
      <p class="hint">Keine Angaben.</p>
    <?php elseif ($abs === 'tausch'): ?>
      <div class="table-scroll"><table class="logtable">
        <tr><th>Datum</th><th>Tag</th><th>U-Std</th><th>Raum</th><th>Bemerkung</th></tr>
        <?php foreach ($werte as $z): ?>
          <tr><td><?= h(datum_de($z['datum'] ?? null)) ?></td>
              <td><?= als_datum($z['datum'] ?? null) ? h(WOCHENTAGE[(int)date('w', strtotime($z['datum']))]) : '' ?></td>
              <td><?= h($z['ustd'] ?? '') ?></td><td><?= h($z['raum'] ?? '') ?></td>
              <td><?= h(tausch_bemerkung($z)) ?></td></tr>
        <?php endforeach; ?>
      </table></div>
    <?php else: ?>
      <div class="table-scroll"><table class="logtable">
        <tr><th>Datum</th><th>Tag</th><th>U-Std</th><th>Anderweitige dienstliche Tätigkeit</th></tr>
        <?php foreach ($werte as $z): ?>
          <tr><td><?= h(datum_de($z['datum'] ?? null)) ?></td>
              <td><?= als_datum($z['datum'] ?? null) ? h(WOCHENTAGE[(int)date('w', strtotime($z['datum']))]) : '' ?></td>
              <td><?= h($z['ustd'] ?? '') ?></td><td><?= h($z['taetigkeit'] ?? '') ?></td></tr>
        <?php endforeach; ?>
      </table></div>
    <?php endif; ?>
  <?php endforeach; ?>

  <h3 class="subhead">Anhang</h3>
  <?php if (!$anhaenge): ?>
    <p class="hint">Kein PDF angehängt.</p>
  <?php else: ?>
    <?php foreach ($anhaenge as $an): ?>
      <div class="anhang">
        <span class="badge pdf">PDF</span>
        <div class="anhang-info">
          <strong><?= h($an['dateiname']) ?></strong>
          <span class="hint"><?= h(format_bytes((int)$an['groesse'])) ?>
            <?= $an['originalname'] ? '· hochgeladen als „' . h($an['originalname']) . '“' : '' ?></span>
        </div>
        <a class="btn secondary small" href="anhang.php?id=<?= (int)$an['id'] ?>" target="_blank" rel="noopener">Ansehen</a>
        <a class="btn small" href="anhang.php?id=<?= (int)$an['id'] ?>&amp;download=1">Herunterladen</a>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Bearbeitungsprotokoll (Log)</h2>
  <table class="logtable">
    <tr><th>Zeitpunkt</th><th>Aktion</th><th>Durch</th><th>Kommentar</th></tr>
    <?php foreach ($logs as $l): ?>
      <tr>
        <td><?= h(date('d.m.Y H:i', strtotime($l['created_at']))) ?></td>
        <td><?= h(log_text($l['aktion'], $l['stufe'])) ?>
          <?= $l['stufe'] ? '(' . h(STUFE_LABELS[$l['stufe']]) . ')' : '' ?>
          <?php if ($l['in_vertretung']): ?><span class="badge vertretung">in Vertretung</span><?php endif; ?></td>
        <td><?= h($l['user_name'] ?? '–') ?></td>
        <td><?= h($l['kommentar'] ?? '') ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
  <a class="btn secondary" href="<?= $eigener ? 'meine_antraege.php' : 'bearbeitung.php' ?>">Zurück</a>
</div>
<?php if ($benachrichtigungen): ?>
<div class="card">
  <h2>Untis-Benachrichtigungen</h2>
  <table class="logtable">
    <tr><th>Zeitpunkt</th><th>Schritt</th><th>Empfänger</th><th>Status</th><th>Meldung</th></tr>
    <?php foreach ($benachrichtigungen as $b): ?>
      <tr>
        <td><?= h(date('d.m.Y H:i', strtotime($b['created_at']))) ?></td>
        <td><?= h(LOG_LABELS[$b['anlass']] ?? $b['anlass']) ?></td>
        <td><?= h($b['empfaenger']) ?><?= $b['testmodus'] ? ' <em>(Test: an ' . h($b['untis_ids']) . ')</em>' : '' ?></td>
        <td><span class="badge <?= $b['status']==='gesendet' ? 'genehmigt' : ($b['status']==='fehler' ? 'abgelehnt' : 'wartet-AL') ?>"><?= h($b['status']) ?></span></td>
        <td><?= h($b['meldung'] ?? '') ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
