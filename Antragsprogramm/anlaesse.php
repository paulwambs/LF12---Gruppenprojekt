<?php
/**
 * Anlässe und Formular-Abschnitte nach dem QM-Formular
 * "F_Änderung der Unterrichtsorganisation" (TGBBZ 1, Version 07/2024).
 *
 * Hier steht an EINER Stelle, welche Anlässe es gibt, welche Abschnitte sie
 * brauchen und welche Felder Pflicht sind. Formular, Prüfung, Detailansicht
 * und Zeitraum-Sortierung arbeiten alle mit dieser Beschreibung.
 *
 * Gespeichert wird je Abschnitt, z. B.
 *   {"kopf": {...}, "abwesenheit": {...}, "tausch": [ {Zeile}, {Zeile} ]}
 */

// Punkt 1 des Formulars: Anlass => Beschriftung
const ANLASS_LABELS = [
    'vertretung'                  => 'Unterrichtsvertretung aus dienstlichen Gründen',
    'dienstbefreiung_urlaub'      => 'Dienstbefreiung nach §14 Abs. 1 Urlaubsverordnung',
    'dienstbefreiung_fortbildung' => 'Dienstbefreiung für Fortbildungsveranstaltung',
    'verlegung_privat'            => 'Unterrichtsverlegung aus privaten Gründen',
    'tausch'                      => 'Unterrichtstausch',
    'vertretung_veranstaltung'    => 'Unterrichtsvertretung wegen Veranstaltung',
    'klasseAbwesend'              => 'Klasse abwesend ohne Lehrkraft',
];

// Welche Abschnitte gehören zu welchem Anlass ("siehe Pkt …" im Formular)
const ANLASS_ABSCHNITTE = [
    'vertretung'                  => ['abwesenheit'],
    'dienstbefreiung_urlaub'      => ['abwesenheit'],
    'dienstbefreiung_fortbildung' => ['abwesenheit'],
    'verlegung_privat'            => ['abwesenheit', 'tausch'],
    'tausch'                      => ['abwesenheit', 'tausch'],
    'vertretung_veranstaltung'    => ['veranstaltung', 'taetigkeit'],
    'klasseAbwesend'              => ['klasse', 'taetigkeit'],
];

/*
 * Feldtypen: text, date, time, multi (mehrere Häkchen), radio (eine Auswahl), check (ein Häkchen)
 * 'pflicht' => true   muss ausgefüllt sein
 * 'halb'    => true   halbe Breite im Formular
 * 'zu'      => 'x'    Uhrzeit, die in der Anzeige an das Datumsfeld x angehängt wird
 */
const ABSCHNITTE = [
    'abwesenheit' => [
        'nr' => '2.1', 'titel' => 'Abwesenheit der Lehrkraft',
        'hinweis' => 'Bitte ggf. Anordnung des Dienstgeschäftes bzw. Einladungsschreiben als PDF beifügen.',
        'felder' => [
            'grund'        => ['label' => 'Ich bin aus folgendem Grund verhindert, meinen planmäßigen Unterricht durchzuführen', 'typ' => 'text', 'pflicht' => true],
            'beginn_datum' => ['label' => 'Beginn der Abwesenheit', 'typ' => 'date', 'pflicht' => true, 'halb' => true],
            'beginn_zeit'  => ['label' => 'Uhrzeit', 'typ' => 'time', 'halb' => true, 'zu' => 'beginn_datum'],
            'ende_datum'   => ['label' => 'Ende der Abwesenheit', 'typ' => 'date', 'pflicht' => true, 'halb' => true],
            'ende_zeit'    => ['label' => 'Uhrzeit', 'typ' => 'time', 'halb' => true, 'zu' => 'ende_datum'],
            'material'     => ['label' => 'Vertretungsmaterial', 'typ' => 'multi',
                               'optionen' => ['lernplattform' => 'auf Lernplattform', 'absprache' => 'nach Absprache', 'mail' => 'per Mail']],
        ],
    ],
    'tausch' => [
        'nr' => '2.2', 'titel' => 'Unterrichtstausch bzw. Unterrichtsverlegung',
        'hinweis' => 'Der angeführte Unterricht wird vorgehalten, getauscht oder nachgehalten.',
        'zeilen' => true, 'min' => 1, 'zeile_label' => 'Unterrichtsstunde',
        'felder' => [
            'datum'      => ['label' => 'Datum', 'typ' => 'date', 'pflicht' => true],
            'ustd'       => ['label' => 'U-Std', 'typ' => 'text'],
            'raum'       => ['label' => 'Raum', 'typ' => 'text'],
            'art'        => ['label' => 'Bemerkung', 'typ' => 'radio', 'pflicht' => true,
                             'optionen' => ['vorgehalten' => 'vorgehalten', 'nachgehalten' => 'nachgehalten', 'tausch' => 'Tausch mit']],
            'tausch_mit' => ['label' => 'Tausch mit (Kollege/in)', 'typ' => 'text'],
            'neu_datum'  => ['label' => 'am', 'typ' => 'date'],
            'neu_ustd'   => ['label' => 'U-Std', 'typ' => 'text'],
        ],
    ],
    'klasse' => [
        'nr' => '3', 'titel' => 'Abwesenheit der Klasse (Klasse abwesend ohne Lehrkraft)',
        'felder' => [
            'info'         => ['label' => 'Die freigesetzten Lehrkräfte wurden informiert (per E-Mail oder persönlich durch die Klassenleitung)', 'typ' => 'check', 'pflicht' => true],
            'klasse'       => ['label' => 'Klasse/Klassenteil', 'typ' => 'text', 'pflicht' => true, 'halb' => true],
            'grund'        => ['label' => 'Grund (z. B. Prüfung, ÜLU)', 'typ' => 'text', 'pflicht' => true, 'halb' => true],
            'beginn_datum' => ['label' => 'Beginn der Abwesenheit', 'typ' => 'date', 'pflicht' => true, 'halb' => true],
            'beginn_zeit'  => ['label' => 'Uhrzeit', 'typ' => 'time', 'halb' => true, 'zu' => 'beginn_datum'],
            'ende_datum'   => ['label' => 'Ende der Abwesenheit', 'typ' => 'date', 'pflicht' => true, 'halb' => true],
            'ende_zeit'    => ['label' => 'Uhrzeit', 'typ' => 'time', 'halb' => true, 'zu' => 'ende_datum'],
        ],
    ],
    'veranstaltung' => [
        'nr' => '4', 'titel' => 'Abwesenheit von Klasse(n) und Lehrkraft (Veranstaltung)',
        'felder' => [
            'info'           => ['label' => 'Die freigesetzten Lehrkräfte wurden informiert (per E-Mail oder persönlich durch die antragstellende Lehrkraft)', 'typ' => 'check', 'pflicht' => true],
            'variante'       => ['label' => 'Art der Veranstaltung', 'typ' => 'radio', 'pflicht' => true,
                                 'optionen' => ['schulveranstaltung' => '4.1 Schulveranstaltung an außerschulischem Lernort (gem. Schulfahrtenerlass)',
                                                'sonstige'           => '4.2 Sonstige Veranstaltung']],
            'art'            => ['label' => 'Genauer', 'typ' => 'radio', 'pflicht' => true,
                                 'optionen' => ['unterrichtsgang' => 'Unterrichtsgang', 'schulfahrt' => 'Schulfahrt',
                                                'international_fahrt' => 'Internationale Veranstaltung', 'besonderer_anlass' => 'Fahrt aus besonderem Anlass',
                                                'projekt' => 'Projekt', 'international' => 'Internationale Veranstaltung',
                                                'sonstiges' => 'Sonstiges (z. B. Prüfungen)']],
            'ziel'           => ['label' => 'Ziel bzw. Thema/Ort', 'typ' => 'text', 'pflicht' => true],
            'lehrkraefte'    => ['label' => 'Zusätzlich teilnehmende Lehrkräfte', 'typ' => 'text'],
            'klassen'        => ['label' => 'Teilnehmende Klasse(n)/Klassenteil(e)', 'typ' => 'text', 'pflicht' => true],
            'beginn_datum'   => ['label' => 'Beginn der Abwesenheit', 'typ' => 'date', 'pflicht' => true, 'halb' => true],
            'beginn_zeit'    => ['label' => 'Uhrzeit', 'typ' => 'time', 'halb' => true, 'zu' => 'beginn_datum'],
            'ende_datum'     => ['label' => 'Ende der Abwesenheit', 'typ' => 'date', 'pflicht' => true, 'halb' => true],
            'ende_zeit'      => ['label' => 'Uhrzeit', 'typ' => 'time', 'halb' => true, 'zu' => 'ende_datum'],
            'verkehrsmittel' => ['label' => 'Verkehrsmittel', 'typ' => 'text'],
        ],
    ],
    'taetigkeit' => [
        'nr' => '5', 'titel' => 'Anderweitige dienstliche Tätigkeit bei Abwesenheit der SuS (optional)',
        'hinweis' => 'Auf Anordnung des SL (vgl. MArbErl SL Pkt 3.3). Die Tätigkeit ist mit der Abteilungsleitung zu besprechen; '
                   . 'Vertretungen haben grundsätzlich Vorrang. Das Abzeichnen der Abteilungsleitung ersetzt die Unterschrift.',
        'zeilen' => true, 'min' => 0, 'zeile_label' => 'Tätigkeit',
        'felder' => [
            'datum'      => ['label' => 'Datum', 'typ' => 'date', 'pflicht' => true],
            'ustd'       => ['label' => 'U-Std (1.–4. Std)', 'typ' => 'text'],
            'taetigkeit' => ['label' => 'Anderweitige dienstliche Tätigkeit', 'typ' => 'text', 'pflicht' => true],
        ],
    ],
];

// 4.1 und 4.2 haben unterschiedliche Arten zur Auswahl
const VERANSTALTUNG_ARTEN = [
    'schulveranstaltung' => ['unterrichtsgang', 'schulfahrt', 'international_fahrt', 'besonderer_anlass'],
    'sonstige'           => ['projekt', 'international', 'sonstiges'],
];

const WOCHENTAGE = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

/* ------------------------------------------------------------------ */
/*  Prüfen                                                             */
/* ------------------------------------------------------------------ */

/** Ist ein Wert leer (auch leere Arrays / false)? */
function feld_leer($wert): bool
{
    return $wert === null || $wert === '' || $wert === false || $wert === [];
}

/** Rohwert eines Feldes aus dem Formular in den gespeicherten Wert umwandeln. */
function feld_wert(array $feld, $roh)
{
    switch ($feld['typ']) {
        case 'multi':
            $liste = is_array($roh) ? $roh : [];
            return array_values(array_intersect(array_keys($feld['optionen']), $liste));
        case 'check':
            return !empty($roh);
        default:
            return is_string($roh) ? mb_substr(trim($roh), 0, 500) : '';
    }
}

/** Einzelnes Feld prüfen; liefert Fehlertext oder null. */
function feld_fehler(array $feld, $wert): ?string
{
    if (!empty($feld['pflicht']) && feld_leer($wert)) {
        return $feld['typ'] === 'check' ? 'bitte bestätigen' : 'bitte ausfüllen';
    }
    if (feld_leer($wert)) {
        return null;
    }
    return match ($feld['typ']) {
        'date'  => als_datum($wert) ? null : 'kein gültiges Datum',
        'time'  => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $wert) ? null : 'keine gültige Uhrzeit',
        'radio' => isset($feld['optionen'][$wert]) ? null : 'ungültige Auswahl',
        default => null,
    };
}

/**
 * Prüft die Formulardaten für einen Anlass.
 * Liefert [gespeicherte Daten je Abschnitt, Liste von Fehlermeldungen].
 */
function pruefe_antrag(string $anlass, array $post): array
{
    $daten = [];
    $fehler = [];
    foreach (ANLASS_ABSCHNITTE[$anlass] ?? [] as $abs) {
        $def = ABSCHNITTE[$abs];
        $nr = $def['nr'];
        $eingabe = is_array($post[$abs] ?? null) ? $post[$abs] : [];

        if (!empty($def['zeilen'])) {
            $zeilen = [];
            foreach (array_values($eingabe) as $roh) {
                if (!is_array($roh)) {
                    continue;
                }
                $zeile = [];
                foreach ($def['felder'] as $key => $feld) {
                    $zeile[$key] = feld_wert($feld, $roh[$key] ?? null);
                }
                if (count(array_filter($zeile, fn($w) => !feld_leer($w))) === 0) {
                    continue; // leere Zeile ignorieren
                }
                $n = count($zeilen) + 1;
                foreach ($def['felder'] as $key => $feld) {
                    if ($f = feld_fehler($feld, $zeile[$key])) {
                        $fehler[] = "$nr, {$def['zeile_label']} $n – {$feld['label']}: $f.";
                    }
                }
                if ($abs === 'tausch' && $zeile['art'] === 'tausch' && $zeile['tausch_mit'] === '') {
                    $fehler[] = "$nr, {$def['zeile_label']} $n – bitte angeben, mit wem getauscht wird.";
                }
                $zeilen[] = $zeile;
            }
            if (count($zeilen) < ($def['min'] ?? 0)) {
                $fehler[] = "$nr {$def['titel']}: bitte mindestens eine {$def['zeile_label']} angeben.";
            }
            $daten[$abs] = $zeilen;
            continue;
        }

        $werte = [];
        foreach ($def['felder'] as $key => $feld) {
            $werte[$key] = feld_wert($feld, $eingabe[$key] ?? null);
            if ($f = feld_fehler($feld, $werte[$key])) {
                $fehler[] = "$nr {$feld['label']}: $f.";
            }
        }
        // Ende nicht vor Beginn (bei gleichem Tag auch die Uhrzeit prüfen)
        if (isset($werte['beginn_datum'], $werte['ende_datum'])
            && als_datum($werte['beginn_datum']) && als_datum($werte['ende_datum'])) {
            $b = $werte['beginn_datum'] . ' ' . ($werte['beginn_zeit'] ?: '00:00');
            $e = $werte['ende_datum'] . ' ' . ($werte['ende_zeit'] ?: '23:59');
            if ($e < $b) {
                $fehler[] = "$nr Das Ende darf nicht vor dem Beginn liegen.";
            }
        }
        // 4.1 / 4.2: passende Art?
        if ($abs === 'veranstaltung' && $werte['variante'] !== '' && $werte['art'] !== ''
            && !in_array($werte['art'], VERANSTALTUNG_ARTEN[$werte['variante']] ?? [], true)) {
            $fehler[] = "$nr Die gewählte Art passt nicht zu „" . ABSCHNITTE['veranstaltung']['felder']['variante']['optionen'][$werte['variante']] . '“.';
        }
        $daten[$abs] = $werte;
    }
    return [$daten, $fehler];
}

/* ------------------------------------------------------------------ */
/*  Anzeigen                                                           */
/* ------------------------------------------------------------------ */

function datum_de(?string $iso, bool $mitTag = false): string
{
    if (!als_datum($iso)) {
        return '';
    }
    $ts = strtotime($iso);
    return ($mitTag ? WOCHENTAGE[(int)date('w', $ts)] . ', ' : '') . date('d.m.Y', $ts);
}

/** Lesbarer Text für einen gespeicherten Feldwert. */
function feld_text(array $feld, $wert): string
{
    if (feld_leer($wert)) {
        return '';
    }
    return match ($feld['typ']) {
        'date'  => datum_de($wert),
        'time'  => $wert . ' Uhr',
        'multi' => implode(', ', array_map(fn($k) => $feld['optionen'][$k] ?? $k, $wert)),
        'radio' => $feld['optionen'][$wert] ?? $wert,
        'check' => 'ja',
        default => (string)$wert,
    };
}

/**
 * Anzeige eines (nicht-tabellarischen) Abschnitts als Liste [Beschriftung => Text].
 * Uhrzeiten werden an das zugehörige Datum angehängt.
 */
function abschnitt_liste(string $abs, array $werte): array
{
    $felder = ABSCHNITTE[$abs]['felder'];
    $liste = [];
    foreach ($felder as $key => $feld) {
        if (isset($feld['zu'])) {
            continue; // wird beim Datum angezeigt
        }
        $label = $feld['label'];
        if ($abs === 'veranstaltung' && $key === 'ziel') {
            $label = ($werte['variante'] ?? '') === 'sonstige' ? 'Thema/Ort' : 'Ziel';
        }
        if ($key === 'grund' && $abs === 'abwesenheit') {
            $label = 'Grund der Verhinderung';
        }
        $text = feld_text($feld, $werte[$key] ?? null);
        foreach ($felder as $zKey => $zFeld) {
            if (($zFeld['zu'] ?? null) === $key && !feld_leer($werte[$zKey] ?? null)) {
                $text .= ', ' . feld_text($zFeld, $werte[$zKey]);
            }
        }
        if ($feld['typ'] === 'check') {
            $text = !empty($werte[$key]) ? 'bestätigt' : 'nicht bestätigt';
            $label = 'Info an freigesetzte Lehrkräfte';
        }
        $liste[$label] = $text !== '' ? $text : '–';
    }
    return $liste;
}

/** Bemerkung einer Tausch-/Verlegungszeile, z. B. "Tausch mit Weber am 05.09.2026, 3. U-Std". */
function tausch_bemerkung(array $z): string
{
    $art = ABSCHNITTE['tausch']['felder']['art']['optionen'][$z['art'] ?? ''] ?? '';
    $text = $art . (($z['art'] ?? '') === 'tausch' && $z['tausch_mit'] !== '' ? ' ' . $z['tausch_mit'] : '');
    if (!feld_leer($z['neu_datum'] ?? null)) {
        $text .= ' am ' . datum_de($z['neu_datum'], true);
    }
    if (($z['neu_ustd'] ?? '') !== '') {
        $text .= ', U-Std ' . $z['neu_ustd'];
    }
    return $text;
}

/* ------------------------------------------------------------------ */
/*  Zeitraum (für Liste, Sortierung, Dringlichkeit)                    */
/* ------------------------------------------------------------------ */

/** Zeitraum aus den Antragsdaten: ['von' => ?JJJJ-MM-TT, 'bis' => ?JJJJ-MM-TT]. */
function antrag_zeitraum(array $antrag): array
{
    $d = is_array($antrag['daten']) ? $antrag['daten'] : (json_decode((string)$antrag['daten'], true) ?: []);
    $von = $bis = null;
    foreach (['abwesenheit', 'klasse', 'veranstaltung'] as $abs) {
        if (isset($d[$abs]) && is_array($d[$abs])) {
            $von = als_datum($d[$abs]['beginn_datum'] ?? null);
            $bis = als_datum($d[$abs]['ende_datum'] ?? null);
            if ($von || $bis) {
                break;
            }
        }
    }
    // Ohne Abwesenheitsdaten: frühestes und spätestes Datum der Tausch-/Verlegungszeilen
    if (!$von && !$bis && !empty($d['tausch']) && is_array($d['tausch'])) {
        $daten = [];
        foreach ($d['tausch'] as $z) {
            foreach (['datum', 'neu_datum'] as $k) {
                if ($x = als_datum($z[$k] ?? null)) {
                    $daten[] = $x;
                }
            }
        }
        if ($daten) {
            [$von, $bis] = [min($daten), max($daten)];
        }
    }
    if ($von === null && $bis !== null) {
        [$von, $bis] = [$bis, null];   // nur Ende angegeben: als Einzeldatum behandeln
    }
    if ($bis !== null && $bis <= $von) {
        $bis = null;                   // gleicher Tag oder unplausibel: Einzeldatum
    }
    return ['von' => $von, 'bis' => $bis];
}

/**
 * Beginn und Ende für die Spalten "Von" / "Bis" – so wie eingegeben, inkl. Uhrzeit.
 * Anders als antrag_zeitraum() wird ein unplausibles Ende (vor dem Beginn) NICHT
 * verworfen, sondern angezeigt und markiert.
 * Liefert ['von', 'von_zeit', 'bis', 'bis_zeit', 'unplausibel'].
 */
function antrag_von_bis(array $antrag): array
{
    $d = is_array($antrag['daten']) ? $antrag['daten'] : (json_decode((string)$antrag['daten'], true) ?: []);
    $r = ['von' => null, 'von_zeit' => '', 'bis' => null, 'bis_zeit' => '', 'unplausibel' => false];
    foreach (['abwesenheit', 'klasse', 'veranstaltung'] as $abs) {
        $w = $d[$abs] ?? null;
        if (is_array($w) && (als_datum($w['beginn_datum'] ?? null) || als_datum($w['ende_datum'] ?? null))) {
            $r = ['von' => als_datum($w['beginn_datum'] ?? null), 'von_zeit' => (string)($w['beginn_zeit'] ?? ''),
                  'bis' => als_datum($w['ende_datum'] ?? null), 'bis_zeit' => (string)($w['ende_zeit'] ?? ''), 'unplausibel' => false];
            break;
        }
    }
    // Ohne Abwesenheitsdaten: frühestes/spätestes Datum der Tausch-/Verlegungszeilen
    if (!$r['von'] && !$r['bis']) {
        $z = antrag_zeitraum($antrag);
        $r['von'] = $z['von'];
        $r['bis'] = $z['bis'] ?? $z['von'];
    }
    if ($r['von'] && $r['bis']) {
        $r['unplausibel'] = ($r['bis'] . ' ' . ($r['bis_zeit'] ?: '23:59')) < ($r['von'] . ' ' . ($r['von_zeit'] ?: '00:00'));
    }
    return $r;
}

/* ------------------------------------------------------------------ */
/*  Bezeichnungen der Ablaufschritte (wie im Papierformular)           */
/* ------------------------------------------------------------------ */

/**
 * Was eine Stufe tut: AL zeichnet ab, StSL nimmt zur Kenntnis, die letzte Stufe genehmigt.
 * Liefert ['button' => 'Zur Kenntnis nehmen', 'partizip' => 'zur Kenntnis genommen', 'nomen' => 'Kenntnisnahme'].
 */
function stufen_aktion(string $stufe, bool $letzte): array
{
    if ($letzte) {
        return ['button' => 'Genehmigen', 'partizip' => 'genehmigt', 'nomen' => 'Genehmigung'];
    }
    if ($stufe === 'StSL') {
        return ['button' => 'Zur Kenntnis nehmen', 'partizip' => 'zur Kenntnis genommen', 'nomen' => 'Kenntnisnahme'];
    }
    return ['button' => 'Abzeichnen', 'partizip' => 'abgezeichnet', 'nomen' => 'Abzeichnung'];
}

/** Text für einen Protokolleintrag. */
function log_text(string $aktion, ?string $stufe): string
{
    if ($aktion === 'abgezeichnet' && $stufe === 'StSL') {
        return 'Kenntnis genommen';
    }
    return LOG_LABELS[$aktion] ?? $aktion;
}
