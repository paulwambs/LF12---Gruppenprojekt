# Antragsprogramm Unterrichtsorganisation

Funktionale PHP/MySQL-Anwendung zum Klick-Mockup.

## Inbetriebnahme
1. In XAMPP **Apache** und **MySQL** starten.
2. Einmalig das Setup aufrufen: <http://localhost/Antragsprogramm/setup.php>
   (legt Abteilungen + Demo-Benutzer an; kann gefahrlos wiederholt werden).
3. Anwendung öffnen: <http://localhost/Antragsprogramm/> → Anmeldung.

Die Datenbank `antragsprogramm` samt Tabellen wird über `schema.sql` erzeugt
(bereits eingespielt). Zugangsdaten in `config.php` (Standard: root ohne Passwort).

## Demo-Zugänge (Passwort jeweils `test1234`)
| Benutzer   | Rolle                | Abteilung      |
|------------|----------------------|----------------|
| mueller    | Lehrkraft            | EMT            |
| schmidt    | Lehrkraft            | IPT            |
| al_meier   | Abteilungsleiter     | EMT            |
| al_kraus   | Abteilungsleiter     | IPT            |
| stsl_wolf  | Stellv. Schulleiter  | –              |
| sl_becker  | Schulleiter          | –              |
| root       | Root-Admin           | –              |
| verwaltung | Admin                | –              |

Die Demo-Passwörter (besonders von `root`) nach dem ersten Anmelden über „Passwort ändern“ ersetzen.

## Prozess (laut Vorgaben)
1. Antragsteller meldet sich an und wählt den **Anlass** (Punkt 1). **Alle Rollen** dürfen Anträge stellen.
2. Je nach Anlass erscheint das passende Teilformular.
3. Absenden erzeugt den Antrag **und einen Log-Eintrag**.
4. Der **zuständige Abteilungsleiter** (gleiche Abteilung) sieht den Antrag,
   zeichnet ihn mit **doppelter Bestätigung** (Pop-up) ab → Log-Eintrag.
5. Danach erscheint er beim **stellv. Schulleiter**, der ihn **zur Kenntnis nimmt** (doppelte Bestätigung) → Log-Eintrag.
6. Zuletzt **genehmigt** der **Schulleiter** → Log-Eintrag.

### Antragsformular (nach QM-Formular „F_Änderung der Unterrichtsorganisation“, Version 07/2024)
Alle Anlässe, Abschnitte, Felder und Pflichtangaben stehen zentral in `anlaesse.php`.

| Anlass (Punkt 1) | Abschnitte |
|---|---|
| Unterrichtsvertretung aus dienstlichen Gründen | 2.1 |
| Dienstbefreiung nach §14 Abs. 1 Urlaubsverordnung | 2.1 |
| Dienstbefreiung für Fortbildungsveranstaltung | 2.1 |
| Unterrichtsverlegung aus privaten Gründen | 2.1 + 2.2 |
| Unterrichtstausch | 2.1 + 2.2 |
| Unterrichtsvertretung wegen Veranstaltung | 4 + 5 |
| Klasse abwesend ohne Lehrkraft | 3 + 5 |

- **2.1** Grund, Beginn/Ende (Datum Pflicht, Uhrzeit optional), Vertretungsmaterial (mehrfach)
- **2.2** beliebig viele Zeilen: Datum, U-Std, Raum, vorgehalten/nachgehalten/Tausch mit … am … U-Std (Wochentag wird berechnet)
- **3** Info an freigesetzte Lehrkräfte (Pflicht-Haken), Klasse, Grund, Beginn/Ende
- **4** Info-Haken, 4.1 Schulveranstaltung oder 4.2 Sonstige Veranstaltung (jeweils passende Arten), Ziel bzw. Thema/Ort,
  Lehrkräfte, Klassen, Beginn/Ende, Verkehrsmittel
- **5** optional, beliebig viele Zeilen (Datum, U-Std, Tätigkeit); das Abzeichnen der AL ersetzt die Unterschrift
- **Kopf:** Nachname, Vorname, Amtsbezeichnung und Abteilung (EMT/IPT/BBWQ) kommen ausschließlich aus dem
  Benutzerkonto, sind im Formular ausgegraut und werden beim Anlegen des Kontos festgelegt. Ein mitgeschickter Wert
  wird ignoriert. Beim Absenden wird der Stand im Antrag festgehalten (`daten.kopf`).
- **Name:** `users.nachname` + `users.vorname`; der Anzeigename „Nachname, Vorname“ (`users.display_name`)
  wird von der Datenbank automatisch gebildet und nie direkt geschrieben.
- **Kästchen „Untis“:** StSL/SL setzen beim Kenntnisnehmen/Genehmigen „In Untis eingetragen“ oder später in den Details
- PDF-Anhang bei allen Anlässen
- Unterschriften entfallen – Antragsteller und Leitungen handeln über ihr Konto, alles wird protokolliert.

Der Antragsteller sieht den Stand jederzeit unter **„Meine Anträge“**
(Fortschrittsbalken + vollständiges Bearbeitungsprotokoll).
Ablehnen ist auf jeder Stufe möglich.

### Weg je nach Antragsteller
Ein Antrag beginnt eine Stufe über dem Antragsteller. Niemand zeichnet seinen eigenen Antrag ab.

| Antragsteller | Weg |
|---|---|
| Lehrkraft | AL (eigene Abteilung) → StSL → SL |
| Abteilungsleiter | StSL → SL |
| Stellv. Schulleiter | SL |
| Schulleiter | StSL (genehmigt) |

Der Weg wird beim Absenden am Antrag gespeichert (`antraege.ablauf`), die aktuelle Stufe in `antraege.stufe`.

### Abwesenheit und Vertretung
- Stellv. Schulleiter und Schulleiter tragen auf ihrer **Übersicht** „Abwesend bis einschließlich …“ ein
  (`users.abwesend_bis`). Nach diesem Tag gelten sie automatisch wieder als anwesend;
  „Ich bin wieder da“ beendet die Abwesenheit früher.
- StSL und SL sehen **immer** auch die Anträge der jeweils anderen Stufe (Kennzeichen „Vertretung“) und
  können sie bearbeiten – damit nichts liegen bleibt, wenn jemand vergisst, die Abwesenheit einzutragen.
  Das Protokoll vermerkt dann „in Vertretung“.
- Der Abwesenheitseintrag ist damit „pro forma“: Er steuert, dass die Untis-Mitteilung an die Vertretung geht,
  und blendet Hinweise ein („… ist abwesend eingetragen – bitte ihre Anträge mit bearbeiten“).
- Wer abwesend eingetragen ist und sich trotzdem anmeldet, kann weiterhin handeln.
- Niemand zeichnet seinen eigenen Antrag ab: Ein SL-Antrag ist nur für den StSL sichtbar.

### PDF-Anhang
- Beim Stellen eines Antrags kann **eine PDF** angehängt werden (freiwillig).
- Sie wird einheitlich benannt: `Uhrzeit_Datum_Antragsteller.pdf`, z. B. `14-30_2026-11-30_Mueller_Anna.pdf`
  (Umlaute umgeschrieben; bei gleichem Namen `_2`, `_3`, …). Der ursprüngliche Name wird nur zur Info gespeichert.
- Geprüft werden Endung, echter PDF-Inhalt und Größe (`UPLOAD_MAX_BYTES` in `config.php`, zusätzlich begrenzt durch
  `upload_max_filesize`/`post_max_size` in der `php.ini` – derzeit **2 MB**).
- Ablage in `uploads/` (per `.htaccess` für den Browser gesperrt). Abruf nur über `anhang.php` mit Rechteprüfung:
  Antragsteller selbst und alle Leitungen – in den Details mit „Ansehen“ und „Herunterladen“.
- Listen zeigen ein „PDF“-Kennzeichen, die Untis-Nachricht erwähnt den Anhang.

### Zeitzone
`config.php` setzt `Europe/Berlin`, weil die `php.ini` keine Zeitzone hat (PHP rechnete sonst mit UTC).

### Nutzerverwaltung (Rolle „Admin“)
- Admins haben **nur** die Nutzerverwaltung (`admin.php`, `admin_benutzer.php`) – keine Anträge.
- Konten anlegen und bearbeiten: Nachname, Vorname, Benutzername, Amtsbezeichnung, Rolle, Abteilung,
  E-Mail, WebUntis-User-ID; Passwort setzen; **sperren** (keine Anmeldung, Anträge bleiben) und
  **löschen** (nur Konten ohne Anträge – sonst würden diese mitgelöscht).
- Admins können ihr eigenes Konto nicht sperren, löschen oder ihre Rolle ändern.
- Änderungen wirken sofort: Benutzerdaten werden bei jedem Seitenaufruf frisch geladen,
  gesperrte Konten werden beim nächsten Klick abgemeldet.
- „Passwort ändern“ (`passwort.php`) gibt es für alle Konten.

**Root-Admin** (`users.ist_root = 1`, genau einer, angelegt von `setup.php` als `root`):
- ist immer Admin, kann nicht gelöscht und nicht gesperrt werden,
- kann von anderen Admins **überhaupt nicht** verändert werden (auch kein Passwort – sonst könnten sie
  sich als Root anmelden), nur von sich selbst (Name, E-Mail, Passwort; nie die Rolle),
- jeder Versuch wird auf dem Server blockiert, im **Sicherheitsprotokoll** (`admin_log`, mit IP) festgehalten
  und **sofort per Untis-Mitteilung gemeldet**: an `UNTIS_ALARM_IDS` (ID 36), im Testmodus an die Test-ID
  `UNTIS_TEST_RECIPIENTS['alarm']` (136) mit Hinweis auf den eigentlichen Empfänger.
- Das Root-Kennzeichen ist kein Formularfeld und kann nicht über die Oberfläche vergeben werden.

## Dateien
- `config.php` – DB-Zugangsdaten
- `db.php` – Verbindung, Session, Auth, CSRF, Beschriftungen, Workflow
- `anlaesse.php` – Anlässe, Formular-Abschnitte, Felder, Prüfung, Anzeige (nach QM-Formular)
- `schema.sql` – Datenbankschema
- `setup.php` – Demo-Daten anlegen
- `login.php` / `logout.php` – Anmeldung
- `index.php` – Übersicht (rollenabhängig, inkl. Abwesenheit für StSL/SL)
- `admin.php` / `admin_benutzer.php` / `admin_funktionen.php` – Nutzerverwaltung, Root-Schutz, Sicherheitsprotokoll
- `passwort.php` – eigenes Passwort ändern
- `abwesenheit.php` – Abwesenheit eintragen/beenden
- `untis.php` / `notify.php` / `untis_test.php` – Untis-Benachrichtigungen
- `untis-messenger/` – eigenständige Bibliothek für den Untis-Versand (zum Rauskopieren in andere
  Projekte, eigene Anleitung in `untis-messenger/README.md`); `untis.php` übergibt ihr nur die Werte aus `config.php`
- `neuer_antrag.php` – Antrag stellen
- `meine_antraege.php` – eigene Anträge + Status
- `bearbeitung.php` – Abzeichnen/Genehmigen (AL/StSL/SL)
- `antrag.php` – Detailansicht + Verlauf/Log + PDF-Anhang
- `anhang.php` – PDF ansehen/herunterladen (mit Rechteprüfung)
- `uploads/` – abgelegte PDFs (für den Browser gesperrt)
- `_header.php` / `_footer.php` / `assets/style.css` – Layout

Das ursprüngliche Mockup bleibt als `mockup_unterrichtsorganisation_v2.html` erhalten.

## Untis-Benachrichtigungen
Bei jedem Schritt wird eine WebUntis-Mitteilung verschickt (sichtbar in WebUntis / Untis Mobile):

| Schritt | Empfänger | Test-ID (Testmodus) |
|---|---|---|
| Antrag gestellt (`erstellt`) | Zuständige der ersten Stufe | 37 |
| abgezeichnet (`weitergeleitet`) | Zuständige der nächsten Stufe (StSL/SL, ggf. Vertretung) | 136 |
| genehmigt / abgelehnt (`ergebnis`) | Antragsteller | – (im Test nicht gesendet) |

Umsetzung nach dem Schul-Leitfaden (Login → JWT → Senden → Logout), siehe `untis.php` und `notify.php`.
Ein Versandfehler blockiert den Antrag nie; er wird in der Tabelle `benachrichtigung` protokolliert
und in der Detailansicht des Antrags angezeigt.

**Einstellungen in `config.php`**
- `UNTIS_ENABLED` – Hauptschalter (Standard `false`)
- `UNTIS_TEST_MODE` – `true`: Mitteilungen gehen nur an die Test-IDs aus `UNTIS_TEST_RECIPIENTS`
  (je Schritt, siehe Tabelle) mit „[TEST]“ im Betreff und den eigentlichen Empfängern im Text.
  Eine leere Liste schaltet den Schritt im Test ab. Erst nach Freigabe auf `false`.
- Im Echtbetrieb braucht jeder Empfänger eine `untis_user_id` in der Tabelle `users`
  (z. B. per phpMyAdmin); ohne ID wird die Mitteilung übersprungen und protokolliert.

**Passwort (nur als Umgebungsvariable `UNTIS_PASSWORD`)**
- Kommandozeilen-Test (PowerShell):
  ```
  $env:UNTIS_PASSWORD = Read-Host "Untis-Passwort"
  C:\xampp\php\php.exe C:\xampp\htdocs\Antragsprogramm\untis_test.php            # Login/Token/Logout
  C:\xampp\php\php.exe C:\xampp\htdocs\Antragsprogramm\untis_test.php --senden   # + Testnachricht an 37/136
  ```
- Für Apache: in `C:\xampp\apache\conf\httpd.conf` am Ende `SetEnv UNTIS_PASSWORD "…"` eintragen,
  Apache neu starten. (Die Datei liegt außerhalb von htdocs und ist nicht über den Browser erreichbar.)

**Pflege:** `UNTIS_SCHOOL_YEAR_ID` ändert sich zum Schuljahreswechsel und muss dann angepasst werden.
