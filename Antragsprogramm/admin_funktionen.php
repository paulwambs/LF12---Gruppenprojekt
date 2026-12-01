<?php
/**
 * Nutzerverwaltung: Protokoll, Root-Schutz und Prüfung der Kontodaten.
 *
 * Root-Admin:
 *   - ist immer Admin (Rolle nicht änderbar), kann nicht gelöscht und nicht gesperrt werden
 *   - andere Admins dürfen ihn überhaupt nicht verändern (auch kein Passwort setzen –
 *     sonst könnten sie sich als Root anmelden und den Schutz umgehen)
 *   - jeder Versuch wird blockiert, im Sicherheitsprotokoll festgehalten und sofort per
 *     Untis-Mitteilung gemeldet (UNTIS_ALARM_IDS, siehe config.php)
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notify.php';

/** Eintrag ins Sicherheitsprotokoll. */
function admin_log(array $admin, string $aktion, ?array $ziel, string $details = '', bool $blockiert = false): void
{
    db()->prepare(
        'INSERT INTO admin_log (admin_id, aktion, ziel_user_id, ziel_name, details, blockiert, ip) VALUES (?,?,?,?,?,?,?)'
    )->execute([
        $admin['id'], $aktion, $ziel['id'] ?? null, $ziel['display_name'] ?? null,
        mb_substr($details, 0, 500), $blockiert ? 1 : 0, $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}

/**
 * Prüft, ob eine Aktion den Root-Admin verletzt. Liefert null (erlaubt) oder eine
 * Fehlermeldung (blockiert). Bei einer Verletzung wird SOFORT gewarnt und protokolliert.
 *
 * $aktion: speichern | passwort | sperren | entsperren | loeschen
 * $neu:    bei "speichern" die neuen Daten (insbesondere 'role')
 */
function root_schutz(array $admin, array $ziel, string $aktion, array $neu = []): ?string
{
    if (empty($ziel['ist_root'])) {
        return null;
    }
    $selbst = (int)$admin['id'] === (int)$ziel['id'];

    $verstoss = match (true) {
        $aktion === 'loeschen'                                        => 'den Root-Admin zu löschen',
        $aktion === 'sperren'                                         => 'den Root-Admin zu sperren',
        $aktion === 'speichern' && ($neu['role'] ?? 'Admin') !== 'Admin' => 'die Rolle des Root-Admins zu ändern (auf „' . ($neu['role'] ?? '?') . '“)',
        !$selbst && $aktion === 'passwort'                            => 'das Passwort des Root-Admins zu ändern',
        !$selbst                                                      => 'die Daten des Root-Admins zu ändern',
        default                                                       => null,
    };
    if ($verstoss === null) {
        return null;
    }

    $text = "Achtung! In der Nutzerverwaltung des Antragsprogramms wurde versucht, $verstoss.\n\n"
        . "Ausgelöst von: {$admin['display_name']} (Benutzername {$admin['username']})\n"
        . 'Zeitpunkt: ' . date('d.m.Y H:i:s') . "\n"
        . 'IP-Adresse: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unbekannt') . "\n\n"
        . 'Die Aktion wurde blockiert und protokolliert.';
    $status = sende_alarm('Sicherheitswarnung: Versuch am Root-Admin', $text);
    admin_log($admin, 'root_versuch', $ziel, "Versuch, $verstoss – $status", true);

    return "Nicht erlaubt: Es wurde versucht, $verstoss. Der Versuch wurde protokolliert und gemeldet.";
}

/** Konto laden (oder null). */
function lade_konto(int $id): ?array
{
    $s = db()->prepare('SELECT * FROM users WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

/**
 * Prüft die Formulardaten eines Kontos. Liefert [bereinigte Daten, Fehlerliste].
 * Das Root-Kennzeichen ist bewusst KEIN Formularfeld und wird nie übernommen.
 */
function pruefe_konto(array $post, ?int $eigeneId): array
{
    $pdo = db();
    $d = [
        'username'        => strtolower(trim((string)($post['username'] ?? ''))),
        'nachname'        => mb_substr(trim((string)($post['nachname'] ?? '')), 0, 60),
        'vorname'         => mb_substr(trim((string)($post['vorname'] ?? '')), 0, 60),
        'amtsbezeichnung' => mb_substr(trim((string)($post['amtsbezeichnung'] ?? '')), 0, 60),
        'role'            => (string)($post['role'] ?? ''),
        'abteilung_id'    => ($post['abteilung_id'] ?? '') === '' ? null : (int)$post['abteilung_id'],
        'email'           => trim((string)($post['email'] ?? '')),
        'untis_user_id'   => trim((string)($post['untis_user_id'] ?? '')),
    ];
    $f = [];

    if (!preg_match('/^[a-z0-9._-]{3,60}$/', $d['username'])) {
        $f[] = 'Benutzername: 3–60 Zeichen, nur Kleinbuchstaben, Ziffern, Punkt, Unter- und Bindestrich.';
    } else {
        $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?');
        $s->execute([$d['username'], $eigeneId ?? 0]);
        if ($s->fetchColumn()) {
            $f[] = 'Benutzername ist bereits vergeben.';
        }
    }
    if ($d['nachname'] === '') {
        $f[] = 'Bitte den Nachnamen angeben.';
    }
    if ($d['vorname'] === '') {
        $f[] = 'Bitte den Vornamen angeben.';
    }
    if (!isset(ROLE_LABELS[$d['role']])) {
        $f[] = 'Bitte eine gültige Rolle wählen.';
    }
    if ($d['abteilung_id'] !== null) {
        $s = $pdo->prepare('SELECT COUNT(*) FROM abteilung WHERE id = ?');
        $s->execute([$d['abteilung_id']]);
        if (!$s->fetchColumn()) {
            $f[] = 'Unbekannte Abteilung.';
        }
    }
    if (in_array($d['role'], ['LK', 'AL'], true) && $d['abteilung_id'] === null) {
        $f[] = 'Lehrkräfte und Abteilungsleitungen brauchen eine Abteilung.';
    }
    if ($d['email'] === '') {
        $d['email'] = null;
    } elseif (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $f[] = 'Die E-Mail-Adresse ist ungültig.';
    } else {
        $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $s->execute([$d['email'], $eigeneId ?? 0]);
        if ($s->fetchColumn()) {
            $f[] = 'Die E-Mail-Adresse ist bereits einem anderen Konto zugeordnet.';
        }
    }
    if ($d['untis_user_id'] === '') {
        $d['untis_user_id'] = null;
    } elseif (!ctype_digit($d['untis_user_id'])) {
        $f[] = 'Die WebUntis-User-ID muss eine Zahl sein.';
    } else {
        $d['untis_user_id'] = (int)$d['untis_user_id'];
        $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE untis_user_id = ? AND id <> ?');
        $s->execute([$d['untis_user_id'], $eigeneId ?? 0]);
        if ($s->fetchColumn()) {
            $f[] = 'Diese WebUntis-User-ID ist bereits einem anderen Konto zugeordnet.';
        }
    }
    if ($d['amtsbezeichnung'] === '') {
        $d['amtsbezeichnung'] = null;
    }
    return [$d, $f];
}

/** Passwort-Regeln; liefert Fehlertext oder null. */
function pruefe_passwort(string $pw, string $wdh): ?string
{
    if (mb_strlen($pw) < 8) {
        return 'Das Passwort muss mindestens 8 Zeichen lang sein.';
    }
    if ($pw !== $wdh) {
        return 'Die beiden Passwörter stimmen nicht überein.';
    }
    return null;
}
