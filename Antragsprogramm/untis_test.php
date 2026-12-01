<?php
/**
 * Verbindungstest für den Untis-Versand – NUR über die Kommandozeile.
 *
 *   PowerShell:
 *     $env:UNTIS_PASSWORD = Read-Host "Passwort"      (Eingabe wird nicht gespeichert)
 *     C:\xampp\php\php.exe C:\xampp\htdocs\Antragsprogramm\untis_test.php            (nur Login/Token/Logout)
 *     C:\xampp\php\php.exe C:\xampp\htdocs\Antragsprogramm\untis_test.php --senden   (Login/Token/Senden/Logout)
 *
 * Gesendet wird ausschließlich an die Test-IDs aus UNTIS_TEST_RECIPIENTS in config.php.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile aufrufbar.');
}
require_once __DIR__ . '/untis.php';

$senden = in_array('--senden', $argv, true);

if ($missing = untis_missing_config()) {
    fwrite(STDERR, "Fehlende Konfiguration: " . implode(', ', $missing)
        . (in_array('password', $missing, true) ? " (Passwort per \$env:UNTIS_PASSWORD setzen)" : '') . "\n");
    exit(1);
}

echo "Host: " . UNTIS_HOST . " | Schule: " . UNTIS_SCHOOL . " | Benutzer: " . UNTIS_USER . "\n";
try {
    if ($senden) {
        // alle in config.php eingetragenen Test-IDs, jede nur einmal
        $ids = array_values(array_unique(array_merge(...array_values(UNTIS_TEST_RECIPIENTS))));
        echo "Login, Token, Testnachricht an IDs " . implode(', ', $ids) . ", Logout ... ";
        $n = untis_messenger()->send(
            '[TEST] Antragsprogramm – Verbindungstest',
            "Dies ist eine Testnachricht des Antragsprogramms.\nGesendet: " . date('d.m.Y H:i'),
            $ids);
        echo "ok ($n Empfänger)\n";
    } else {
        echo "Login, Token, Logout (ohne Senden) ... ";
        untis_messenger()->testConnection();
        echo "ok\n";
        echo "Zum Senden einer Testnachricht mit --senden ausführen.\n";
    }
    exit(0);
} catch (UntisException $e) {
    echo "FEHLER\n   " . $e->getMessage() . "\n";
    exit(1);
}
