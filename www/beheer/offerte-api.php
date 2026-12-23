<?php
declare(strict_types=1);
// Acties voor aanvragen, offertes, facturen, prijzen en bedrijfsgegevens. Wordt door api.php geladen, na de controle van het inloggen.
require_once __DIR__ . '/../inc/offerte.php';
require_once __DIR__ . '/../inc/mail.php';
require_once __DIR__ . '/../inc/bijlagen.php';

function aanvraag_uit(array $a): array {
    $a['soort'] = json_decode($a['soort'], true) ?: [];
    $a['bijlagen'] = sql('SELECT id, naam, type FROM bijlagen WHERE aanvraag_id = ? ORDER BY id', [$a['id']])->fetchAll();
    return $a;
}
function onderdelen(?int $id = null): array {
    $namen = [];
    foreach (sql('SELECT * FROM onderdeel_vertalingen') as $v) $namen[$v['onderdeel_id']][$v['taal']] = $v['naam'];
    $rijen = $id ? sql('SELECT * FROM onderdelen WHERE id = ?', [$id]) : sql('SELECT * FROM onderdelen ORDER BY id');
    return array_map(fn($o) => $o + ['vertalingen' => (object) ($namen[$o['id']] ?? [])], $rijen->fetchAll());
}
const TABEL = ['offerte' => 'offertes', 'factuur' => 'facturen'];

function haal(string $soort, mixed $id): array {
    return sql('SELECT * FROM ' . TABEL[$soort] . ' WHERE id = ?', [is_int($id) ? $id : 0])->fetch() ?: fout('document_weg', 404);
}
function document_uit(string $soort, array $r): array {
    $o = lees_document($soort, $r);
    unset($r['data']);
    if ($soort === 'factuur') {
        $r['credit_nummer'] = $r['credit_van'] ? (haal('factuur', $r['credit_van'])['nummer'] ?? null) : null;
        $r['betalen_voor'] = $r['definitief'] ? strtotime("{$o['datum']} +{$o['geldig_dagen']} days") : null;
    }
    return $r + ['soort' => $soort, 'totaal' => totalen($o)['totaal'], 'mist' => mist_document($soort, $o)] + $o;
}
function naar_json(array $data): string { return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); }
/** Het volgende nummer van dit jaar, bijvoorbeeld 2026-001. Offertes en facturen tellen apart. */
function volgend_nummer(string $teller): string {
    $jaar = date('Y');
    $n = instelling("{$teller}_$jaar", 0) + 1;
    zet_instelling("{$teller}_$jaar", $n);
    return sprintf('%s-%03d', $jaar, $n);
}
function volgende_factuur(): int { return instelling('factuur_' . date('Y'), 0) + 1; }

function maak_definitief(array $r): void {
    $o = lees_document('factuur', $r);
    if ($mist = mist_document('factuur', $o)) fout($mist, 422);
    $o['datum'] = date('Y-m-d');
    $credit = $r['credit_van'] ? haal('factuur', $r['credit_van'])['nummer'] : null;
    maak_map(PRIVE . '/facturen', 0700);
    // Mislukt er iets, dan gaat ook het nummer terug: de reeks moet zonder gaten doorlopen
    db()->exec('BEGIN IMMEDIATE');
    try {
        $nummer = volgend_nummer('factuur');
        $bestand = PRIVE . "/facturen/$nummer.pdf";
        if (file_exists($bestand)) throw new RuntimeException("Factuur $nummer bestaat al");
        sql('UPDATE facturen SET nummer = ?, data = ?, definitief = ? WHERE id = ? AND definitief IS NULL', [$nummer, naar_json($o), time(), $r['id']]);
        if (file_put_contents($bestand, document_pdf('factuur', $nummer, $o, $credit)) === false) throw new RuntimeException('Factuur bewaren mislukt');
        db()->exec('COMMIT');
    } catch (Throwable $e) { db()->exec('ROLLBACK'); throw $e; }
}

/** Facturen bij een offerte die nog gelden: geen creditfactuur en niet gecrediteerd. */
function geldige_facturen(int $offerte, bool $aanbetaling): array {
    return sql('SELECT * FROM facturen f WHERE offerte_id = ? AND credit_van IS NULL AND aanbetaling IS ' . ($aanbetaling ? 'NOT ' : '') . 'NULL
        AND NOT EXISTS (SELECT 1 FROM facturen c WHERE c.credit_van = f.id AND c.definitief IS NOT NULL) ORDER BY id', [$offerte])->fetchAll();
}
/** Regels voor een aanbetaling van $procent van de offerte. */
function aanbetaling_regels(array $offerte, int $procent): array {
    $o = lees_document('offerte', $offerte);
    if (!$o['regels']) fout('geen_regels', 422);
    if (in_array(null, array_column($o['regels'], 'prijs'), true)) fout('regel_leeg', 422);
    if (totalen($o)['totaal'] <= 0) fout('geen_bedrag', 422);
    if (geldige_facturen($offerte['id'], false)) fout('al_factuur', 409);
    if (array_sum(array_column(geldige_facturen($offerte['id'], true), 'aanbetaling')) + $procent > 100) fout('boven_100', 422);
    return regels_per_btw(array_map(fn($som) => (int) round($som * $procent / 100), per_btw($o['regels'])), "Aanbetaling van $procent% op offerte {$offerte['nummer']}");
}
/** Regels die eerdere aanbetalingen van de eindfactuur afhalen. */
function verrekening(int $offerte): array {
    $regels = [];
    foreach (geldige_facturen($offerte, true) as $f) {
        // Zolang een aanbetaling of de creditfactuur ervan een concept is, staat niet vast wat eraf moet
        if (!$f['definitief'] || sql('SELECT 1 FROM facturen WHERE credit_van = ?', [$f['id']])->fetch()) fout('concept_aanbetaling', 409);
        $per = array_map(fn($som) => -$som, per_btw(lees_document('factuur', $f)['regels']));
        array_push($regels, ...regels_per_btw($per, "Al gefactureerd met aanbetalingsfactuur {$f['nummer']}"));
    }
    return $regels;
}

/** Alles wat offertes en facturen delen. */
function document_actie(string $soort, string $actie, array $in): never {
    $tabel = TABEL[$soort];
    $factuur = $soort === 'factuur';
    $b = bedrijf();

    if ($actie === 'nieuw') {
        if ($factuur) {
            $offerte = is_int($in['offerte'] ?? null) ? haal('offerte', $in['offerte']) : null;
            $credit = is_int($in['credit'] ?? null) ? haal('factuur', $in['credit']) : null;
            $procent = isset($in['aanbetaling']) ? (heel($in['aanbetaling'], 1, 100) ?? fout('procent', 422)) : null;
            if ($procent && !$offerte) fout('verzoek');
            if ($credit && (!$credit['definitief'] || $credit['credit_van'])) fout('verzoek');
            $van = $credit ?? $offerte;
            $data = $van ? json_decode($van['data'], true) : [];
            if ($credit) foreach ($data['regels'] as &$regel) $regel['prijs'] = -$regel['prijs'];
            unset($regel);
            if ($procent) $data['regels'] = aanbetaling_regels($offerte, $procent);
            elseif ($offerte) array_push($data['regels'], ...verrekening($offerte['id']));
            $data = schoon_document($soort, ['inleiding' => '', 'voorwaarden' => '', 'datum' => null, 'geldig_dagen' => $b['betaal_dagen']] + $data);
            sql('INSERT INTO facturen (offerte_id, aanbetaling, credit_van, data, gemaakt, gewijzigd) VALUES (?, ?, ?, ?, ?, ?)', [$offerte['id'] ?? $credit['offerte_id'] ?? null, $procent ?? $credit['aanbetaling'] ?? null, $credit['id'] ?? null, naar_json($data), time(), time()]);
        } else {
            $a = is_int($in['aanvraag'] ?? null) ? (sql('SELECT * FROM aanvragen WHERE id = ?', [$in['aanvraag']])->fetch() ?: null) : null;
            $soorten = $a ? array_map(fn($s) => $s === 'Wc' ? 'wc' : mb_strtolower($s), array_diff(json_decode($a['soort'], true) ?: [], ['Iets anders'])) : [];
            $data = schone_offerte([
                'klant' => $a ? ['naam' => $a['naam'], 'postcode_plaats' => $a['plaats'], 'email' => $a['email'], 'telefoon' => $a['telefoon']] : [],
                'titel' => implode(', ', $soorten), 'voorwaarden' => $b['voorwaarden'], 'geldig_dagen' => $b['geldig_dagen'],
            ]);
            // Een offertenummer komt nooit terug, ook niet als de offerte wordt verwijderd
            sql('INSERT INTO offertes (nummer, aanvraag_id, data, gemaakt, gewijzigd) VALUES (?, ?, ?, ?, ?)', [volgend_nummer('nummer'), $a['id'] ?? null, naar_json($data), time(), time()]);
        }
        klaar(['document' => document_uit($soort, haal($soort, (int) db()->lastInsertId()))]);
    }

    $r = haal($soort, $in['id'] ?? null);
    $vast = $factuur && $r['definitief'];
    $antwoord = fn() => klaar(['document' => document_uit($soort, haal($soort, $r['id']))]);

    switch ($actie) {
        case 'opslaan':
            if ($vast) fout('vast', 409);
            $data = naar_json(schoon_document($soort, is_array($in['document'] ?? null) ? $in['document'] : fout('verzoek')));
            if ($data !== $r['data']) sql("UPDATE $tabel SET data = ?, gewijzigd = ? WHERE id = ?", [$data, time(), $r['id']]);
            $antwoord();

        case 'weg':
            if ($vast) fout('vast', 409);
            if (!$factuur) {
                foreach (glob(PRIVE . "/offertes/{$r['nummer']}_*.pdf") ?: [] as $f) {
                    maak_map(PRIVE . '/prullenbak/offertes', 0700);
                    rename($f, PRIVE . '/prullenbak/offertes/' . basename($f));
                }
                sql('UPDATE facturen SET offerte_id = NULL WHERE offerte_id = ?', [$r['id']]);
            }
            sql("DELETE FROM $tabel WHERE id = ?", [$r['id']]);
            klaar(['ok' => true]);

        case 'definitief':
            if (!$factuur) fout('verzoek');
            if (!$vast) maak_definitief($r);
            $antwoord();

        case 'betaald':
            if (!$vast) fout('verzoek');
            sql('UPDATE facturen SET betaald = ? WHERE id = ?', [($in['betaald'] ?? false) === true ? time() : null, $r['id']]);
            $antwoord();

        case 'verstuur':
            $o = lees_document($soort, $r);
            if ($factuur && !$vast) fout('niet_definitief', 422);
            if (!$factuur && ($mist = mist_document($soort, $o))) fout($mist, 422);
            // Het adres van een definitieve factuur mag bij het versturen nog anders zijn, de factuur zelf niet
            $naar = $factuur ? schoon($in['naar'] ?? $o['klant']['email'], 200) : $o['klant']['email'];
            if (!filter_var($naar, FILTER_VALIDATE_EMAIL)) fout('geen_email', 422);
            $onderwerp = schoon($in['onderwerp'] ?? '', 150);
            $bericht = schoon($in['bericht'] ?? '', 5000, true);
            if ($onderwerp === '' || $bericht === '') fout('bericht_leeg', 422);
            if ($factuur) {
                $pdf = file_get_contents(PRIVE . "/facturen/{$r['nummer']}.pdf");
                if ($pdf === false) throw new RuntimeException('Factuur niet gevonden');
            } else {
                // Bewaar precies wat de klant krijgt
                $pdf = document_pdf($soort, $r['nummer'], $o);
                maak_map(PRIVE . '/offertes', 0700);
                $kopie = PRIVE . "/offertes/{$r['nummer']}_" . date('Ymd-His') . '.pdf';
                if (file_put_contents($kopie, $pdf) === false) throw new RuntimeException('Offerte bewaren mislukt');
            }
            if (!stuur_mail($naar, $onderwerp, $bericht, 'Nima Projects', bijlagen: [[ucfirst($soort) . "-{$r['nummer']}.pdf", $pdf, 'application/pdf']], kopie: true)) {
                if (!$factuur) unlink($kopie);
                fout('mail', 502);
            }
            sql("UPDATE $tabel SET verstuurd = ?, verstuurd_naar = ? WHERE id = ?", [time(), $naar, $r['id']]);
            $antwoord();
    }
    fout('verzoek', 404);
}

function offerte_actie(string $actie, array $in): void {
    if (preg_match('/^(offerte|factuur)_(\w+)$/', $actie, $m)) document_actie($m[1], $m[2], $in);
    switch ($actie) {
        case 'aanbod':
            klaar([
                'aanvragen' => array_map('aanvraag_uit', sql('SELECT * FROM aanvragen ORDER BY id DESC')->fetchAll()),
                'offertes' => array_map(fn($r) => document_uit('offerte', $r), sql('SELECT * FROM offertes ORDER BY id DESC')->fetchAll()),
                'facturen' => array_map(fn($r) => document_uit('factuur', $r), sql('SELECT * FROM facturen ORDER BY id DESC')->fetchAll()),
                'volgende_factuur' => volgende_factuur(),
                'onderdelen' => onderdelen(),
                'bedrijf' => bedrijf(), 'eenheden' => EENHEDEN, 'btw' => BTW,
            ]);

        case 'aanvraag_gezien':
            sql('UPDATE aanvragen SET gezien = 1 WHERE id = ?', [(int) ($in['id'] ?? 0)]);
            klaar(['ok' => true]);

        case 'aanvraag_weg':
            sql('UPDATE offertes SET aanvraag_id = NULL WHERE aanvraag_id = ?', [(int) ($in['id'] ?? 0)]);
            sql('DELETE FROM bijlagen WHERE aanvraag_id = ?', [(int) ($in['id'] ?? 0)]);
            sql('DELETE FROM aanvragen WHERE id = ?', [(int) ($in['id'] ?? 0)]);
            wis_map(BIJLAGEN . '/' . (int) ($in['id'] ?? 0));
            klaar(['ok' => true]);

        case 'onderdeel_opslaan':
            $o = is_array($in['onderdeel'] ?? null) ? $in['onderdeel'] : fout('verzoek');
            $w = [in_array($o['soort'] ?? '', ['Algemeen', ...DIENSTEN], true) ? $o['soort'] : 'Algemeen', schoon($o['naam'] ?? '', 200),
                in_array($o['eenheid'] ?? '', EENHEDEN, true) ? $o['eenheid'] : 'stuk', heel($o['prijs'] ?? null, 0, 100_000_000), in_array($o['btw'] ?? null, BTW, true) ? $o['btw'] : 21];
            if ($w[1] === '') fout('naam_leeg', 422);
            if (is_int($o['id'] ?? null)) {
                if (!sql('UPDATE onderdelen SET soort = ?, naam = ?, eenheid = ?, prijs = ?, btw = ? WHERE id = ?', [...$w, $id = $o['id']])->rowCount()) fout('anders', 404);
            } else {
                sql('INSERT INTO onderdelen (soort, naam, eenheid, prijs, btw) VALUES (?, ?, ?, ?, ?)', $w);
                $id = (int) db()->lastInsertId();
            }
            foreach (is_array($o['vertalingen'] ?? null) ? $o['vertalingen'] : [] as $taal => $naam) {
                if ($taal === 'nl' || !in_array($taal, TALEN, true)) continue;
                $naam = schoon($naam, 200);
                if ($naam === '') sql('DELETE FROM onderdeel_vertalingen WHERE onderdeel_id = ? AND taal = ?', [$id, $taal]);
                else sql('INSERT INTO onderdeel_vertalingen VALUES (?, ?, ?) ON CONFLICT (onderdeel_id, taal) DO UPDATE SET naam = excluded.naam', [$id, $taal, $naam]);
            }
            klaar(['onderdeel' => onderdelen($id)[0]]);

        case 'onderdeel_weg':
            sql('DELETE FROM onderdeel_vertalingen WHERE onderdeel_id = ?', [(int) ($in['id'] ?? 0)]);
            sql('DELETE FROM onderdelen WHERE id = ?', [(int) ($in['id'] ?? 0)]);
            klaar(['ok' => true]);

        case 'taal_opslaan':
            zet_instelling('talen', ['aan' => ($in['aan'] ?? false) === true, 'standaard' => in_array($in['standaard'] ?? '', TALEN, true) ? $in['standaard'] : 'nl']);
            klaar(['talen' => talen()]);

        case 'bedrijf_opslaan':
            $b = is_array($in['bedrijf'] ?? null) ? $in['bedrijf'] : fout('verzoek');
            $nieuw = [];
            foreach (BEDRIJF as $k => $std) $nieuw[$k] = is_int($std) ? (heel($b[$k] ?? null, 1, $k === 'aanbetaling' ? 100 : 365) ?? $std) : schoon($b[$k] ?? '', $k === 'voorwaarden' ? 5000 : 120, $k === 'voorwaarden');
            // Wie al eerder facturen maakte, kan verder tellen. Terug kan niet, dan zouden nummers dubbel voorkomen.
            $volgende = heel($in['volgende_factuur'] ?? null, 1, 99999) ?? volgende_factuur();
            if ($volgende < volgende_factuur()) fout('nummer_laag', 422);
            zet_instelling('factuur_' . date('Y'), $volgende - 1);
            zet_instelling('bedrijf', $nieuw);
            klaar(['bedrijf' => bedrijf(), 'volgende_factuur' => volgende_factuur()]);
    }
}
