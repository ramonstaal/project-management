<?php
declare(strict_types=1);
require_once __DIR__ . '/projecten.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/pdf.php';

/** Tekst zonder stuurtekens, met gewone cijfers in plaats van Perzische of Arabische. */
function schoon(mixed $v, int $max, bool $regels = false): string {
    $s = str_replace("\r\n", "\n", mb_scrub(tekst($v)));
    $s = preg_replace($regels ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F\s]+/u', ' ', $s);
    $s = str_replace(['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'], [...range(0, 9), ...range(0, 9)], $s);
    return trim(mb_substr($s, 0, $max));
}
function heel(mixed $v, int $min, int $max): ?int { return is_int($v) && $v >= $min && $v <= $max ? $v : null; }
function datum(mixed $v): string { return is_string($v) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : date('Y-m-d'); }

function schone_offerte(array $in): array {
    $klant = is_array($in['klant'] ?? null) ? $in['klant'] : [];
    $regels = [];
    foreach (array_slice(is_array($in['regels'] ?? null) ? $in['regels'] : [], 0, 200) as $r) {
        if (!is_array($r)) continue;
        $regels[] = [
            'omschrijving' => schoon($r['omschrijving'] ?? '', 500, true),
            'aantal' => heel($r['aantal'] ?? null, 0, 10_000_000) ?? 100,
            'eenheid' => in_array($r['eenheid'] ?? '', EENHEDEN, true) ? $r['eenheid'] : 'stuk',
            'prijs' => heel($r['prijs'] ?? null, -100_000_000, 100_000_000), // null = nog niet ingevuld
            'btw' => in_array($r['btw'] ?? null, BTW, true) ? $r['btw'] : 21,
        ];
    }
    return [
        'klant' => ['naam' => schoon($klant['naam'] ?? '', 120), 'adres' => schoon($klant['adres'] ?? '', 120), 'postcode_plaats' => schoon($klant['postcode_plaats'] ?? '', 120),
            'email' => schoon($klant['email'] ?? '', 200), 'telefoon' => schoon($klant['telefoon'] ?? '', 30)],
        'titel' => schoon($in['titel'] ?? '', 120),
        'inleiding' => schoon($in['inleiding'] ?? '', 3000, true),
        'voorwaarden' => schoon($in['voorwaarden'] ?? '', 5000, true),
        'datum' => datum($in['datum'] ?? null),
        'geldig_dagen' => heel($in['geldig_dagen'] ?? null, 1, 365) ?? 30,
        'regels' => $regels,
    ];
}

/** Een factuur heeft dezelfde opbouw als een offerte, met erbij wanneer het werk is gedaan. geldig_dagen is dan de betaaltermijn. */
function schoon_document(string $soort, array $in): array {
    return schone_offerte($in) + ($soort === 'factuur' ? ['uitgevoerd' => schoon($in['uitgevoerd'] ?? '', 80)] : []);
}

/** Leest een rij uit de database. Of een factuur een aanbetaling is, staat vast en komt dus niet uit de invoer. */
function lees_document(string $soort, array $r): array {
    return schoon_document($soort, json_decode($r['data'], true) ?: []) + ['aanbetaling' => $r['aanbetaling'] ?? null];
}

function regel_bedrag(array $r): int { return (int) round($r['aantal'] * (int) $r['prijs'] / 100); }

/** Bedrag zonder btw per btw-tarief. */
function per_btw(array $regels): array {
    $per = [];
    foreach ($regels as $r) $per[$r['btw']] = ($per[$r['btw']] ?? 0) + regel_bedrag($r);
    krsort($per);
    return $per;
}

/** Maakt van bedragen per btw-tarief factuurregels, zodat ook bij twee tarieven de btw klopt. */
function regels_per_btw(array $per, string $omschrijving): array {
    $per = array_filter($per);
    return array_map(fn($bedrag, $btw) => ['omschrijving' => $omschrijving . (count($per) > 1 ? ", deel met $btw% btw" : ''), 'aantal' => 100, 'eenheid' => 'vast', 'prijs' => $bedrag, 'btw' => $btw], $per, array_keys($per));
}

function totalen(array $o): array {
    $per = per_btw($o['regels']);
    $btw = array_map(fn($som, $tarief) => (int) round($som * $tarief / 100), $per, array_keys($per));
    $btw = array_combine(array_keys($per), $btw);
    $sub = array_sum($per);
    return ['sub' => $sub, 'btw' => $btw, 'totaal' => $sub + array_sum($btw)];
}

/** Wat er nog mist voordat de offerte of factuur weg kan. */
function mist_document(string $soort, array $o): ?string {
    $b = bedrijf();
    if ($o['klant']['naam'] === '') return 'geen_naam';
    if ($soort === 'factuur') { // verplicht op een factuur
        if ($o['klant']['adres'] === '' || $o['klant']['postcode_plaats'] === '') return 'geen_adres';
        if ($o['uitgevoerd'] === '' && !($o['aanbetaling'] ?? null)) return 'geen_uitgevoerd';
        foreach (['naam', 'adres', 'postcode_plaats', 'kvk', 'btw_nr', 'iban'] as $k) if ($b[$k] === '') return 'bedrijf_leeg';
    }
    if (!$o['regels']) return 'geen_regels';
    foreach ($o['regels'] as $r) if ($r['prijs'] === null || $r['omschrijving'] === '') return 'regel_leeg';
    $teksten = [...array_values($o['klant']), $o['titel'], $o['inleiding'], $o['voorwaarden'], $o['uitgevoerd'] ?? '', ...array_column($o['regels'], 'omschrijving'), ...array_map('strval', array_values($b))];
    foreach ($teksten as $t) if (!Pdf::past($t)) return 'niet_nederlands';
    return null;
}

function euro(int $c): string { return ($c < 0 ? '-' : '') . '€ ' . number_format(abs($c) / 100, 2, ',', '.'); }
function getal_nl(int $honderdsten): string { return rtrim(rtrim(number_format($honderdsten / 100, 2, ',', '.'), '0'), ','); }
function datum_nl(string $d, int $erbij = 0): string { $t = strtotime("$d +$erbij days"); return date('j', $t) . ' ' . MAANDEN[date('n', $t) - 1] . ' ' . date('Y', $t); }

function logo_jpeg(): array {
    $logo = imagecreatefromwebp(__DIR__ . '/../img/logo.webp');
    [$b, $h] = [imagesx($logo), imagesy($logo)];
    $wit = imagecreatetruecolor($b, $h);
    imagefill($wit, 0, 0, imagecolorallocate($wit, 255, 255, 255));
    imagecopy($wit, $logo, 0, 0, 0, 0, $b, $h);
    ob_start();
    imagejpeg($wit, null, 94);
    return [ob_get_clean(), $b, $h];
}

/** $credit is het nummer van de factuur die wordt teruggedraaid. */
function document_pdf(string $soort, string $nummer, array $o, ?string $credit = null): string {
    $b = bedrijf();
    $factuur = $soort === 'factuur';
    $naam = $credit ? 'Creditfactuur' : ($factuur ? (($o['aanbetaling'] ?? null) ? 'Aanbetalingsfactuur' : 'Factuur') : 'Offerte');
    $pdf = new Pdf("$naam $nummer");
    [$L, $R, $onder, $zacht] = [48, Pdf::B - 48, Pdf::H - 72, '565653'];
    $y = 0;
    $ruimte = function (float $h, ?callable $kop = null) use ($pdf, &$y, $onder) {
        if ($y + $h <= $onder) return;
        $pdf->pagina();
        $y = 64;
        if ($kop) $kop();
    };
    $alinea = function (string $s, float $maat, float $hoogte, string $kleur, float $breedte) use ($pdf, &$y, $ruimte, $L) {
        foreach (Pdf::regels($s, $breedte, $maat) as $r) { $ruimte($hoogte); $y += $hoogte; $pdf->tekst($L, $y, $r, $maat, false, $kleur); }
    };

    // Briefhoofd, met de schuine snede uit het logo in de hoek
    $pdf->vlak([[Pdf::B - 72, 0], [Pdf::B - 32, 0], [Pdf::B, 32], [Pdf::B, 72]], 'f77f00');
    $pdf->logo(...[...logo_jpeg(), $L, 48, 144]);
    $y = 58;
    foreach (array_filter([$b['naam'], $b['adres'], $b['postcode_plaats'], $b['telefoon'], $b['email'], $b['kvk'] ? "KvK {$b['kvk']}" : '',
        $b['btw_nr'] ? "Btw {$b['btw_nr']}" : '', $b['iban'] ? "IBAN {$b['iban']}" : '']) as $i => $r) {
        $pdf->tekst($R, $y, $r, 9, $i === 0, $i === 0 ? '2b2b2b' : $zacht, true);
        $y += 13;
    }

    // Klant en gegevens van de offerte
    $y = $boven = max($y + 24, 176);
    foreach (array_filter([$o['klant']['naam'], $o['klant']['adres'], $o['klant']['postcode_plaats'], $o['klant']['email'], $o['klant']['telefoon']]) as $i => $r) {
        foreach (Pdf::regels($r, 250, 10, $i === 0) as $deel) { $pdf->tekst($L, $y, $deel, 10, $i === 0); $y += 15; }
    }
    $links = $y;
    $y = $boven;
    $uiterlijk = datum_nl($o['datum'], $o['geldig_dagen']);
    $meta = $factuur
        ? ['Factuurnummer' => $nummer, 'Factuurdatum' => datum_nl($o['datum'])] + ($credit ? ['Hoort bij factuur' => $credit] : ['Betalen voor of op' => $uiterlijk]) + ($o['uitgevoerd'] !== '' ? ['Uitgevoerd' => $o['uitgevoerd']] : [])
        : ['Offertenummer' => $nummer, 'Datum' => datum_nl($o['datum']), 'Geldig tot en met' => $uiterlijk];
    foreach ($meta as $k => $v) {
        $pdf->tekst(340, $y, $k, 10, false, $zacht);
        foreach (Pdf::regels($v, 112, 10) as $deel) { $pdf->tekst($R, $y, $deel, 10, false, '2b2b2b', true); $y += 15; }
    }

    $y = max($links, $y) + 28;
    foreach (Pdf::regels($o['titel'] !== '' ? "$naam voor {$o['titel']}" : $naam, $R - $L, 20, true) as $r) { $pdf->tekst($L, $y, $r, 20, true); $y += 25; }
    $y -= 13;
    if ($o['inleiding'] !== '') $alinea($o['inleiding'], 10, 15, $zacht, 430);
    $y += 32;

    // Regels
    $kop = function () use ($pdf, &$y, $L, $R, $zacht) {
        $pdf->tekst($L, $y, 'Omschrijving', 9, false, $zacht);
        foreach ([[352, 'Aantal'], [432, 'Prijs'], [470, 'Btw'], [$R, 'Bedrag']] as [$x, $t]) $pdf->tekst($x, $y, $t, 9, false, $zacht, true);
        $pdf->lijn($L, $y + 8, $R, '2b2b2b', 1);
        $y += 8;
    };
    $ruimte(60);
    $kop();
    foreach ($o['regels'] as $r) {
        $delen = Pdf::regels($r['omschrijving'], 232, 10);
        $ruimte(min(count($delen), 40) * 14 + 14, $kop);
        $y += 18;
        $pdf->tekst(352, $y, $r['eenheid'] === 'vast' && $r['aantal'] === 100 ? 'vast' : getal_nl($r['aantal']) . ($r['eenheid'] === 'vast' ? ' x' : " {$r['eenheid']}"), 10, false, '2b2b2b', true);
        $pdf->tekst(432, $y, $r['prijs'] === null ? '-' : euro($r['prijs']), 10, false, '2b2b2b', true);
        $pdf->tekst(470, $y, "{$r['btw']}%", 10, false, $zacht, true);
        $pdf->tekst($R, $y, $r['prijs'] === null ? '-' : euro(regel_bedrag($r)), 10, false, '2b2b2b', true);
        foreach ($delen as $i => $d) { if ($i) $y += 14; $pdf->tekst($L, $y, $d, 10); }
        $y += 10;
        $pdf->lijn($L, $y, $R);
    }

    // Totaal
    $t = totalen($o);
    $ruimte(70 + 16 * count($t['btw']));
    $y += 24;
    $pdf->tekst(340, $y, 'Totaal exclusief btw', 10, false, $zacht);
    $pdf->tekst($R, $y, euro($t['sub']), 10, false, '2b2b2b', true);
    foreach ($t['btw'] as $tarief => $bedrag) {
        $y += 16;
        $pdf->tekst(340, $y, "Btw $tarief%", 10, false, $zacht);
        $pdf->tekst($R, $y, euro($bedrag), 10, false, '2b2b2b', true);
    }
    $y += 12;
    $pdf->lijn(340, $y, $R, '2b2b2b', 1);
    $y += 20;
    $pdf->tekst(340, $y, 'Totaal inclusief btw', 11, true);
    $pdf->tekst($R, $y, euro($t['totaal']), 13, true, '2b2b2b', true);

    if ($o['voorwaarden'] !== '') {
        $y += 36;
        $ruimte(40);
        $pdf->tekst($L, $y, 'Voorwaarden', 11, true);
        $y += 4;
        $alinea($o['voorwaarden'], 9, 13.5, $zacht, $R - $L);
    }

    if ($factuur) {
        $y += 36;
        $betaal = $t['totaal'] === 0 ? 'Je hoeft niets meer te betalen.' : ($t['totaal'] < 0 ? 'Je krijgt ' . euro(-$t['totaal']) . ' terug, of dit bedrag wordt verrekend met een openstaande factuur.'
            : 'Maak ' . euro($t['totaal']) . " uiterlijk $uiterlijk over op {$b['iban']} op naam van {$b['naam']}. Vermeld factuurnummer $nummer bij je betaling.");
        $delen = Pdf::regels($betaal, 430, 10);
        $ruimte(20 + 15 * count($delen));
        $pdf->tekst($L, $y, $t['totaal'] < 0 ? 'Terugbetaling' : 'Betaling', 11, true);
        $y += 3;
        foreach ($delen as $d) { $y += 15; $pdf->tekst($L, $y, $d, 10, false, $zacht); }
    } else {
        // Akkoord
        $y += 40;
        $ruimte(76);
        $pdf->tekst($L, $y, 'Voor akkoord', 11, true);
        $y += 48;
        foreach ([[$L, 'Naam'], [220, 'Datum'], [340, 'Handtekening']] as $i => [$x, $label]) {
            $pdf->lijn($x, $y, [196, 316, $R][$i], '878782');
            $pdf->tekst($x, $y + 14, $label, 9, false, $zacht);
        }
    }

    for ($i = 0, $n = $pdf->aantal(); $i < $n; $i++) {
        $pdf->tekst($L, Pdf::H - 32, "{$b['naam']}, " . mb_strtolower($naam) . " $nummer", 8.5, false, $zacht, false, $i);
        $pdf->tekst($R, Pdf::H - 32, 'Pagina ' . ($i + 1) . " van $n", 8.5, false, $zacht, true, $i);
    }
    return $pdf->uit();
}
