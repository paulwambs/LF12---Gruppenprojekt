<?php
/**
 * Einmaliges Setup: legt Abteilungen und Demo-Benutzer an.
 * Aufruf: http://localhost/Antragsprogramm/setup.php
 * Kann gefahrlos erneut aufgerufen werden (INSERT IGNORE / vorhandene bleiben).
 */
require_once __DIR__ . '/db.php';

header('Content-Type: text/html; charset=utf-8');
$pdo = db();

// --- Abteilungen ---
$abteilungen = ['EMT', 'IPT', 'BBWQ']; // laut QM-Formular
$abtIds = [];
foreach ($abteilungen as $name) {
    $stmt = $pdo->prepare('SELECT id FROM abteilung WHERE name = ?');
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    if (!$id) {
        $pdo->prepare('INSERT INTO abteilung (name) VALUES (?)')->execute([$name]);
        $id = $pdo->lastInsertId();
    }
    $abtIds[$name] = $id;
}

// --- Demo-Benutzer ---  (username, passwort, nachname, vorname, amtsbezeichnung, rolle, abteilung)
// Name und Amtsbezeichnung werden beim Anlegen des Kontos festgelegt (im Antrag nicht änderbar).
// Der Anzeigename "Nachname, Vorname" entsteht in der Datenbank automatisch.
$users = [
    ['mueller',  'test1234', 'Müller',  'Anna',  'StR',  'LK',   'EMT'],
    ['schmidt',  'test1234', 'Schmidt', 'Ben',   'OStR', 'LK',   'IPT'],
    ['al_meier', 'test1234', 'Meier',   'Carla', 'StD',  'AL',   'EMT'],
    ['al_kraus', 'test1234', 'Kraus',   'Dirk',  'StD',  'AL',   'IPT'],
    ['stsl_wolf','test1234', 'Wolf',    'Eva',   'StD',  'StSL', null],
    ['sl_becker','test1234', 'Becker',  'Frank', 'OStD', 'SL',   null],
];

$created = [];
foreach ($users as [$username, $pw, $nachname, $vorname, $amtsbez, $role, $abtName]) {
    // Platzhalter-Adresse (.example ist eine reservierte Test-Domain)
    $email = $username . '@schule.example';
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute([$username]);
    if ($stmt->fetchColumn()) {
        // vorhandene Demo-Benutzer ohne E-Mail / Amtsbezeichnung nachträglich ergänzen
        $pdo->prepare('UPDATE users SET email = ? WHERE username = ? AND email IS NULL')
            ->execute([$email, $username]);
        $pdo->prepare('UPDATE users SET amtsbezeichnung = ? WHERE username = ? AND (amtsbezeichnung IS NULL OR amtsbezeichnung = "")')
            ->execute([$amtsbez, $username]);
        $created[] = "$username (existiert bereits)";
        continue;
    }
    $abtId = $abtName ? $abtIds[$abtName] : null;
    $pdo->prepare(
        'INSERT INTO users (username, password_hash, nachname, vorname, amtsbezeichnung, email, role, abteilung_id)
         VALUES (?,?,?,?,?,?,?,?)'
    )->execute([$username, password_hash($pw, PASSWORD_DEFAULT), $nachname, $vorname, $amtsbez, $email, $role, $abtId]);
    $created[] = "$username angelegt";
}

// --- Root-Admin (genau einer) + ein normales Demo-Admin-Konto ---
// Root-Admin: immer Admin, für andere Admins unantastbar. Passwort sofort ändern!
if (!$pdo->query('SELECT COUNT(*) FROM users WHERE ist_root = 1')->fetchColumn()) {
    $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    $s->execute(['root']);
    if ($s->fetchColumn()) {
        $created[] = 'root: Benutzername belegt – Root-Admin bitte manuell festlegen';
    } else {
        $pdo->prepare("INSERT INTO users (username, password_hash, nachname, vorname, role, ist_root) VALUES (?,?,?,?, 'Admin', 1)")
            ->execute(['root', password_hash('test1234', PASSWORD_DEFAULT), 'Root-Admin', '']);
        $created[] = 'root (Root-Admin) angelegt – bitte sofort das Passwort ändern!';
    }
}
$s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
$s->execute(['verwaltung']);
if (!$s->fetchColumn()) {
    $pdo->prepare("INSERT INTO users (username, password_hash, nachname, vorname, role) VALUES (?,?,?,?, 'Admin')")
        ->execute(['verwaltung', password_hash('test1234', PASSWORD_DEFAULT), 'Verwaltung', 'Vera']);
    $created[] = 'verwaltung (Admin) angelegt';
}
?>
<!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><title>Setup</title>
<style>body{font-family:Segoe UI,Arial,sans-serif;max-width:640px;margin:40px auto;color:#243447}
table{border-collapse:collapse;width:100%;margin-top:12px}td,th{border:1px solid #c9d3de;padding:6px 10px;text-align:left}
th{background:#e8f0fa}code{background:#f4f6f9;padding:1px 5px;border-radius:4px}
a.btn{display:inline-block;margin-top:20px;background:#1d4e89;color:#fff;padding:9px 18px;border-radius:5px;text-decoration:none}</style>
</head><body>
<h1>Setup abgeschlossen</h1>
<p><?= implode('<br>', array_map('htmlspecialchars', $created)) ?></p>
<h3>Demo-Zugänge (Passwort jeweils <code>test1234</code>)</h3>
<table>
<tr><th>Benutzer</th><th>Rolle</th><th>Abteilung</th></tr>
<tr><td>mueller</td><td>Lehrkraft</td><td>EMT</td></tr>
<tr><td>schmidt</td><td>Lehrkraft</td><td>IPT</td></tr>
<tr><td>al_meier</td><td>Abteilungsleiter</td><td>EMT</td></tr>
<tr><td>al_kraus</td><td>Abteilungsleiter</td><td>IPT</td></tr>
<tr><td>stsl_wolf</td><td>Stellv. Schulleiter</td><td>–</td></tr>
<tr><td>sl_becker</td><td>Schulleiter</td><td>–</td></tr>
<tr><td>root</td><td>Root-Admin (nur Nutzerverwaltung, unantastbar)</td><td>–</td></tr>
<tr><td>verwaltung</td><td>Admin (nur Nutzerverwaltung)</td><td>–</td></tr>
</table>
<p><strong>Wichtig:</strong> Die Demo-Passwörter, besonders das von <code>root</code>, nach dem ersten Anmelden über
„Passwort ändern“ ersetzen.</p>
<a class="btn" href="login.php">Zur Anmeldung</a>
</body></html>
