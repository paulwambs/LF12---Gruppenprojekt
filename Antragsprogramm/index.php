<?php
require_once __DIR__ . '/db.php';
$u = require_antragsrolle(); // Admins landen in der Nutzerverwaltung
$active = 'dashboard';
$pdo = db();

// Eigene Anträge (alle Rollen dürfen Anträge stellen)
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS gesamt, COALESCE(SUM(status = 'genehmigt'), 0) AS genehmigt,
            COALESCE(SUM(status = 'offen'), 0) AS offen
     FROM antraege WHERE antragsteller_id = ?"
);
$stmt->execute([$u['id']]);
$meine = $stmt->fetch();

// Für Leitungen: wie viele Anträge warten – auf mich selbst und (StSL/SL) auf die andere Stufe?
$zuBearbeiten = 0;
$inVertretung = [];   // stufe => Anzahl
$stufen = bearbeitbare_stufen($u);
foreach ($stufen as $stufe => $istVertretung) {
    if ($stufe === 'AL') {
        $s = $pdo->prepare("SELECT COUNT(*) FROM antraege WHERE status = 'offen' AND stufe = 'AL' AND abteilung_id = ? AND antragsteller_id <> ?");
        $s->execute([$u['abteilung_id'], $u['id']]);
    } else {
        $s = $pdo->prepare("SELECT COUNT(*) FROM antraege WHERE status = 'offen' AND stufe = ? AND antragsteller_id <> ?");
        $s->execute([$stufe, $u['id']]);
    }
    $anzahl = (int)$s->fetchColumn();
    if ($istVertretung) {
        $inVertretung[$stufe] = $anzahl;
    } else {
        $zuBearbeiten += $anzahl;
    }
}
$abwesend = abwesende_vertretene($u);

// Abwesenheit (nur StSL und SL) – immer frisch aus der DB, nicht aus der Session
$abwesendBis = null;
if (isset(VERTRETUNG[$u['role']])) {
    $s = $pdo->prepare('SELECT abwesend_bis FROM users WHERE id = ?');
    $s->execute([$u['id']]);
    $abwesendBis = $s->fetchColumn() ?: null;
}

require __DIR__ . '/_header.php';
?>
<div class="card">
  <h2>Meine Übersicht</h2>
  <p>Angemeldet als <strong><?= h($u['display_name']) ?></strong> (<?= h(ROLE_LABELS[$u['role']]) ?>).</p>

  <?php if ($stufen): ?>
    <p>Aktuell warten <strong><?= $zuBearbeiten ?></strong> Anträge auf deine Bearbeitung.
      <?php foreach ($inVertretung as $v => $anzahl): ?>
        <br>Bei der <?= h(STUFE_LABELS[$v]) ?> liegen <strong><?= $anzahl ?></strong> – die siehst du in der Liste mit.
      <?php endforeach; ?></p>
    <?php foreach ($abwesend as $v): ?>
      <div class="msg info">Die <?= h(STUFE_LABELS[$v]) ?> ist abwesend eingetragen – bitte ihre Anträge mit bearbeiten.</div>
    <?php endforeach; ?>
    <a class="btn accent" href="bearbeitung.php">Anträge zur Bearbeitung</a>
  <?php endif; ?>

  <p>Du hast <strong><?= (int)$meine['gesamt'] ?></strong> Anträge gestellt,
     davon <strong><?= (int)$meine['offen'] ?></strong> in Bearbeitung und
     <strong><?= (int)$meine['genehmigt'] ?></strong> genehmigt.</p>
  <a class="btn <?= $stufen ? 'secondary' : 'accent' ?>" href="neuer_antrag.php">+ Neuen Antrag stellen</a>
  <a class="btn secondary" href="meine_antraege.php">Meine Anträge &amp; Status</a>
</div>

<?php if (isset(VERTRETUNG[$u['role']])): ?>
<div class="card">
  <h2>Abwesenheit</h2>
  <?php if (ist_abwesend($abwesendBis)): ?>
    <div class="msg info">Du bist als abwesend eingetragen bis einschließlich
      <strong><?= h(date('d.m.Y', strtotime($abwesendBis))) ?></strong>.
      Die <?= h(STUFE_LABELS[VERTRETUNG[$u['role']]]) ?> bekommt in dieser Zeit die Benachrichtigungen
      und übernimmt deine Anträge.</div>
    <form method="post" action="abwesenheit.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="zurueck">
      <button class="btn green" type="submit">Ich bin wieder da</button>
    </form>
  <?php else: ?>
    <p class="hint">Die <?= h(STUFE_LABELS[VERTRETUNG[$u['role']]]) ?> sieht deine Anträge ohnehin immer mit.
      Trägst du eine Abwesenheit ein (z. B. Urlaub, Krankheit), bekommt sie in dieser Zeit zusätzlich die
      Untis-Benachrichtigungen und einen Hinweis, deine Anträge zu übernehmen. Nach dem eingetragenen Tag
      giltst du automatisch wieder als anwesend.</p>
    <form method="post" action="abwesenheit.php" class="inline-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="abwesend">
      <div><label>Abwesend bis einschließlich</label>
        <input type="date" name="bis" required min="<?= date('Y-m-d') ?>"></div>
      <button class="btn" type="submit">Abwesenheit eintragen</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
  <h2>Ablauf des Genehmigungsprozesses</h2>
  <div class="progress">
    <div class="step done">Lehrkraft stellt Antrag</div>
    <div class="step done">Abteilungsleitung zeichnet ab</div>
    <div class="step done">Stellv. Schulleitung nimmt zur Kenntnis</div>
    <div class="step done">Schulleitung genehmigt</div>
  </div>
  <p class="hint">Anträge von Leitungen beginnen eine Stufe höher (AL → StSL → SL, StSL → SL).
    Anträge der Schulleitung zeichnet die stellv. Schulleitung ab. Niemand zeichnet seinen eigenen Antrag ab.
    Stellv. Schulleitung und Schulleitung vertreten sich bei Abwesenheit gegenseitig.
    Jeder Schritt wird protokolliert.</p>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
