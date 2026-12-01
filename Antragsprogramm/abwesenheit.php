<?php
/**
 * Abwesenheit für stellv. Schulleitung und Schulleitung eintragen/beenden.
 * Während der Abwesenheit übernimmt die jeweils andere Rolle (siehe VERTRETUNG).
 */
require_once __DIR__ . '/db.php';
$u = require_role('StSL', 'SL');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();

$action = $_POST['action'] ?? '';
if ($action === 'abwesend') {
    $bis = $_POST['bis'] ?? '';
    $d = DateTime::createFromFormat('Y-m-d', $bis);
    if (!$d || $d->format('Y-m-d') !== $bis || $bis < date('Y-m-d')) {
        flash('err', 'Bitte ein gültiges Datum ab heute angeben.');
        redirect('index.php');
    }
    db()->prepare('UPDATE users SET abwesend_bis = ? WHERE id = ?')->execute([$bis, $u['id']]);
    $vertretung = STUFE_LABELS[VERTRETUNG[$u['role']]];
    $hinweis = rolle_anwesend(VERTRETUNG[$u['role']])
        ? "Deine Anträge bearbeitet bis dahin die $vertretung."
        : "Achtung: Auch die $vertretung ist abwesend – Anträge warten, bis jemand zurück ist.";
    flash('ok', 'Abwesenheit bis ' . $d->format('d.m.Y') . " eingetragen. $hinweis");
} elseif ($action === 'zurueck') {
    db()->prepare('UPDATE users SET abwesend_bis = NULL WHERE id = ?')->execute([$u['id']]);
    flash('ok', 'Willkommen zurück – du bist wieder als anwesend eingetragen.');
}
redirect('index.php');
