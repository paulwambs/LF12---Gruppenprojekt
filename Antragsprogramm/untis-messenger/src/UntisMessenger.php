<?php
/**
 * UntisMessenger – WebUntis-Mitteilungen per API versenden (PHP 8.1+, ext-curl).
 *
 * Ablauf nach dem Implementierungsleitfaden der Schule, 4 HTTP-Aufrufe:
 *   1. Login (JSON-RPC)  2. JWT holen  3. Nachricht senden  4. Logout (immer)
 *
 * ACHTUNG: Schritt 2 und 3 nutzen die interne, nicht dokumentierte REST-API der
 * WebUntis-Weboberfläche. Sie kann sich mit jedem WebUntis-Update ändern.
 * Pfade sind deshalb über die Konfiguration ('paths') änderbar.
 *
 * Sicherheit: Passwort, sessionId und JWT tauchen nie in Fehlermeldungen auf.
 *
 * Beispiel:
 *   $untis = new UntisMessenger([
 *       'host' => 'meineschule.webuntis.com', 'school' => 'meineschule',
 *       'tenantId' => '123', 'schoolYearId' => '44',
 *       'user' => 'API_User', 'password' => getenv('UNTIS_PASSWORD'), 'client' => 'MeinProjekt',
 *   ]);
 *   $anzahl = $untis->send('Betreff', "Text", [136]);
 */

class UntisException extends RuntimeException {}

final class UntisMessenger
{
    /** Pflichtangaben in der Konfiguration */
    private const REQUIRED = ['host', 'school', 'tenantId', 'schoolYearId', 'user', 'password', 'client'];

    private const DEFAULTS = [
        'baseUrl'        => null,   // Standard: "https://" . host (nur für Tests ändern)
        'caBundle'       => null,   // Pfad zu CA-Zertifikaten; null = automatisch (XAMPP-Bündel, falls vorhanden)
        'paths'          => [
            'jsonrpc' => '/WebUntis/jsonrpc.do',
            'token'   => '/WebUntis/api/token/new',
            'send'    => '/WebUntis/api/rest/view/v2/messages/users',
        ],
        'minInterval'    => 1.2,    // Sekunden zwischen zwei Sendeaufrufen (Leitfaden: mind. 1 s)
        'rateLimitFile'  => null,   // Datei für die Sendepause; null = Temp-Verzeichnis
        'retryDelays'    => [2, 5], // Pausen für neue Versuche, wenn die Verbindung VOR dem Senden abbrach
        'connectTimeout' => 5,
        'timeout'        => 20,
    ];

    /** Typisches CA-Bündel unter XAMPP für Windows (dort ist curl.cainfo oft nicht gesetzt) */
    private const XAMPP_CA_BUNDLE = 'C:/xampp/apache/bin/curl-ca-bundle.crt';

    private array $cfg;
    /** @var \CurlHandle|null eine Verbindung für alle Schritte (wie im Browser) */
    private $ch = null;

    public function __construct(array $config)
    {
        $this->cfg = array_replace(self::DEFAULTS, $config);
        $this->cfg['paths'] = array_replace(self::DEFAULTS['paths'], $config['paths'] ?? []);
        if (!extension_loaded('curl')) {
            throw new UntisException('Die PHP-Erweiterung curl ist nicht aktiviert');
        }
    }

    /** Namen fehlender Pflichtangaben (leer = Konfiguration vollständig). */
    public function missingConfig(): array
    {
        return array_values(array_filter(self::REQUIRED,
            fn($k) => trim((string)($this->cfg[$k] ?? '')) === ''));
    }

    /**
     * Sendet eine Mitteilung: Login, Token, Senden, Logout (Logout immer).
     *
     * @param int[] $recipientUserIds WebUntis-User-IDs der Empfänger
     * @param array $options requestConfirmation (bool, Standard false), forbidReply (bool, Standard true)
     * @return int Anzahl der Empfänger laut Server
     * @throws UntisException bei jedem Fehler (Meldung ohne Zugangsdaten)
     */
    public function send(string $subject, string $content, array $recipientUserIds, array $options = []): int
    {
        $this->assertConfigured();
        $ids = array_values(array_map('intval', $recipientUserIds));
        if (!$ids) {
            throw new UntisException('Keine Empfänger angegeben');
        }
        if (trim($subject) === '') {
            throw new UntisException('Betreff fehlt');
        }

        $sid = null;
        try {
            $sid = $this->login();
            $jwt = $this->token($sid);
            $this->rateLimit();
            $count = $this->postMessage($sid, $jwt, $subject, $content, $ids, $options);
            if ($count !== count($ids)) {
                throw new UntisException("Server meldet $count statt " . count($ids) . ' Empfänger');
            }
            return $count;
        } finally {
            if ($sid !== null) {
                $this->logout($sid);
            }
        }
    }

    /**
     * Prüft die Zugangsdaten ohne etwas zu senden: Login, Token, Logout.
     * @throws UntisException wenn ein Schritt fehlschlägt
     */
    public function testConnection(): void
    {
        $this->assertConfigured();
        $sid = null;
        try {
            $sid = $this->login();
            $this->token($sid);
        } finally {
            if ($sid !== null) {
                $this->logout($sid);
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Die 4 Schritte                                                     */
    /* ------------------------------------------------------------------ */

    /** Schritt 1: Login per JSON-RPC, liefert die sessionId. */
    private function login(): string
    {
        $payload = json_encode([
            'id' => '1', 'method' => 'authenticate', 'jsonrpc' => '2.0',
            'params' => ['user' => $this->cfg['user'], 'password' => $this->cfg['password'], 'client' => $this->cfg['client']],
        ], JSON_UNESCAPED_UNICODE);

        [$status, $text] = $this->http('POST', $this->jsonrpcPath(),
            ['Content-Type: application/json', 'Accept: application/json'], $payload);

        if ($status !== 200) {
            throw new UntisException("Login fehlgeschlagen: HTTP $status");
        }
        $json = json_decode($text, true);
        // Fehler kommen ebenfalls mit HTTP 200, daher auf "error" prüfen
        if (isset($json['error'])) {
            $code = $json['error']['code'] ?? '?';
            $hint = [-8504 => 'Benutzername oder Passwort falsch', -8500 => 'Schulname falsch'][$code] ?? '';
            throw new UntisException("Login fehlgeschlagen: Fehler $code" . ($hint ? " ($hint)" : ''));
        }
        $sid = $json['result']['sessionId'] ?? '';
        if ($sid === '') {
            throw new UntisException('Login fehlgeschlagen: keine sessionId in der Antwort');
        }
        return $sid;
    }

    /** Schritt 2: JWT holen (15 Minuten gültig). */
    private function token(string $sid): string
    {
        [$status, $text] = $this->http('GET', $this->cfg['paths']['token'], [$this->cookie($sid)]);
        $jwt = trim($text);
        if ($status !== 200 || !str_starts_with($jwt, 'eyJ')) {
            throw new UntisException("Kein Token erhalten (HTTP $status) – Session nicht erkannt, Cookie prüfen");
        }
        return $jwt;
    }

    /** Schritt 3: Nachricht als multipart/form-data senden. Liefert numberOfRecipients. */
    private function postMessage(string $sid, string $jwt, string $subject, string $content, array $ids, array $options): int
    {
        $request = json_encode([
            'subject'             => $subject,
            'content'             => $content,
            'requestConfirmation' => (bool)($options['requestConfirmation'] ?? false),
            'recipientUserIds'    => $ids,
            'oneDriveAttachments' => [],
            'forbidReply'         => (bool)($options['forbidReply'] ?? true),
        ], JSON_UNESCAPED_UNICODE);

        // Teil "request" als Datei "blob" mit Content-Type application/json.
        // Den Content-Type des Requests setzt cURL selbst (inkl. passender Boundary).
        $body = ['request' => new CURLStringFile($request, 'blob', 'application/json')];

        [$status, $text] = $this->http('POST', $this->cfg['paths']['send'], [
            'Authorization: Bearer ' . $jwt,
            $this->cookie($sid),
            'tenant-id: ' . $this->cfg['tenantId'],
            'x-webuntis-api-school-year-id: ' . $this->cfg['schoolYearId'],
            'Accept: application/json',
            'Expect:', // kein "100-continue"-Zwischenschritt
        ], $body);

        if ($status === 401) {
            throw new UntisException('Senden fehlgeschlagen: HTTP 401 (Token abgelaufen oder ungültig)');
        }
        if ($status === 403) {
            throw new UntisException('Senden fehlgeschlagen: HTTP 403 (Benutzer darf vermutlich keine Mitteilungen senden)');
        }
        if ($status !== 200) {
            throw new UntisException("Senden fehlgeschlagen: HTTP $status – " . self::snippet($text));
        }
        $json = json_decode($text, true);
        if (!is_array($json) || !isset($json['numberOfRecipients'])) {
            throw new UntisException('Senden: unerwartete Antwort – ' . self::snippet($text));
        }
        return (int)$json['numberOfRecipients'];
    }

    /** Schritt 4: Logout. Fehler werden ignoriert (die Session läuft ohnehin ab). */
    private function logout(string $sid): void
    {
        try {
            $this->http('POST', $this->jsonrpcPath(),
                ['Content-Type: application/json', 'Cookie: JSESSIONID=' . $sid],
                json_encode(['id' => '2', 'method' => 'logout', 'params' => new stdClass(), 'jsonrpc' => '2.0']));
        } catch (Throwable) {
            // bewusst ignoriert
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Hilfsfunktionen                                                    */
    /* ------------------------------------------------------------------ */

    private function assertConfigured(): void
    {
        if ($missing = $this->missingConfig()) {
            throw new UntisException('Untis-Konfiguration unvollständig: ' . implode(', ', $missing));
        }
    }

    private function jsonrpcPath(): string
    {
        return $this->cfg['paths']['jsonrpc'] . '?school=' . rawurlencode($this->cfg['school']);
    }

    /** Cookie-Header für Schritt 2 und 3 (JSESSIONID ohne, die anderen mit Anführungszeichen). */
    private function cookie(string $sid): string
    {
        return 'Cookie: JSESSIONID=' . $sid
            . '; schoolname="_' . base64_encode($this->cfg['school']) . '"'
            . '; Tenant-Id="' . $this->cfg['tenantId'] . '"';
    }

    /**
     * HTTP-Aufruf über eine wiederverwendete Verbindung. Liefert [HTTP-Status, Antworttext].
     * WebUntis trennt bei zu vielen neuen Verbindungen in kurzer Zeit ("Connection was reset").
     *
     * Wurde die Verbindung getrennt, BEVOR die Anfrage gesendet war, wird mit Pause neu
     * versucht. Das ist auch beim Senden sicher: Untis hat die Anfrage nie erhalten.
     */
    private function http(string $method, string $path, array $headers = [], $body = null): array
    {
        $pausen = $this->cfg['retryDelays'];
        for ($versuch = 0; ; $versuch++) {
            if ($this->ch === null) {
                $this->ch = curl_init();
            } else {
                curl_reset($this->ch); // setzt nur Optionen zurück, die Verbindung bleibt offen
            }
            $opts = [
                CURLOPT_URL            => ($this->cfg['baseUrl'] ?? 'https://' . $this->cfg['host']) . $path,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_CONNECTTIMEOUT => $this->cfg['connectTimeout'],
                CURLOPT_TIMEOUT        => $this->cfg['timeout'],
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ];
            if ($ca = $this->caBundle()) {
                $opts[CURLOPT_CAINFO] = $ca;
            }
            if ($body !== null) {
                $opts[CURLOPT_POSTFIELDS] = $body;
            }
            curl_setopt_array($this->ch, $opts);
            $response = curl_exec($this->ch);
            if ($response !== false) {
                return [(int)curl_getinfo($this->ch, CURLINFO_RESPONSE_CODE), (string)$response];
            }

            $err = curl_error($this->ch);
            $nichtsGesendet = (int)curl_getinfo($this->ch, CURLINFO_REQUEST_SIZE) === 0;
            if ($nichtsGesendet && isset($pausen[$versuch])) {
                sleep((int)$pausen[$versuch]);
                continue;
            }
            $hinweis = $nichtsGesendet
                ? ' – der Server hat die Verbindung abgewiesen (vermutlich zu viele Verbindungen in kurzer Zeit, später erneut versuchen)'
                : '';
            // nur der Pfad ohne Query, keine Header (Cookies/Token)
            throw new UntisException('Verbindung zu WebUntis fehlgeschlagen (' . strtok($path, '?') . "): $err$hinweis");
        }
    }

    private function caBundle(): ?string
    {
        if ($this->cfg['caBundle'] !== null) {
            return $this->cfg['caBundle'];
        }
        // Nur wenn PHP selbst kein Bündel kennt, das XAMPP-Bündel nehmen
        if (ini_get('curl.cainfo') === '' || ini_get('curl.cainfo') === false) {
            return is_file(self::XAMPP_CA_BUNDLE) ? self::XAMPP_CA_BUNDLE : null;
        }
        return null;
    }

    /**
     * Mindestabstand zwischen zwei Sendeaufrufen, auch über mehrere gleichzeitige
     * Aufrufe/Projekte auf demselben Rechner hinweg (Datei-Sperre).
     */
    private function rateLimit(): void
    {
        $min = (float)$this->cfg['minInterval'];
        $file = $this->cfg['rateLimitFile'] ?? sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'untis_messenger_last_send';
        $fh = @fopen($file, 'c+');
        if (!$fh) {
            usleep((int)($min * 1_000_000));
            return;
        }
        flock($fh, LOCK_EX);
        $wait = (float)stream_get_contents($fh) + $min - microtime(true);
        if ($wait > 0) {
            usleep((int)ceil($wait * 1_000_000));
        }
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, (string)microtime(true));
        flock($fh, LOCK_UN);
        fclose($fh);
    }

    /** Kürzt Server-Antworten für Fehlermeldungen (keine riesigen HTML-Seiten). */
    private static function snippet(string $text): string
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
        return mb_strlen($text) > 200 ? mb_substr($text, 0, 200) . '…' : $text;
    }
}
