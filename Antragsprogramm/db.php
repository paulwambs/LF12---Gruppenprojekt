<?php
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Liefert eine (einmalig aufgebaute) PDO-Verbindung.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

/* ------------------------------------------------------------------ */
/*  Authentifizierung / Session                                        */
/* ------------------------------------------------------------------ */

/**
 * Angemeldeter Benutzer – bei jedem Seitenaufruf frisch aus der Datenbank geladen.
 * So wirken Rollenänderungen sofort, und ein gesperrtes oder gelöschtes Konto
 * wird beim nächsten Klick abgemeldet.
 */
function current_user(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $id = $_SESSION['user']['id'] ?? null;
    if (!$id) {
        return $cache = null;
    }
    $stmt = db()->prepare('SELECT id, username, display_name, email, role, abteilung_id, ist_root, aktiv FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || !$row['aktiv']) {
        unset($_SESSION['user']);
        return $cache = null;
    }
    $cache = [
        'id'           => (int)$row['id'],
        'username'     => $row['username'],
        'display_name' => $row['display_name'],
        'email'        => $row['email'],
        'role'         => $row['role'],
        'abteilung_id' => $row['abteilung_id'] !== null ? (int)$row['abteilung_id'] : null,
        'ist_root'     => (bool)$row['ist_root'],
    ];
    $_SESSION['user'] = $cache;
    return $cache;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        header('Location: login.php');
        exit;
    }
    return $u;
}

/** Für Seiten rund um Anträge: alle außer Admins (die haben nur die Nutzerverwaltung). */
function require_antragsrolle(): array
{
    $u = require_login();
    if ($u['role'] === 'Admin') {
        redirect('admin.php');
    }
    return $u;
}

/** Erzwingt eine bestimmte Rolle, sonst Abbruch. */
function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        echo 'Kein Zugriff für diese Rolle.';
        exit;
    }
    return $u;
}

/* ------------------------------------------------------------------ */
/*  CSRF-Schutz                                                        */
/* ------------------------------------------------------------------ */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        http_response_code(419);
        exit('Ungültiges oder abgelaufenes Formular (CSRF).');
    }
}

/* ------------------------------------------------------------------ */
/*  Fachliche Hilfsfunktionen / Beschriftungen                         */
/* ------------------------------------------------------------------ */

const ROLE_LABELS = [
    'LK'   => 'Lehrkraft',
    'AL'   => 'Abteilungsleiter',
    'StSL' => 'Stellv. Schulleiter',
    'SL'   => 'Schulleiter',
    'Admin' => 'Administrator',
];

// Anlässe, Formular-Abschnitte und Felder: siehe anlaesse.php (nach QM-Formular
// "F_Änderung der Unterrichtsorganisation", Version 07/2024)
require_once __DIR__ . '/anlaesse.php';

const STUFE_LABELS = [
    'AL'   => 'Abteilungsleitung',
    'StSL' => 'Stellv. Schulleitung',
    'SL'   => 'Schulleitung',
];

// Weg eines Antrags je nach Rolle des Antragstellers: Er beginnt eine Stufe
// über dem Antragsteller. Ein SL-Antrag wird vom StSL abgezeichnet und ist damit genehmigt.
const ABLAUF_JE_ROLLE = [
    'LK'   => ['AL', 'StSL', 'SL'],
    'AL'   => ['StSL', 'SL'],
    'StSL' => ['SL'],
    'SL'   => ['StSL'],
];

// Gegenseitige Vertretung bei Abwesenheit
const VERTRETUNG = [
    'StSL' => 'SL',
    'SL'   => 'StSL',
];

const LOG_LABELS = [
    'erstellt'       => 'Antrag gestellt',
    'abgezeichnet'   => 'Abgezeichnet',
    'genehmigt'      => 'Genehmigt',
    'abgelehnt'      => 'Abgelehnt',
    'weitergeleitet' => 'Weitergeleitet', // nur Benachrichtigungen
    'untis'          => 'In Untis eingetragen',
];

function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** Merkt eine einmalige Meldung für die nächste Seite vor. */
function flash(string $type, string $text): void
{
    $_SESSION['flash'][] = ['type' => $type, 'text' => $text];
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/* ------------------------------------------------------------------ */
/*  Zeitraum eines Antrags (von–bis)                                   */
/* ------------------------------------------------------------------ */

/** Gültiges Datum im Format JJJJ-MM-TT oder null. */
function als_datum(?string $wert): ?string
{
    $wert = trim((string)$wert);
    $d = DateTime::createFromFormat('!Y-m-d', $wert);
    return ($d && $d->format('Y-m-d') === $wert) ? $wert : null;
}

/** "10.12.–11.12.2026", "10.12.2026" oder "–". */
function zeitraum_text(array $z): string
{
    if ($z['von'] === null) {
        return '–';
    }
    $von = new DateTime($z['von']);
    if ($z['bis'] === null) {
        return $von->format('d.m.Y');
    }
    $bis = new DateTime($z['bis']);
    $vonFormat = $von->format('Y') === $bis->format('Y') ? 'd.m.' : 'd.m.Y';
    return $von->format($vonFormat) . '–' . $bis->format('d.m.Y');
}

/**
 * Dringlichkeit relativ zu heute: ['cls' => CSS-Klasse, 'text' => Hinweis] oder null.
 * Rot: läuft bereits / heute / morgen / in 2–3 Tagen. Gelb: in 4–7 Tagen. Grau: Zeitraum vorbei.
 */
function zeitraum_dringlichkeit(array $z): ?array
{
    if ($z['von'] === null) {
        return null;
    }
    $heute = new DateTime('today');
    $tageBisBeginn = (int)$heute->diff(new DateTime($z['von']))->format('%r%a');
    $tageBisEnde = (int)$heute->diff(new DateTime($z['bis'] ?? $z['von']))->format('%r%a');

    if ($tageBisEnde < 0) {
        return ['cls' => 'vorbei', 'text' => 'Zeitraum vorbei'];
    }
    if ($tageBisBeginn < 0) {
        return ['cls' => 'dringend', 'text' => 'läuft bereits'];
    }
    return match (true) {
        $tageBisBeginn === 0 => ['cls' => 'dringend', 'text' => 'heute'],
        $tageBisBeginn === 1 => ['cls' => 'dringend', 'text' => 'morgen'],
        $tageBisBeginn <= 3  => ['cls' => 'dringend', 'text' => "in $tageBisBeginn Tagen"],
        $tageBisBeginn <= 7  => ['cls' => 'bald',     'text' => "in $tageBisBeginn Tagen"],
        default              => null,
    };
}

/* ------------------------------------------------------------------ */
/*  Kästchen "Untis" (Formular): in Untis eingetragen                  */
/* ------------------------------------------------------------------ */

/** StSL und SL dürfen einen (nicht abgelehnten) Antrag als "in Untis eingetragen" markieren. */
function darf_untis_markieren(array $u, array $antrag): bool
{
    return in_array($u['role'], ['StSL', 'SL'], true)
        && $antrag['status'] !== 'abgelehnt'
        && empty($antrag['untis_eingetragen']);
}

/** Setzt den Haken (einmalig) und protokolliert es. Liefert true, wenn neu gesetzt. */
function untis_markieren(int $antragId, int $userId): bool
{
    $stmt = db()->prepare(
        'UPDATE antraege SET untis_eingetragen = 1, untis_eingetragen_von = ?, untis_eingetragen_am = NOW()
         WHERE id = ? AND untis_eingetragen = 0'
    );
    $stmt->execute([$userId, $antragId]);
    if ($stmt->rowCount() === 0) {
        return false;
    }
    db()->prepare('INSERT INTO antrag_log (antrag_id, user_id, aktion) VALUES (?,?, "untis")')
        ->execute([$antragId, $userId]);
    return true;
}

/** Wer darf einen Antrag (und seine Anhänge) sehen? Antragsteller selbst und alle Leitungen. */
function darf_antrag_sehen(array $u, array $antrag): bool
{
    // Admins (Nutzerverwaltung) sehen keine Anträge
    return (int)$antrag['antragsteller_id'] === $u['id'] || in_array($u['role'], ['AL', 'StSL', 'SL'], true);
}

/* ------------------------------------------------------------------ */
/*  PDF-Anhänge                                                        */
/* ------------------------------------------------------------------ */

/** "2M" / "8M" / "1G" aus der php.ini in Bytes umrechnen. */
function ini_bytes(string $wert): int
{
    $wert = trim($wert);
    $zahl = (int)$wert;
    return match (strtoupper(substr($wert, -1))) {
        'G' => $zahl * 1024 ** 3,
        'M' => $zahl * 1024 ** 2,
        'K' => $zahl * 1024,
        default => $zahl,
    };
}

/** Tatsächliche Höchstgröße: kleinster Wert aus App-Einstellung und php.ini. */
function upload_limit_bytes(): int
{
    return min(UPLOAD_MAX_BYTES,
        ini_bytes((string)ini_get('upload_max_filesize')),
        ini_bytes((string)ini_get('post_max_size')));
}

function format_bytes(int $b): string
{
    return $b >= 1024 ** 2
        ? number_format($b / 1024 ** 2, 1, ',', '.') . ' MB'
        : number_format(max(1, (int)round($b / 1024)), 0, ',', '.') . ' KB';
}

/**
 * Einheitlicher Dateiname: Uhrzeit_Datum_Antragsteller.pdf, z.B. 14-30_2026-11-30_Mueller_Anna.pdf.
 * Umlaute werden umgeschrieben, alles außer Buchstaben/Ziffern wird zu "_".
 * Gibt es den Namen schon (gleiche Person, gleiche Minute), wird _2, _3, … angehängt.
 */
function anhang_dateiname(string $antragsteller, ?int $zeit = null): string
{
    $zeit ??= time();
    $name = strtr($antragsteller, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss']);
    $name = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $name), '_') ?: 'Antragsteller';
    $basis = date('H-i', $zeit) . '_' . date('Y-m-d', $zeit) . '_' . $name;

    $kandidat = $basis . '.pdf';
    for ($n = 2; is_file(UPLOAD_DIR . '/' . $kandidat); $n++) {
        $kandidat = $basis . '_' . $n . '.pdf';
    }
    return $kandidat;
}

/**
 * Prüft eine hochgeladene Datei aus $_FILES. Liefert null, wenn keine Datei gewählt wurde,
 * sonst die Datei-Infos. Wirft RuntimeException mit verständlicher Meldung bei Problemen.
 */
function pruefe_pdf_upload(?array $datei): ?array
{
    if ($datei === null || ($datei['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null; // Anhang ist freiwillig
    }
    $max = format_bytes(upload_limit_bytes());
    switch ($datei['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            throw new RuntimeException("Die PDF ist zu groß (höchstens $max).");
        case UPLOAD_ERR_PARTIAL:
            throw new RuntimeException('Die PDF wurde nur unvollständig hochgeladen. Bitte erneut versuchen.');
        default:
            throw new RuntimeException('Die PDF konnte nicht hochgeladen werden (Fehler ' . (int)$datei['error'] . ').');
    }
    if (!is_uploaded_file($datei['tmp_name'])) {
        throw new RuntimeException('Ungültiger Upload.');
    }
    if ($datei['size'] > upload_limit_bytes()) {
        throw new RuntimeException("Die PDF ist zu groß (höchstens $max).");
    }
    if ($datei['size'] === 0) {
        throw new RuntimeException('Die Datei ist leer.');
    }
    if (strtolower(pathinfo($datei['name'], PATHINFO_EXTENSION)) !== 'pdf') {
        throw new RuntimeException('Es sind nur PDF-Dateien erlaubt.');
    }
    // Inhalt prüfen, nicht nur die Endung: PDFs beginnen mit "%PDF-"
    $kopf = (string)file_get_contents($datei['tmp_name'], false, null, 0, 5);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($datei['tmp_name']);
    if ($kopf !== '%PDF-' || $mime !== 'application/pdf') {
        throw new RuntimeException('Die Datei ist keine gültige PDF.');
    }
    return $datei;
}

/* ------------------------------------------------------------------ */
/*  Ablauf: Stufen, Abwesenheit, Vertretung                            */
/* ------------------------------------------------------------------ */

function ablauf_liste(array $antrag): array
{
    return explode(',', $antrag['ablauf']);
}

/** Stufe nach der aktuellen, oder null wenn die aktuelle die letzte ist. */
function naechste_stufe(array $antrag): ?string
{
    $liste = ablauf_liste($antrag);
    $pos = array_search($antrag['stufe'], $liste, true);
    return ($pos !== false && isset($liste[$pos + 1])) ? $liste[$pos + 1] : null;
}

function status_text(array $antrag): string
{
    return match ($antrag['status']) {
        'genehmigt' => 'Genehmigt',
        'abgelehnt' => 'Abgelehnt' . ($antrag['stufe'] ? ' (' . STUFE_LABELS[$antrag['stufe']] . ')' : ''),
        default     => 'Wartet auf ' . STUFE_LABELS[$antrag['stufe']],
    };
}

/** CSS-Klasse für das Status-Badge. */
function status_class(array $antrag): string
{
    return $antrag['status'] === 'offen' ? 'wartet-' . $antrag['stufe'] : $antrag['status'];
}

/** Fortschrittsschritte für die Statusanzeige (abhängig vom Weg des Antrags). */
function progress_steps(array $antrag): array
{
    $steps = [['label' => 'Gestellt', 'cls' => 'done']];
    $erreicht = $antrag['status'] === 'genehmigt';
    foreach (ablauf_liste($antrag) as $stufe) {
        if ($erreicht) {
            $cls = 'done';
        } elseif ($stufe === $antrag['stufe']) {
            $cls = $antrag['status'] === 'abgelehnt' ? 'rejected' : 'current';
            $erreicht = null; // alles danach bleibt offen
        } elseif ($erreicht === false) {
            $cls = 'done';    // vor der aktuellen Stufe
        } else {
            $cls = '';
        }
        $steps[] = ['label' => $stufe, 'cls' => $cls];
    }
    return $steps;
}

/** Ist jemand laut abwesend_bis heute abwesend? */
function ist_abwesend(?string $abwesendBis): bool
{
    return $abwesendBis !== null && $abwesendBis >= date('Y-m-d');
}

/** Gibt es mindestens eine anwesende Person mit dieser Rolle? */
function rolle_anwesend(string $rolle): bool
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM users WHERE role = ? AND (abwesend_bis IS NULL OR abwesend_bis < CURDATE())'
    );
    $stmt->execute([$rolle]);
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * Stufen, auf denen ein Benutzer handeln darf: [stufe => in_vertretung].
 * StSL und SL sehen und bearbeiten IMMER auch die Stufe der jeweils anderen Rolle
 * (in Vertretung) – damit nichts liegen bleibt, wenn jemand vergisst, seine
 * Abwesenheit einzutragen. Der Abwesenheitseintrag steuert nur noch Hinweise und
 * wohin die Untis-Benachrichtigung geht.
 */
function bearbeitbare_stufen(array $u): array
{
    if (!isset(STUFE_LABELS[$u['role']])) {
        return []; // Lehrkräfte bearbeiten keine Anträge
    }
    $stufen = [$u['role'] => false];
    foreach (VERTRETUNG as $andereRolle => $vertreter) {
        if ($vertreter === $u['role']) {
            $stufen[$andereRolle] = true;
        }
    }
    return $stufen;
}

/** Rollen, die der Benutzer vertritt UND die gerade wirklich abwesend eingetragen sind. */
function abwesende_vertretene(array $u): array
{
    return array_values(array_filter(array_keys(array_filter(bearbeitbare_stufen($u))),
        fn($rolle) => !rolle_anwesend($rolle)));
}

/**
 * Darf $u diesen Antrag jetzt abzeichnen/ablehnen?
 * Liefert null (nein) oder bool (ja; true = in Vertretung).
 */
function darf_bearbeiten(array $u, array $antrag): ?bool
{
    if ($antrag['status'] !== 'offen' || (int)$antrag['antragsteller_id'] === $u['id']) {
        return null; // niemand zeichnet seinen eigenen Antrag ab
    }
    $stufen = bearbeitbare_stufen($u);
    if (!array_key_exists($antrag['stufe'], $stufen)) {
        return null;
    }
    if ($antrag['stufe'] === 'AL' && (int)$antrag['abteilung_id'] !== (int)$u['abteilung_id']) {
        return null; // nur der AL der eigenen Abteilung
    }
    return $stufen[$antrag['stufe']];
}

/**
 * Wer soll auf dieser Stufe benachrichtigt werden? Anwesende Zuständige;
 * sind alle abwesend, die anwesende Vertretung; gibt es keine, trotzdem die
 * Zuständigen (sie sehen es nach der Rückkehr). Nie der Antragsteller selbst.
 */
function empfaenger_fuer_stufe(string $stufe, array $antrag): array
{
    $suche = function (string $rolle, bool $nurAnwesend) use ($antrag): array {
        $sql = 'SELECT id, display_name, role, untis_user_id, abwesend_bis FROM users WHERE role = ? AND id <> ?';
        $params = [$rolle, $antrag['antragsteller_id']];
        if ($rolle === 'AL') {
            $sql .= ' AND abteilung_id = ?';
            $params[] = $antrag['abteilung_id'];
        }
        if ($nurAnwesend) {
            $sql .= ' AND (abwesend_bis IS NULL OR abwesend_bis < CURDATE())';
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    };

    if ($r = $suche($stufe, true)) {
        return $r;
    }
    if (isset(VERTRETUNG[$stufe]) && ($r = $suche(VERTRETUNG[$stufe], true))) {
        return $r;
    }
    return $suche($stufe, false);
}
