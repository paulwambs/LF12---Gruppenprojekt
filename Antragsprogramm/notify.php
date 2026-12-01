<?php
/**
 * Benachrichtigungen im Genehmigungsablauf über WebUntis-Mitteilungen.
 *
 *   erstellt       -> Zuständige der ersten Stufe des Antrags
 *   weitergeleitet -> Zuständige der nächsten Stufe (nach dem Abzeichnen)
 *   genehmigt      -> Antragsteller
 *   abgelehnt      -> Antragsteller
 *
 * Sind die Zuständigen einer Stufe abwesend, geht die Nachricht an die
 * Vertretung (StSL <-> SL), siehe empfaenger_fuer_stufe() in db.php.
 *
 * Ein Fehler beim Senden blockiert den Antrag nie: er wird im Protokoll
 * (Tabelle benachrichtigung) festgehalten und als Hinweis zurückgegeben.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/untis.php';

/**
 * Sendet die passende Benachrichtigung zu einem Ablaufschritt.
 * Liefert null bei Erfolg/deaktiviert, sonst einen Hinweistext für die Oberfläche.
 */
function notify_workflow(int $antragId, string $event, string $kommentar = ''): ?string
{
    if (!UNTIS_ENABLED) {
        return null;
    }
    $pdo = db();

    $stmt = $pdo->prepare(
        'SELECT a.*, u.display_name AS antragsteller_name
         FROM antraege a JOIN users u ON u.id = a.antragsteller_id WHERE a.id = ?'
    );
    $stmt->execute([$antragId]);
    $a = $stmt->fetch();
    if (!$a) {
        return null;
    }

    // Empfänger und Text je Schritt
    $nr = $a['antragsnummer'];
    $vertretungsHinweis = '';
    switch ($event) {
        case 'erstellt':
        case 'weitergeleitet':
            $empfaenger = empfaenger_fuer_stufe($a['stufe'], $a);
            $istLetzte  = naechste_stufe($a) === null;
            $tun        = stufen_aktion($a['stufe'], $istLetzte)['nomen']; // Abzeichnung / Kenntnisnahme / Genehmigung
            $subject    = "Antrag $nr wartet auf Ihre $tun";
            $intro      = ($event === 'erstellt' ? 'ein neuer Antrag' : 'ein Antrag wurde weitergeleitet und')
                        . " wartet auf Ihre $tun als " . STUFE_LABELS[$a['stufe']] . '.';
            // Empfänger einer anderen Rolle = Vertretung
            if ($empfaenger && $empfaenger[0]['role'] !== $a['stufe']) {
                $vertretungsHinweis = 'Die ' . STUFE_LABELS[$a['stufe']] . ' ist abwesend – Sie bearbeiten den Antrag in Vertretung.' . "\n";
            }
            $testSchluessel = $event;
            break;
        case 'genehmigt':
        case 'abgelehnt':
            $stmt = $pdo->prepare('SELECT id, display_name, untis_user_id FROM users WHERE id = ?');
            $stmt->execute([$a['antragsteller_id']]);
            $empfaenger = $stmt->fetchAll();
            $subject = "Ihr Antrag $nr wurde $event";
            $intro   = "Ihr Antrag wurde $event.";
            $testSchluessel = 'ergebnis';
            break;
        default:
            return null;
    }
    $namen = implode(', ', array_column($empfaenger, 'display_name')) ?: '(niemand)';

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM antrag_anhang WHERE antrag_id = ?');
    $stmt->execute([$antragId]);
    $hatPdf = (int)$stmt->fetchColumn() > 0;

    $content = "Guten Tag,\n\n$intro\n$vertretungsHinweis\n"
        . "Antrag: $nr\n"
        . 'Antragsteller: ' . $a['antragsteller_name'] . "\n"
        . 'Anlass: ' . (ANLASS_LABELS[$a['anlass']] ?? $a['anlass']) . "\n"
        . (($z = zeitraum_text(antrag_zeitraum($a))) !== '–' ? "Zeitraum: $z\n" : '')
        . ($kommentar !== '' ? "Kommentar: $kommentar\n" : '')
        . ($hatPdf ? "Anhang: PDF (in den Details abrufbar)\n" : '')
        . "\nDetails: " . APP_URL . 'antrag.php?id=' . $antragId . "\n\n"
        . 'Diese Nachricht wurde automatisch vom Antragsprogramm versendet.';

    // Empfänger-IDs bestimmen
    if (UNTIS_TEST_MODE) {
        $ids = UNTIS_TEST_RECIPIENTS[$testSchluessel] ?? [];
        if (!$ids) {
            notify_log($antragId, $event, $namen, [], 'uebersprungen', 'Testmodus: für diesen Schritt ist keine Test-ID eingetragen');
            return null; // gewollt, kein Hinweis an der Oberfläche
        }
        $subject = '[TEST] ' . $subject;
        $content = "*** TESTMODUS – eigentliche Empfänger: $namen ***\n\n" . $content;
    } else {
        $ids = array_values(array_filter(array_map(
            fn($r) => $r['untis_user_id'] !== null ? (int)$r['untis_user_id'] : null, $empfaenger)));
        if (!$ids) {
            notify_log($antragId, $event, $namen, [], 'uebersprungen', 'Kein Empfänger mit WebUntis-User-ID hinterlegt');
            return "Untis-Benachrichtigung nicht gesendet: für $namen ist keine WebUntis-User-ID hinterlegt.";
        }
    }

    try {
        $count = untis_send_message($subject, $content, $ids);
        notify_log($antragId, $event, $namen, $ids, 'gesendet', "$count Empfänger");
        return null;
    } catch (Throwable $e) {
        // Meldungen aus untis.php enthalten keine Passwörter/Session-IDs/Token
        $msg = $e instanceof UntisException ? $e->getMessage() : 'Interner Fehler beim Senden';
        notify_log($antragId, $event, $namen, $ids, 'fehler', $msg);
        error_log("[Antragsprogramm] Untis-Benachrichtigung zu Antrag $nr fehlgeschlagen: $msg");
        return "Untis-Benachrichtigung konnte nicht gesendet werden: $msg";
    }
}

function notify_log(int $antragId, string $event, string $namen, array $ids, string $status, string $meldung): void
{
    db()->prepare(
        'INSERT INTO benachrichtigung (antrag_id, anlass, empfaenger, untis_ids, testmodus, status, meldung)
         VALUES (?,?,?,?,?,?,?)'
    )->execute([
        $antragId, $event, mb_substr($namen, 0, 255),
        $ids ? implode(',', $ids) : null,
        UNTIS_TEST_MODE ? 1 : 0, $status, mb_substr($meldung, 0, 500),
    ]);
}

/**
 * Sicherheitswarnung sofort per Untis-Mitteilung senden (z. B. Versuch, den Root-Admin
 * zu löschen oder zu ändern). Echtbetrieb: an UNTIS_ALARM_IDS, Testmodus: an die
 * Test-ID für "alarm". Wirft nie – liefert eine kurze Statusmeldung fürs Protokoll.
 */
function sende_alarm(string $betreff, string $text): string
{
    if (!UNTIS_ENABLED) {
        return 'Warnung nicht gesendet (Untis-Versand ist ausgeschaltet)';
    }
    $ids = UNTIS_TEST_MODE ? (UNTIS_TEST_RECIPIENTS['alarm'] ?? []) : UNTIS_ALARM_IDS;
    if (!$ids) {
        return 'Warnung nicht gesendet (kein Empfänger eingetragen)';
    }
    if (UNTIS_TEST_MODE) {
        $betreff = '[TEST] ' . $betreff;
        $text = '*** TESTMODUS – eigentlicher Empfänger: ID ' . implode(', ', UNTIS_ALARM_IDS) . " ***\n\n" . $text;
    }
    try {
        untis_send_message($betreff, $text, $ids);
        return 'Warnung gesendet an ID ' . implode(', ', $ids);
    } catch (Throwable $e) {
        $msg = $e instanceof UntisException ? $e->getMessage() : 'Interner Fehler';
        error_log("[Antragsprogramm] Sicherheitswarnung konnte nicht gesendet werden: $msg");
        return 'Warnung konnte nicht gesendet werden: ' . $msg;
    }
}
