<?php
/**
 * Neuer Antrag nach QM-Formular "Änderung der Unterrichtsorganisation".
 * Anlässe, Abschnitte und Felder kommen aus anlaesse.php.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notify.php';
$u = require_antragsrolle(); // alle Rollen außer Admin dürfen Anträge stellen
$active = 'neu';
$pdo = db();

// Weg des Antrags hängt von der Rolle des Antragstellers ab
$ablauf = ABLAUF_JE_ROLLE[$u['role']];

// Profil frisch aus der DB (Amtsbezeichnung, Abteilung)
$stmt = $pdo->prepare('SELECT u.nachname, u.vorname, u.amtsbezeichnung, ab.name AS abteilung FROM users u LEFT JOIN abteilung ab ON ab.id = u.abteilung_id WHERE u.id = ?');
$stmt->execute([$u['id']]);
$profil = $stmt->fetch();

// Lehrkräfte brauchen einen Abteilungsleiter in ihrer Abteilung, sonst bliebe der Antrag liegen
$sperrgrund = '';
if ($ablauf[0] === 'AL') {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'AL' AND abteilung_id = ?");
    $stmt->execute([$u['abteilung_id']]);
    if ($u['abteilung_id'] === null) {
        $sperrgrund = 'Dir ist keine Abteilung zugeordnet. Bitte wende dich an die Verwaltung.';
    } elseif ((int)$stmt->fetchColumn() === 0) {
        $sperrgrund = 'Für deine Abteilung ist kein Abteilungsleiter eingetragen. Bitte wende dich an die Verwaltung.';
    }
}

$errors = [];
$maxUpload = upload_limit_bytes();

// Ist die Anfrage größer als post_max_size, verwirft PHP alle Formulardaten (auch das CSRF-Token).
// Dann eine verständliche Meldung statt "Ungültiges Formular" zeigen.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $errors[] = 'Die PDF ist zu groß (höchstens ' . format_bytes($maxUpload) . '). Bitte den Antrag erneut ausfüllen.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $sperrgrund !== '') {
    csrf_check();
    $errors[] = $sperrgrund;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $anlass = $_POST['anlass'] ?? '';
    // Amtsbezeichnung kommt ausschließlich aus dem Benutzerkonto (wird bei der Kontoerstellung
    // festgelegt) – ein mitgeschickter Wert wird bewusst ignoriert.
    $amtsbezeichnung = (string)($profil['amtsbezeichnung'] ?? '');

    if (!isset(ANLASS_ABSCHNITTE[$anlass])) {
        $errors[] = 'Bitte einen Anlass auswählen (Punkt 1).';
    } else {
        // Nur die Abschnitte dieses Anlasses prüfen und übernehmen
        [$daten, $feldFehler] = pruefe_antrag($anlass, $_POST);
        array_push($errors, ...$feldFehler);
    }

    // Optionaler PDF-Anhang (bei allen Anlässen)
    $pdf = null;
    try {
        $pdf = pruefe_pdf_upload($_FILES['pdf'] ?? null);
    } catch (RuntimeException $e) {
        $errors[] = $e->getMessage();
    }
    if ($errors && !empty($_FILES['pdf']['name'])) {
        $errors[] = 'Bitte die PDF erneut auswählen (aus Sicherheitsgründen merkt sich der Browser die Datei nicht).';
    }

    if (!$errors) {
        // Kopfdaten zum Zeitpunkt des Antrags festhalten
        $daten = ['kopf' => ['nachname' => $profil['nachname'], 'vorname' => $profil['vorname'],
                             'amtsbezeichnung' => $amtsbezeichnung, 'abteilung' => $profil['abteilung']]] + $daten;

        // Antragsnummer JJJJ-NNNN generieren
        $jahr = date('Y');
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM antraege WHERE antragsnummer LIKE ?");
        $stmt->execute([$jahr . '-%']);
        $nummer = sprintf('%s-%04d', $jahr, ((int)$stmt->fetchColumn()) + 1);

        $pdo->beginTransaction();
        $pdo->prepare(
            'INSERT INTO antraege (antragsnummer, antragsteller_id, abteilung_id, anlass, daten, ablauf, status, stufe)
             VALUES (?,?,?,?,?,?, "offen", ?)'
        )->execute([
            $nummer, $u['id'], $u['abteilung_id'], $anlass,
            json_encode($daten, JSON_UNESCAPED_UNICODE), implode(',', $ablauf), $ablauf[0],
        ]);
        $antragId = (int)$pdo->lastInsertId();

        // PDF unter einheitlichem Namen ablegen (Uhrzeit_Datum_Antragsteller.pdf)
        $pdfName = null;
        if ($pdf) {
            if (!is_dir(UPLOAD_DIR)) {
                mkdir(UPLOAD_DIR, 0775, true);
            }
            $pdfName = anhang_dateiname($u['display_name']);
            if (!move_uploaded_file($pdf['tmp_name'], UPLOAD_DIR . '/' . $pdfName)) {
                $pdo->rollBack();
                flash('err', 'Die PDF konnte nicht gespeichert werden. Der Antrag wurde nicht abgesendet.');
                redirect('neuer_antrag.php');
            }
            $pdo->prepare(
                'INSERT INTO antrag_anhang (antrag_id, dateiname, originalname, groesse, hochgeladen_von)
                 VALUES (?,?,?,?,?)'
            )->execute([$antragId, $pdfName, mb_substr(basename($pdf['name']), 0, 255), (int)$pdf['size'], $u['id']]);
        }

        $pdo->prepare(
            'INSERT INTO antrag_log (antrag_id, user_id, aktion, kommentar) VALUES (?,?, "erstellt", ?)'
        )->execute([$antragId, $u['id'], 'Antrag eingereicht' . ($pdfName ? " (PDF-Anhang: $pdfName)" : '')]);
        try {
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdfName) {
                @unlink(UPLOAD_DIR . '/' . $pdfName); // keine verwaiste Datei zurücklassen
            }
            throw $e;
        }

        flash('ok', "Antrag $nummer wurde abgesendet und protokolliert."
            . ($pdfName ? " PDF gespeichert als $pdfName." : ''));
        // erste Stufe über Untis benachrichtigen (blockiert nie den Antrag)
        if ($hinweis = notify_workflow($antragId, 'erstellt')) {
            flash('err', $hinweis);
        }
        redirect('meine_antraege.php');
    }
}

/* ------------------------------------------------------------------ */
/*  Formular-Bausteine                                                 */
/* ------------------------------------------------------------------ */

/** Zuordnung Art -> 4.1/4.2 (für das Ein-/Ausblenden der passenden Arten) */
$artZuVariante = [];
foreach (VERANSTALTUNG_ARTEN as $variante => $arten) {
    foreach ($arten as $art) {
        $artZuVariante[$art] = $variante;
    }
}

/** Ein Formularfeld als HTML. $name ist der Feldname, $wert der (ggf. zurückgegebene) Wert. */
function form_feld(string $abs, string $key, array $feld, $wert, string $name): string
{
    global $artZuVariante;
    $pflicht = !empty($feld['pflicht']);
    $stern = $pflicht ? ' <span class="pflicht">*</span>' : '';
    $req = $pflicht ? ' required' : '';
    $klasse = 'feld' . (!empty($feld['halb']) ? ' halb' : '');

    switch ($feld['typ']) {
        case 'check':
            return '<div class="' . $klasse . '"><label class="check"><input type="checkbox" name="' . h($name) . '" value="1"'
                . (!empty($wert) ? ' checked' : '') . $req . '> ' . h($feld['label']) . $stern . '</label></div>';
        case 'multi':
        case 'radio':
            $html = '<div class="' . $klasse . '"><label>' . h($feld['label']) . $stern . '</label><div class="optionen">';
            $erste = true;
            foreach ($feld['optionen'] as $opt => $text) {
                $gewaehlt = $feld['typ'] === 'multi' ? in_array($opt, (array)$wert, true) : $wert === $opt;
                $extra = ($abs === 'veranstaltung' && $key === 'art') ? ' data-variante="' . h($artZuVariante[$opt]) . '"' : '';
                $html .= '<label class="check"' . $extra . '><input type="' . ($feld['typ'] === 'multi' ? 'checkbox' : 'radio')
                    . '" name="' . h($name) . ($feld['typ'] === 'multi' ? '[]' : '') . '" value="' . h($opt) . '"'
                    . ($gewaehlt ? ' checked' : '') . ($feld['typ'] === 'radio' && $erste ? $req : '') . '> ' . h($text) . '</label>';
                $erste = false;
            }
            return $html . '</div></div>';
        default:
            $id = ($abs === 'veranstaltung' && $key === 'ziel') ? ' data-ziel' : '';
            return '<div class="' . $klasse . '"><label' . $id . '>' . h($feld['label']) . $stern . '</label>'
                . '<input type="' . h($feld['typ']) . '" name="' . h($name) . '" value="' . h(is_string($wert) ? $wert : '') . '"' . $req . '></div>';
    }
}

/** Eine Zeile eines tabellarischen Abschnitts (2.2 / 5). $i = Index oder "__i__" für die Vorlage. */
function form_zeile(string $abs, $i, array $werte): string
{
    $html = '<div class="zeile">';
    foreach (ABSCHNITTE[$abs]['felder'] as $key => $feld) {
        $html .= form_feld($abs, $key, $feld, $werte[$key] ?? null, "{$abs}[{$i}][{$key}]");
    }
    return $html . '<button type="button" class="btn secondary small zeile-weg">Zeile entfernen</button></div>';
}

$gewaehlt = $_POST['anlass'] ?? '';
$post = fn(string $abs) => is_array($_POST[$abs] ?? null) ? $_POST[$abs] : [];

require __DIR__ . '/_header.php';
?>
<div class="card">
  <h2>Änderung der Unterrichtsorganisation – neuer Antrag</h2>
  <?php foreach ($errors as $e): ?><div class="msg err"><?= h($e) ?></div><?php endforeach; ?>
  <?php if ($sperrgrund !== '' && !$errors): ?><div class="msg err"><?= h($sperrgrund) ?></div><?php endif; ?>
  <p class="hint">Dein Antrag durchläuft:
    <?= h(implode(' → ', array_map(fn($s) => STUFE_LABELS[$s], $ablauf))) ?>.
    Felder mit <span class="pflicht">*</span> sind Pflicht.</p>

  <form method="post" action="neuer_antrag.php" id="antragForm" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="felder">
      <div class="feld halb"><label>Nachname</label><input type="text" value="<?= h($profil['nachname']) ?>" disabled></div>
      <div class="feld halb"><label>Vorname</label><input type="text" value="<?= h($profil['vorname']) ?>" disabled></div>
      <div class="feld halb"><label>Amtsbezeichnung</label>
        <input type="text" value="<?= h($profil['amtsbezeichnung'] ?: 'nicht hinterlegt – bitte an die Verwaltung wenden') ?>" disabled></div>
      <div class="feld halb"><label>Abteilung</label><input type="text" value="<?= h($profil['abteilung'] ?? '–') ?>" disabled></div>
      <div class="feld halb"><label>Datum</label><input type="text" value="<?= date('d.m.Y') ?>" disabled></div>
    </div>
    <p class="hint">Name, Amtsbezeichnung und Abteilung stammen aus deinem Benutzerkonto und werden von der Verwaltung gepflegt.</p>

    <h3 class="subhead">1. Anlass <span class="pflicht">*</span></h3>
    <div class="radio-list">
      <?php foreach (ANLASS_LABELS as $key => $label): ?>
        <label>
          <input type="radio" name="anlass" value="<?= h($key) ?>" required
                 onclick="showAnlass('<?= h($key) ?>')" <?= $gewaehlt === $key ? 'checked' : '' ?>>
          <?= h($label) ?>
        </label>
      <?php endforeach; ?>
    </div>

    <?php foreach (ABSCHNITTE as $abs => $def): ?>
      <section class="abschnitt" data-abschnitt="<?= h($abs) ?>" hidden>
        <h3 class="subhead"><?= h($def['nr'] . ' ' . $def['titel']) ?></h3>
        <?php if (!empty($def['hinweis'])): ?><p class="hint"><?= h($def['hinweis']) ?></p><?php endif; ?>

        <?php if (!empty($def['zeilen'])):
            $zeilen = array_values(array_filter($post($abs), 'is_array'));
            if (!$zeilen && ($def['min'] ?? 0) > 0) { $zeilen = [[]]; } ?>
          <div class="zeilen" data-zeilen="<?= h($abs) ?>">
            <?php foreach ($zeilen as $i => $z): ?><?= form_zeile($abs, $i, $z) ?><?php endforeach; ?>
          </div>
          <template id="vorlage-<?= h($abs) ?>"><?= form_zeile($abs, '__i__', []) ?></template>
          <button type="button" class="btn secondary small zeile-neu" data-fuer="<?= h($abs) ?>">+ <?= h($def['zeile_label']) ?> hinzufügen</button>
        <?php else: ?>
          <div class="felder">
            <?php foreach ($def['felder'] as $key => $feld): ?>
              <?= form_feld($abs, $key, $feld, $post($abs)[$key] ?? null, "{$abs}[{$key}]") ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>

    <h3 class="subhead">PDF anhängen (optional)</h3>
    <input type="file" name="pdf" id="pdf" accept="application/pdf,.pdf">
    <p class="hint">Nur PDF, höchstens <?= h(format_bytes($maxUpload)) ?>, z. B. Anordnung des Dienstgeschäftes oder
      Einladungsschreiben. Die Datei wird einheitlich benannt (Uhrzeit_Datum_Antragsteller.pdf) und ist für dich und
      die bearbeitenden Leitungen in den Details abrufbar.</p>

    <br>
    <button class="btn accent" type="submit">Antrag absenden</button>
    <a class="btn secondary" href="index.php">Abbrechen</a>
  </form>
</div>

<script>
var ABSCHNITTE_JE_ANLASS = <?= json_encode(ANLASS_ABSCHNITTE) ?>;

// Nur die Abschnitte des gewählten Anlasses zeigen. Ausgeblendete Felder werden
// deaktiviert: Sie werden dann weder geprüft (required) noch mitgesendet.
function showAnlass(anlass){
  var aktiv = ABSCHNITTE_JE_ANLASS[anlass] || [];
  document.querySelectorAll('section.abschnitt').forEach(function(s){
    var an = aktiv.indexOf(s.dataset.abschnitt) !== -1;
    s.hidden = !an;
    s.querySelectorAll('input, select, textarea, button').forEach(function(el){ el.disabled = !an; });
  });
  varianteAnpassen();
}

// 4.1 / 4.2: nur die passenden Arten anbieten und die Beschriftung "Ziel" bzw. "Thema/Ort" setzen
function varianteAnpassen(){
  var sec = document.querySelector('section[data-abschnitt="veranstaltung"]');
  if(!sec || sec.hidden) return;
  var v = sec.querySelector('input[name="veranstaltung[variante]"]:checked');
  var variante = v ? v.value : '';
  sec.querySelectorAll('label[data-variante]').forEach(function(l){
    var passt = l.dataset.variante === variante;
    l.style.display = passt ? '' : 'none';
    var input = l.querySelector('input');
    input.disabled = !passt;
    if(!passt) input.checked = false;
  });
  var ziel = sec.querySelector('label[data-ziel]');
  if(ziel) ziel.innerHTML = (variante === 'sonstige' ? 'Thema/Ort' : 'Ziel') + ' <span class="pflicht">*</span>';
}
document.querySelectorAll('input[name="veranstaltung[variante]"]').forEach(function(r){
  r.addEventListener('change', varianteAnpassen);
});

// Zeilen in 2.2 / 5 hinzufügen und entfernen
var zeilenZaehler = 1000;
document.addEventListener('click', function(e){
  if(e.target.classList.contains('zeile-neu')){
    var abs = e.target.dataset.fuer;
    var html = document.getElementById('vorlage-' + abs).innerHTML.replace(/__i__/g, String(zeilenZaehler++));
    document.querySelector('[data-zeilen="' + abs + '"]').insertAdjacentHTML('beforeend', html);
  }
  if(e.target.classList.contains('zeile-weg')){
    e.target.closest('.zeile').remove();
  }
});

// Bei Neuladen mit Fehlern die zuvor gewählte Auswahl wieder herstellen
var pre = document.querySelector('input[name=anlass]:checked');
if(pre) showAnlass(pre.value); else showAnlass('');

// Zu große oder falsche Datei schon vor dem Absenden melden (der Server prüft trotzdem)
var MAX_UPLOAD = <?= (int)$maxUpload ?>;
document.getElementById('pdf').addEventListener('change', function(){
  var f = this.files[0];
  if(!f) return;
  if(!/\.pdf$/i.test(f.name)){
    alert('Es sind nur PDF-Dateien erlaubt.'); this.value = '';
  } else if(f.size > MAX_UPLOAD){
    alert('Die PDF ist zu groß (höchstens <?= h(format_bytes($maxUpload)) ?>).'); this.value = '';
  }
});
</script>
<?php require __DIR__ . '/_footer.php'; ?>
