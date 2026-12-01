<?php
/**
 * PDF-Anhang eines Antrags ausliefern – nur mit Rechteprüfung.
 *   anhang.php?id=5            -> im Browser ansehen
 *   anhang.php?id=5&download=1 -> herunterladen
 * Der Ordner uploads/ selbst ist per .htaccess für den Browser gesperrt.
 */
require_once __DIR__ . '/db.php';
$u = require_login();

$stmt = db()->prepare(
    'SELECT h.dateiname, h.groesse, a.antragsteller_id
     FROM antrag_anhang h JOIN antraege a ON a.id = h.antrag_id
     WHERE h.id = ?'
);
$stmt->execute([(int)($_GET['id'] ?? 0)]);
$anhang = $stmt->fetch();

if (!$anhang) {
    http_response_code(404);
    exit('Anhang nicht gefunden.');
}
// Gleiche Regel wie bei den Antragsdetails: Antragsteller selbst und Leitungen
if (!darf_antrag_sehen($u, $anhang)) {
    http_response_code(403);
    exit('Kein Zugriff auf diesen Anhang.');
}

// basename(): Pfad kann nie aus dem Upload-Ordner herausführen
$name = basename($anhang['dateiname']);
$pfad = UPLOAD_DIR . '/' . $name;
if (!is_file($pfad)) {
    http_response_code(404);
    exit('Die Datei ist nicht mehr vorhanden.');
}

session_write_close(); // Session nicht blockieren, während die Datei übertragen wird
while (ob_get_level() > 0) {
    ob_end_clean();
}
$art = isset($_GET['download']) ? 'attachment' : 'inline';
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($pfad));
header("Content-Disposition: $art; filename=\"$name\"");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($pfad);
