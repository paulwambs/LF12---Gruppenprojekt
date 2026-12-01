<?php
// Deutsche Zeit für alle Datums-/Uhrzeitangaben (PDF-Namen, Abwesenheiten, Anzeigen).
// Die php.ini hat keine Zeitzone gesetzt, PHP würde sonst mit UTC rechnen (1 Stunde daneben).
date_default_timezone_set('Europe/Berlin');

// Vorlage: als config.php kopieren und Werte eintragen. config.php wird NICHT eingecheckt.
// Zentrale Konfiguration (XAMPP-Standard: root ohne Passwort)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'antragsprogramm');
define('DB_USER', 'root');
define('DB_PASS', '');

// Adresse der Anwendung (erscheint als Link in den Untis-Mitteilungen)
define('APP_URL', 'http://localhost/antragsprogramm/');  // Adresse im Schulnetz eintragen

// PDF-Anhänge: Ablageordner (per .htaccess für den Browser gesperrt) und Höchstgröße.
// Die tatsächliche Grenze ist zusätzlich durch upload_max_filesize/post_max_size in der php.ini begrenzt.
define('UPLOAD_DIR', __DIR__ . '/uploads');
define('UPLOAD_MAX_BYTES', 10 * 1024 * 1024);  // 10 MB

// ------------------------------------------------------------------
// WebUntis-Benachrichtigungen (ein technischer Zugang für die ganze Anwendung)
// Werte selbst eintragen. Diese Datei nicht weitergeben!
// ------------------------------------------------------------------

// Hauptschalter: false = es wird nichts an Untis gesendet
define('UNTIS_ENABLED', false);

// Testmodus: Mitteilungen gehen NICHT an die eigentlichen Empfänger, sondern nur an
// diese WebUntis-User-IDs (laut Leitfaden zum Testen nur 37 und/oder 136).
// Leere Liste = in diesem Schritt wird im Testmodus nichts gesendet.
// Erst nach Freigabe UNTIS_TEST_MODE auf false setzen.
define('UNTIS_TEST_MODE', true);
define('UNTIS_TEST_RECIPIENTS', [
    'erstellt'       => [37],   // neuer Antrag (an die erste Stufe)
    'weitergeleitet' => [136],  // nach dem Abzeichnen an StSL/SL (auch in Vertretung)
    'ergebnis'       => [],     // genehmigt/abgelehnt an den Antragsteller: im Test aus
    'alarm'          => [136],  // Sicherheitswarnung (Angriff auf Root-Admin): im Test an 136 statt 36
]);

// Empfänger der Sicherheitswarnung, wenn jemand den Root-Admin löschen/ändern will (Echtbetrieb)
define('UNTIS_ALARM_IDS', [36]);

define('UNTIS_HOST',           '');  // z.B. meineschule.webuntis.com (ohne https://)
define('UNTIS_SCHOOL',         '');  // Schulname für den Login (schoolname-Cookie wird daraus berechnet)
define('UNTIS_TENANT_ID',      '');  // Mandanten-ID der Schule
define('UNTIS_SCHOOL_YEAR_ID', '');  // ändert sich jährlich!
define('UNTIS_USER',           '');  // lokaler WebUntis-Benutzer
define('UNTIS_CLIENT',         'Antragsprogramm'); // frei wählbar, erscheint in Server-Logs

// Passwort NUR über Umgebungsvariable UNTIS_PASSWORD (siehe README), nie hier eintragen.
define('UNTIS_PASSWORD', getenv('UNTIS_PASSWORD') ?: ($_SERVER['UNTIS_PASSWORD'] ?? ''));

// Basis-Adresse und Pfade der (teils internen) WebUntis-API – zentral, falls Untis sie ändert
define('UNTIS_BASE_URL',     'https://' . UNTIS_HOST);
define('UNTIS_PATH_JSONRPC', '/WebUntis/jsonrpc.do');
define('UNTIS_PATH_TOKEN',   '/WebUntis/api/token/new');
define('UNTIS_PATH_SEND',    '/WebUntis/api/rest/view/v2/messages/users');

// Zertifikatsbündel für HTTPS (in XAMPP ist curl.cainfo nicht gesetzt)
define('UNTIS_CA_BUNDLE', 'C:/xampp/apache/bin/curl-ca-bundle.crt');
