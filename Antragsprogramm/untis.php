<?php
/**
 * Anbindung des Antragsprogramms an die Bibliothek untis-messenger/.
 * Die eigentliche Logik (Login, Token, Senden, Logout) steckt in
 * untis-messenger/src/UntisMessenger.php – hier werden nur die Werte
 * aus config.php übergeben.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/untis-messenger/src/UntisMessenger.php';

/** Eine Instanz pro Seitenaufruf (die HTTPS-Verbindung wird darin wiederverwendet). */
function untis_messenger(): UntisMessenger
{
    static $messenger = null;
    return $messenger ??= new UntisMessenger([
        'host'         => UNTIS_HOST,
        'school'       => UNTIS_SCHOOL,
        'tenantId'     => UNTIS_TENANT_ID,
        'schoolYearId' => UNTIS_SCHOOL_YEAR_ID,
        'user'         => UNTIS_USER,
        'password'     => UNTIS_PASSWORD,
        'client'       => UNTIS_CLIENT,
        'baseUrl'      => UNTIS_BASE_URL,
        'caBundle'     => is_file(UNTIS_CA_BUNDLE) ? UNTIS_CA_BUNDLE : null,
        'paths'        => [
            'jsonrpc' => UNTIS_PATH_JSONRPC,
            'token'   => UNTIS_PATH_TOKEN,
            'send'    => UNTIS_PATH_SEND,
        ],
    ]);
}

/** Fehlende Zugangswerte (Namen wie in der Bibliothek). */
function untis_missing_config(): array
{
    return untis_messenger()->missingConfig();
}

/**
 * Kompletter Programmlauf: Login, Token, Senden, Logout (immer).
 * Liefert die Anzahl der Empfänger laut Server, wirft UntisException bei Fehlern.
 */
function untis_send_message(string $subject, string $content, array $recipientIds): int
{
    return untis_messenger()->send($subject, $content, $recipientIds);
}
