<?php
/**
 * Verbindungstest für UntisMessenger – NUR über die Kommandozeile.
 *
 * Alle Werte kommen aus Umgebungsvariablen, nichts steht in der Datei.
 * PowerShell:
 *   $env:UNTIS_HOST = "meineschule.webuntis.com"; $env:UNTIS_SCHOOL = "meineschule"
 *   $env:UNTIS_TENANT_ID = "123"; $env:UNTIS_SCHOOL_YEAR_ID = "44"; $env:UNTIS_USER = "API_User"
 *   $env:UNTIS_PASSWORD = Read-Host "Untis-Passwort"
 *   php examples\test_verbindung.php                  # nur Login, Token, Logout
 *   php examples\test_verbindung.php --senden 136     # + Testnachricht an User-ID 136
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile aufrufbar.');
}
require_once __DIR__ . '/../src/UntisMessenger.php';

$untis = new UntisMessenger([
    'host'         => getenv('UNTIS_HOST') ?: '',
    'school'       => getenv('UNTIS_SCHOOL') ?: '',
    'tenantId'     => getenv('UNTIS_TENANT_ID') ?: '',
    'schoolYearId' => getenv('UNTIS_SCHOOL_YEAR_ID') ?: '',
    'user'         => getenv('UNTIS_USER') ?: '',
    'password'     => getenv('UNTIS_PASSWORD') ?: '',
    'client'       => getenv('UNTIS_CLIENT') ?: 'UntisMessenger-Test',
    // nur für Tests gegen einen lokalen Nachbau:
    'baseUrl'      => getenv('UNTIS_BASE_URL') ?: null,
]);

if ($missing = $untis->missingConfig()) {
    fwrite(STDERR, 'Fehlende Umgebungsvariablen für: ' . implode(', ', $missing) . "\n");
    exit(1);
}

$i = array_search('--senden', $argv, true);
$ids = $i !== false ? array_map('intval', array_slice($argv, $i + 1)) : [];

try {
    echo 'Verbindungstest (Login, Token, Logout) ... ';
    $untis->testConnection();
    echo "ok\n";
    if ($ids) {
        echo 'Testnachricht an ' . implode(', ', $ids) . ' ... ';
        $n = $untis->send('[TEST] UntisMessenger', "Testnachricht.\nGesendet: " . date('d.m.Y H:i'), $ids);
        echo "ok ($n Empfänger)\n";
    }
    exit(0);
} catch (UntisException $e) {
    echo "FEHLER\n   " . $e->getMessage() . "\n";
    exit(1);
}
