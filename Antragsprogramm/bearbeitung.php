<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notify.php';
$u = require_role('AL', 'StSL', 'SL');
$active = 'bearbeitung';
$pdo = db();

/* -------------------- Aktion verarbeiten -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action    = $_POST['action'] ?? '';
    $antragId  = (int)($_POST['antrag_id'] ?? 0);
    $kommentar = trim($_POST['kommentar'] ?? '');

    // Antrag sperren und Berechtigung prüfen (verhindert doppelte/ungültige Übergänge)
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM antraege WHERE id = ? FOR UPDATE');
    $stmt->execute([$antragId]);
    $a = $stmt->fetch();
    $vertretung = $a ? darf_bearbeiten($u, $a) : null;

    if ($vertretung === null || !in_array($action, ['abzeichnen', 'ablehnen'], true)) {
        $pdo->rollBack();
        flash('err', 'Aktion nicht möglich – der Antrag wurde zwischenzeitlich bearbeitet oder liegt nicht bei dir.');
        redirect('bearbeitung.php');
    }

    $stufe = $a['stufe'];
    $vermerk = $vertretung ? ' in Vertretung für die ' . STUFE_LABELS[$stufe] : '';
    $naechste = naechste_stufe($a);
    $verb = stufen_aktion($stufe, $naechste === null); // AL zeichnet ab, StSL nimmt zur Kenntnis, letzte Stufe genehmigt

    if ($action === 'abzeichnen') {
        if ($naechste !== null) {
            $pdo->prepare('UPDATE antraege SET stufe = ? WHERE id = ?')->execute([$naechste, $antragId]);
            $aktion = 'abgezeichnet';
            $event  = 'weitergeleitet';
        } else {
            $pdo->prepare('UPDATE antraege SET status = "genehmigt", stufe = NULL WHERE id = ?')->execute([$antragId]);
            $aktion = 'genehmigt';
            $event  = 'genehmigt';
        }
    } else {
        // Stufe bleibt stehen, damit sichtbar ist, wo abgelehnt wurde
        $pdo->prepare('UPDATE antraege SET status = "abgelehnt" WHERE id = ?')->execute([$antragId]);
        $aktion = 'abgelehnt';
        $event  = 'abgelehnt';
    }
    $pdo->prepare(
        'INSERT INTO antrag_log (antrag_id, user_id, aktion, stufe, in_vertretung, kommentar) VALUES (?,?,?,?,?,?)'
    )->execute([$antragId, $u['id'], $aktion, $stufe, $vertretung ? 1 : 0, $kommentar ?: null]);
    // Kästchen "Untis" (nur StSL/SL, nur beim Abzeichnen/Genehmigen)
    $untisGesetzt = $action === 'abzeichnen' && !empty($_POST['untis'])
        && in_array($stufe, ['StSL', 'SL'], true) && untis_markieren($antragId, $u['id']);
    $pdo->commit();

    $erledigt = $action === 'abzeichnen' ? $verb['partizip'] : 'abgelehnt';
    flash('ok', "Antrag {$a['antragsnummer']} wurde $erledigt$vermerk. Log-Eintrag erstellt."
        . ($untisGesetzt ? ' Als „in Untis eingetragen“ markiert.' : ''));
    // nächste Stufe bzw. Antragsteller über Untis benachrichtigen (blockiert nie)
    if ($hinweis = notify_workflow($antragId, $event, $kommentar)) {
        flash('err', $hinweis);
    }
    redirect('bearbeitung.php');
}

/* -------------------- Liste laden -------------------- */
$stufen = bearbeitbare_stufen($u);
$where = [];
$params = [$u['id']];
foreach ($stufen as $stufe => $_) {
    if ($stufe === 'AL') {
        $where[] = '(a.stufe = "AL" AND a.abteilung_id = ?)';
        $params[] = $u['abteilung_id'];
    } else {
        $where[] = 'a.stufe = ?';
        $params[] = $stufe;
    }
}
$stmt = $pdo->prepare(
    'SELECT a.*, ut.display_name AS antragsteller_name,
            (SELECT COUNT(*) FROM antrag_anhang h WHERE h.antrag_id = a.id) AS anhaenge
     FROM antraege a JOIN users ut ON ut.id = a.antragsteller_id
     WHERE a.status = "offen" AND a.antragsteller_id <> ? AND (' . implode(' OR ', $where) . ')
     ORDER BY a.created_at ASC'
);
$stmt->execute($params);
$offene = $stmt->fetchAll();

// Zeitraum je Antrag ermitteln und nach Beginn sortieren: Zeitkritisches zuerst,
// Anträge ohne Datum ans Ende, bei Gleichstand nach Eingang.
foreach ($offene as &$a) {
    $a['zeitraum'] = antrag_zeitraum($a);
}
unset($a);
usort($offene, fn($x, $y) =>
    [$x['zeitraum']['von'] === null, $x['zeitraum']['von'], $x['created_at']]
    <=> [$y['zeitraum']['von'] === null, $y['zeitraum']['von'], $y['created_at']]);

$vertretungen = array_keys(array_filter($stufen));   // Stufen, die ich immer mit sehe
$abwesend     = abwesende_vertretene($u);            // davon gerade wirklich abwesend

$wrapClass = 'wide'; // breitere Seite für die Tabelle
require __DIR__ . '/_header.php';
?>
<div class="card">
  <h2>Anträge zur Bearbeitung
    <?= $u['role']==='AL' ? '(meine Abteilung)' : '' ?></h2>
  <?php foreach ($vertretungen as $v): ?>
    <?php if (in_array($v, $abwesend, true)): ?>
      <div class="msg info">Die <?= h(STUFE_LABELS[$v]) ?> ist abwesend eingetragen – bitte ihre Anträge
        (Kennzeichen „Vertretung“) mit bearbeiten.</div>
    <?php else: ?>
      <p class="hint">Anträge der <?= h(STUFE_LABELS[$v]) ?> siehst du immer mit (Kennzeichen „Vertretung“),
        damit nichts liegen bleibt.</p>
    <?php endif; ?>
  <?php endforeach; ?>

  <?php if (!$offene): ?>
    <p>Aktuell liegen keine Anträge zur Bearbeitung vor.</p>
  <?php else: ?>
    <p class="hint">Sortiert nach Beginn des Zeitraums – Zeitkritisches steht oben.</p>
    <div class="table-scroll">
    <table>
      <tr><th>Nr.</th><th>Antragsteller</th><th>Anlass</th><th>Von</th><th>Bis</th><th>Stufe</th><th>Eingereicht</th><th>Aktion</th></tr>
      <?php foreach ($offene as $a):
          $istVertretung = $stufen[$a['stufe']];
          $verb = stufen_aktion($a['stufe'], naechste_stufe($a) === null)['button'];
          $untisMoeglich = in_array($a['stufe'], ['StSL', 'SL'], true) && !$a['untis_eingetragen'];
          $zeitraum = zeitraum_text($a['zeitraum']);
          $dringend = zeitraum_dringlichkeit($a['zeitraum']);
          $vb = antrag_von_bis($a); ?>
        <tr<?= $dringend && $dringend['cls'] === 'dringend' ? ' class="zeile-dringend"' : '' ?>>
          <td class="nowrap"><?= h($a['antragsnummer']) ?></td>
          <td><?= h($a['antragsteller_name']) ?></td>
          <td><?= h(ANLASS_LABELS[$a['anlass']] ?? $a['anlass']) ?>
            <?php if ($a['anhaenge']): ?><span class="badge pdf" title="PDF angehängt – in den Details abrufbar">PDF</span><?php endif; ?></td>
          <td class="zeitraum"><?= $vb['von'] ? h(datum_de($vb['von'])) : '–' ?>
            <?php if ($vb['von_zeit'] !== ''): ?><br><span class="hint"><?= h($vb['von_zeit']) ?> Uhr</span><?php endif; ?>
            <?php if ($dringend): ?><br><span class="badge <?= h($dringend['cls']) ?>"><?= h($dringend['text']) ?></span><?php endif; ?></td>
          <td class="zeitraum"><?= $vb['bis'] ? h(datum_de($vb['bis'])) : '–' ?>
            <?php if ($vb['bis_zeit'] !== ''): ?><br><span class="hint"><?= h($vb['bis_zeit']) ?> Uhr</span><?php endif; ?>
            <?php if ($vb['unplausibel']): ?><br><span class="badge dringend" title="Das Ende liegt vor dem Beginn – bitte mit der antragstellenden Person klären">vor Beginn!</span><?php endif; ?></td>
          <td><?= h(STUFE_LABELS[$a['stufe']]) ?>
            <?php if ($istVertretung): ?><br><span class="badge vertretung">Vertretung</span><?php endif; ?>
            <?php if ($a['untis_eingetragen']): ?><br><span class="badge genehmigt">in Untis</span><?php endif; ?></td>
          <td class="nowrap"><?= h(date('d.m.Y', strtotime($a['created_at']))) ?></td>
          <td style="white-space:nowrap;">
            <a class="btn secondary" style="margin:0;padding:5px 10px;" href="antrag.php?id=<?= (int)$a['id'] ?>">Details</a>
            <button class="btn green" style="margin:0;padding:5px 10px;"
              data-id="<?= (int)$a['id'] ?>" data-nr="<?= h($a['antragsnummer']) ?>"
              data-name="<?= h($a['antragsteller_name']) ?>" data-verb="<?= h($verb) ?>"
              data-tun="<?= h(lcfirst($verb)) ?>" data-untis="<?= $untisMoeglich ? '1' : '' ?>"
              data-zeitraum="<?= $zeitraum !== '–' ? h($zeitraum . ($dringend ? ' – ' . $dringend['text'] : '')) : '' ?>"
              data-vertretung="<?= $istVertretung ? h(STUFE_LABELS[$a['stufe']]) : '' ?>"
              onclick="openConfirm(this)"><?= h($verb) ?></button>
            <button class="btn red" style="margin:0;padding:5px 10px;"
              data-id="<?= (int)$a['id'] ?>" data-nr="<?= h($a['antragsnummer']) ?>"
              onclick="ablehnen(this)">Ablehnen</button>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
    </div>
  <?php endif; ?>
</div>

<!-- verstecktes Formular für alle Aktionen -->
<form method="post" action="bearbeitung.php" id="actionForm" style="display:none;">
  <?= csrf_field() ?>
  <input type="hidden" name="action" id="fAction">
  <input type="hidden" name="antrag_id" id="fAntragId">
  <input type="hidden" name="kommentar" id="fKommentar">
  <input type="hidden" name="untis" id="fUntis">
</form>

<!-- doppelte Bestätigung -->
<div class="modal-overlay" id="confirmModal">
  <div class="modal-box">
    <h3 id="modalTitle"></h3>
    <div id="modalStep1">
      <p id="modalText"></p>
      <p id="modalZeitraum" class="modal-zeitraum" style="display:none;"></p>
      <label class="check modal-untis" id="modalUntisWrap" style="display:none;">
        <input type="checkbox" id="modalUntis"> In Untis eingetragen</label>
      <button class="btn green" id="modalYes" onclick="confirmStep2()"></button>
      <button class="btn secondary" onclick="closeModal()">Abbrechen</button>
    </div>
    <div id="modalStep2" style="display:none;">
      <p><strong>Sicherheitsabfrage:</strong> Bitte erneut bestätigen. Diese Aktion erzeugt einen Log-Eintrag.</p>
      <button class="btn green" onclick="finalize()">Endgültig bestätigen</button>
      <button class="btn secondary" onclick="closeModal()">Abbrechen</button>
    </div>
  </div>
</div>

<script>
var curId = null;
function openConfirm(btn){
  var d = btn.dataset;
  curId = d.id;
  document.getElementById('modalTitle').innerText = d.verb;
  document.getElementById('modalYes').innerText = 'Ja, ' + d.tun;
  document.getElementById('modalText').innerText =
    'Antrag ' + d.nr + ' von ' + d.name + ' wirklich ' + d.tun + '?'
    + (d.vertretung ? ' (in Vertretung für die ' + d.vertretung + ')' : '');
  document.getElementById('modalUntisWrap').style.display = d.untis ? 'flex' : 'none';
  document.getElementById('modalUntis').checked = false;
  var z = document.getElementById('modalZeitraum');
  z.innerText = d.zeitraum ? 'Zeitraum: ' + d.zeitraum : '';
  z.style.display = d.zeitraum ? 'block' : 'none';
  document.getElementById('modalStep1').style.display='block';
  document.getElementById('modalStep2').style.display='none';
  document.getElementById('confirmModal').classList.add('active');
}
function confirmStep2(){
  document.getElementById('modalStep1').style.display='none';
  document.getElementById('modalStep2').style.display='block';
}
function finalize(){
  document.getElementById('fAction').value = 'abzeichnen';
  document.getElementById('fAntragId').value = curId;
  document.getElementById('fUntis').value = document.getElementById('modalUntis').checked ? '1' : '';
  document.getElementById('actionForm').submit();
}
function closeModal(){
  document.getElementById('confirmModal').classList.remove('active');
  curId = null;
}
function ablehnen(btn){
  var nr = btn.dataset.nr;
  if(!confirm('Antrag ' + nr + ' wirklich ablehnen?')) return;
  var grund = prompt('Grund der Ablehnung (optional):', '');
  if(grund === null) return; // Abbrechen
  document.getElementById('fAction').value = 'ablehnen';
  document.getElementById('fAntragId').value = btn.dataset.id;
  document.getElementById('fUntis').value = '';
  document.getElementById('fKommentar').value = grund;
  document.getElementById('actionForm').submit();
}
</script>
<?php require __DIR__ . '/_footer.php'; ?>
