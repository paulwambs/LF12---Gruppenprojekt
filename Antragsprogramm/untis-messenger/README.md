# UntisMessenger

Kleine PHP-Bibliothek, um **WebUntis-Mitteilungen per API** zu versenden.
Die Nachrichten erscheinen bei den Empfängern in WebUntis und in der App Untis Mobile.

Umgesetzt nach dem Implementierungsleitfaden auf OSS, mit 4 HTTP-Aufrufen pro Sendung:
**Login → Token holen → Senden → Logout** (der Logout läuft immer, auch nach Fehlern).

> **Achtung:** Schritt 2 und 3 nutzen die **interne, nicht dokumentierte** REST-API der
> WebUntis-Weboberfläche. Sie kann sich mit jedem WebUntis-Update ändern. Die Pfade lassen
> sich deshalb über die Konfiguration (`paths`) anpassen, ohne den Code zu ändern.

## Voraussetzungen
- PHP **8.1** oder neuer mit den Erweiterungen `curl`, `json` und `mbstring` (bei XAMPP alle aktiv)
- Ein **lokaler WebUntis-Benutzer** ohne Office-365-/SSO-Anmeldung und ohne Zwei-Faktor-Anmeldung,
  der Mitteilungen senden darf (in der Weboberfläche unter *Mitteilungen → neue Nachricht* prüfbar)

## Einbinden

**Variante 1: Ordner kopieren** (am einfachsten)

```php
require_once __DIR__ . '/untis-messenger/src/UntisMessenger.php';
```

**Variante 2: Composer** (wenn der Ordner ein eigenes Git-Repo ist)

Im `composer.json` des anderen Projekts:
```json
{
    "repositories": [{ "type": "vcs", "url": "https://github.com/<konto>/untis-messenger" }],
    "require": { "schule/untis-messenger": "dev-main" }
}
```
Den Paketnamen `schule/untis-messenger` in `composer.json` bei Bedarf anpassen.
Danach `composer install`; die Klasse wird über `vendor/autoload.php` geladen.

## Verwenden

```php
$untis = new UntisMessenger([
    'host'         => 'meineschule.webuntis.com',   // Server der Schule, ohne https://
    'school'       => 'meineschule',                // Schulname für den Login
    'tenantId'     => '123',                        // Mandanten-ID der Schule
    'schoolYearId' => '44',                         // Schuljahr – ändert sich jährlich!
    'user'         => 'API_User',
    'password'     => getenv('UNTIS_PASSWORD'),     // nie im Code speichern
    'client'       => 'MeinProjekt',                // frei wählbar, erscheint in Server-Logs
]);

try {
    $anzahl = $untis->send('Raumänderung', "Morgen in Raum 204.", [136]);
} catch (UntisException $e) {
    // Meldung enthält nie Passwort, Session-ID oder Token
    error_log($e->getMessage());
}
```

| Methode | Zweck |
|---|---|
| `send($betreff, $text, $userIds, $optionen = [])` | Sendet eine Mitteilung, liefert die Anzahl der Empfänger. Optionen: `requestConfirmation` (Standard `false`), `forbidReply` (Standard `true`) |
| `testConnection()` | Prüft Login und Token ohne zu senden |
| `missingConfig()` | Liste fehlender Pflichtangaben (leer = vollständig) |

Empfänger werden über ihre **WebUntis-User-ID** angegeben, nicht über Namen oder E-Mail.
Der Schul-Cookie (`"_" + Base64(school)`) wird automatisch berechnet.

### Optionale Einstellungen

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `paths` | Pfade aus dem Leitfaden | `jsonrpc`, `token`, `send` – anpassen, falls Untis sie ändert |
| `caBundle` | automatisch | Pfad zu CA-Zertifikaten. Ohne Angabe wird unter XAMPP `C:/xampp/apache/bin/curl-ca-bundle.crt` genutzt, falls PHP selbst keins kennt |
| `minInterval` | `1.2` | Sekunden zwischen zwei Sendungen (Leitfaden: mindestens 1 s), gilt rechnerweit |
| `rateLimitFile` | Temp-Verzeichnis | Datei, über die die Pause zwischen Sendungen abgestimmt wird |
| `retryDelays` | `[2, 5]` | Pausen für neue Versuche, wenn die Verbindung **vor** dem Senden getrennt wurde |
| `connectTimeout` / `timeout` | `5` / `20` | Zeitlimits in Sekunden |
| `baseUrl` | `https://` + host | nur für Tests gegen einen lokalen Nachbau |

## Was die Bibliothek für dich erledigt
- **Eine HTTPS-Verbindung für alle 4 Schritte.** WebUntis trennt bei zu vielen neuen Verbindungen
  in kurzer Zeit („Connection was reset“).
- **Neue Versuche nur, wenn nichts gesendet wurde.** Bricht die Verbindung schon beim Aufbau ab,
  wird mit Pause neu versucht. Eine Nachricht kann dadurch nicht doppelt ankommen.
- **Pause zwischen Sendungen** (mind. 1 s), auch über mehrere Projekte auf demselben Rechner.
- **Fehler bei HTTP 200 erkennen:** Der Login meldet Fehler im JSON (`-8504` Passwort falsch,
  `-8500` Schulname falsch).
- **Multipart richtig senden:** Teil `request`, Dateiname `blob`, Content-Type `application/json`.
- **Keine Geheimnisse in Fehlermeldungen.**

## Verbindung testen

```powershell
$env:UNTIS_HOST = "meineschule.webuntis.com"
$env:UNTIS_SCHOOL = "meineschule"
$env:UNTIS_TENANT_ID = "123"
$env:UNTIS_SCHOOL_YEAR_ID = "44"
$env:UNTIS_USER = "API_User"
$env:UNTIS_PASSWORD = Read-Host "Untis-Passwort"
php examples\test_verbindung.php                 # nur Login, Token, Logout
php examples\test_verbindung.php --senden 136    # zusätzlich Testnachricht an User-ID 136
```

Bitte **nicht mehrmals schnell hintereinander** starten – sonst sperrt WebUntis die Verbindung
für eine Weile.

## Häufige Fehler
## Viele können ignoriert werden (Copy Paste)
| Meldung | Ursache |
|---|---|
| `Fehler -8504` | Benutzername oder Passwort falsch, oder Konto nur mit Office 365 |
| `Fehler -8500` | `school` falsch geschrieben |
| `Connection was reset` | zu viele Verbindungen in kurzer Zeit – 20–30 Minuten warten |
| `Kein Token erhalten` | Session nicht erkannt (Cookie, abgelaufene Session) |
| `HTTP 403` beim Senden | Benutzer darf keine Mitteilungen senden |
| `HTTP 500` beim Senden | Format geändert? Mit dem Leitfaden vergleichen |

## Sicherheit
- Passwort nur über Umgebungsvariable oder eine Konfigurationsdatei, die nicht im Repository liegt.
- Getestet wird nur mit Empfängern, die zugestimmt haben.
- Die `.htaccess` sperrt den Ordner für den Browser, falls er unter `htdocs` liegt.
