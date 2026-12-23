<?php
// Leest projecten uit de map projecten/. Elke submap is een project met foto's en een project.json.
declare(strict_types=1);

const PROJECTEN = __DIR__ . '/../projecten';
const MAANDEN = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function tekst(mixed $v): string { return is_scalar($v) ? trim((string) $v) : ''; }

function project_mappen(): array {
    return array_values(array_filter(scandir(PROJECTEN) ?: [],
        fn($m) => $m[0] !== '.' && is_dir(PROJECTEN . "/$m")));
}

function ruwe_data(string $map): array {
    $data = json_decode((string) @file_get_contents(PROJECTEN . "/$map/project.json"), true);
    return is_array($data) ? $data : [];
}

function lees_project(string $map): array {
    $d = ruwe_data($map);
    $bestanden = array_values(array_filter(scandir(PROJECTEN . "/$map") ?: [],
        fn($f) => $f[0] !== '.' && preg_match('/\.(jpe?g|png|webp)$/i', $f)));
    natcasesort($bestanden);

    // Eerst de volgorde uit project.json, daarna foto's die daar niet in staan
    $fotos = [];
    foreach (is_array($d['fotos'] ?? null) ? $d['fotos'] : [] as $f) {
        $naam = tekst(is_array($f) ? ($f['bestand'] ?? '') : $f);
        if (in_array($naam, $bestanden, true)) {
            $fotos[$naam] = ['bestand' => $naam, 'omschrijving' => is_array($f) ? tekst($f['omschrijving'] ?? '') : ''];
        }
    }
    foreach ($bestanden as $naam) $fotos[$naam] ??= ['bestand' => $naam, 'omschrijving' => ''];

    $periode = is_array($d['periode'] ?? null) ? $d['periode'] : ['van' => $d['periode'] ?? ''];
    $bron = is_array($d['bron'] ?? null) ? $d['bron'] : [];
    return [
        'id' => $map,
        'titel' => tekst($d['titel'] ?? ''),
        'beschrijving' => tekst($d['beschrijving'] ?? ''),
        'dienst' => tekst($d['dienst'] ?? ''),
        'plaats' => tekst($d['plaats'] ?? ''),
        'periode' => ['van' => tekst($periode['van'] ?? ''), 'tot' => tekst($periode['tot'] ?? '')],
        'zichtbaar' => ($d['zichtbaar'] ?? true) !== false,
        'volgorde' => is_numeric($d['volgorde'] ?? null) ? (int) $d['volgorde'] : 0,
        'bron' => ['taal' => tekst($bron['taal'] ?? '') ?: 'fa', 'titel' => tekst($bron['titel'] ?? ''), 'beschrijving' => tekst($bron['beschrijving'] ?? '')],
        'fotos' => array_values($fotos),
    ];
}

function alle_projecten(bool $ook_verborgen = false): array {
    $lijst = array_map('lees_project', project_mappen());
    if (!$ook_verborgen) $lijst = array_filter($lijst, fn($p) => $p['zichtbaar'] && $p['fotos']);
    usort($lijst, fn($a, $b) => [$a['volgorde'], $a['id']] <=> [$b['volgorde'], $b['id']]);
    return $lijst;
}

const KOP_BESTAND = __DIR__ . '/../../prive/kop.json';
const KOP_MAX = 10;

/**
 * De foto's bovenaan de homepage, op volgorde. Een foto heet "map/bestand", of "standaard" voor de vaste foto.
 * Foto's die niet meer bestaan vallen weg. Zonder keuze blijft de standaardfoto over.
 */
function geldige_kop(mixed $keuze): array {
    $goed = [];
    foreach (is_array($keuze) ? $keuze : [] as $k) {
        $k = tekst($k);
        [$map, $bestand] = [...explode('/', $k, 2), ''];
        if ($k === 'standaard' || (in_array($map, project_mappen(), true) && in_array($bestand, array_column(lees_project($map)['fotos'], 'bestand'), true))) $goed[$k] = $k;
    }
    return array_slice(array_values($goed), 0, KOP_MAX) ?: ['standaard'];
}
function lees_kop(): array { return geldige_kop(json_decode((string) @file_get_contents(KOP_BESTAND), true)); }

function toon_kop(): void {
    $keuze = lees_kop();
    foreach ($keuze as $i => $k) {
        if ($k === 'standaard') {
            [$src, $b, $hg, $alt] = ['img/steen-wastafels.webp', 1126, 2000, 'Badkamer met twee natuurstenen waskommen op een donker houten meubel, onder een verlichte spiegel'];
        } else {
            [$map, $bestand] = explode('/', $k, 2);
            $p = lees_project($map);
            $versie = versie($map, $bestand, 1600);
            [$b, $hg] = @getimagesize(PROJECTEN . "/$map/$versie") ?: [9, 16];
            $src = foto_url($map, $versie);
            $alt = array_column($p['fotos'], 'omschrijving', 'bestand')[$bestand] ?: ($p['titel'] ?: 'Werk van Nima Projects');
        }
        // Alleen de eerste foto laadt meteen, kop.js haalt de rest op als ze aan de beurt zijn
        printf('      <img %s="%s" width="%d" height="%d" alt="%s"%s>' . "\n", $i ? 'data-src' : 'src', h($src), $b, $hg, h($alt), $i ? '' : ' class="actief" fetchpriority="high"');
    }
    if (count($keuze) < 2) return;
    ?>
      <div class="hero-knoppen">
        <button type="button" data-pauze aria-label="Foto's stilzetten"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="stil" d="M9 6v12M15 6v12"/><path class="speel" d="m8 5 11 7-11 7z"/></svg></button>
        <button type="button" data-volgende aria-label="Volgende foto"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
      </div>
      <script src="kop.js?v=<?= filemtime(__DIR__ . '/../kop.js') ?>" type="module"></script>
    <?php
}

function periode_tekst(array $periode): string {
    $deel = function (string $s): array {
        if (preg_match('/^(\d{4})-(\d{2})/', $s, $m) && $m[2] >= 1 && $m[2] <= 12) return [MAANDEN[$m[2] - 1], $m[1]];
        return [$s, ''];
    };
    [$van, $jaar1] = $deel($periode['van']);
    [$tot, $jaar2] = $deel($periode['tot']);
    if ($van === '' || $tot === '' || [$van, $jaar1] === [$tot, $jaar2]) return trim($van !== '' ? "$van $jaar1" : "$tot $jaar2");
    return trim($jaar1 === $jaar2 ? "$van t/m $tot $jaar2" : "$van $jaar1 t/m $tot $jaar2");
}

function maak_webp(string $bron, string $doel, int $breedte): bool { return maak_beeld($bron, $doel, $breedte); }

/** Schrijft $bron verkleind weg, rechtop en zonder metadata. Als JPEG als $doel op .jpg eindigt, anders als WebP. */
function maak_beeld(string $bron, string $doel, int $breedte): bool {
    $info = @getimagesize($bron);
    if (!$info || $info[0] * $info[1] > 50_000_000) return false;
    $img = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($bron),
        IMAGETYPE_PNG => @imagecreatefrompng($bron),
        IMAGETYPE_WEBP => @imagecreatefromwebp($bron),
        default => false,
    };
    if (!$img) return false;
    if ($info[2] === IMAGETYPE_JPEG) {
        $hoek = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($bron)['Orientation'] ?? 0] ?? 0;
        if ($hoek) $img = imagerotate($img, $hoek, 0);
    }
    imagepalettetotruecolor($img);
    if (imagesx($img) > $breedte) $img = imagescale($img, $breedte, -1, IMG_BICUBIC);
    if (!is_dir(dirname($doel)) && !@mkdir(dirname($doel), 0755, true)) return false;
    $tmp = $doel . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (!(str_ends_with($doel, '.jpg') ? @imagejpeg($img, $tmp, 84) : @imagewebp($img, $tmp, 80))) { @unlink($tmp); return false; }
    return rename($tmp, $doel);
}

function foto_url(string $map, string $bestand): string {
    return '/projecten/' . rawurlencode($map) . '/' . implode('/', array_map('rawurlencode', explode('/', $bestand)));
}

/** Verkleinde versie, wordt een keer gemaakt en bewaard in de submap klein/. */
function versie(string $map, string $bestand, int $breedte): string {
    static $over = 12; // niet te veel werk in een paginabezoek
    $bron = PROJECTEN . "/$map/$bestand";
    $klein = "klein/$bestand-$breedte.webp";
    $doel = PROJECTEN . "/$map/$klein";
    if (!is_file($doel) || filemtime($doel) < filemtime($bron)) {
        if ($over-- <= 0 || !maak_webp($bron, $doel, $breedte)) return $bestand;
    }
    return $klein;
}

function toon_project(array $p, bool $breed): void {
    $aantal = count($p['fotos']);
    $fotos = [];
    foreach ($p['fotos'] as $f) {
        $pad = PROJECTEN . "/{$p['id']}/";
        $groot = versie($p['id'], $f['bestand'], 1600);
        $klein = $breed && $aantal <= 2 ? $groot : versie($p['id'], $f['bestand'], 640);
        [$b, $hg] = @getimagesize($pad . $klein) ?: [9, 16];
        $fotos[] = [$groot, $klein, $b, $hg, $f['omschrijving'] ?: ($p['titel'] ?: 'Foto van het project')];
    }
    // Een vorm per project, zodat de foto's als een tegelwand aansluiten
    $vormen = array_map(fn($f) => $f[2] / $f[3], $fotos);
    sort($vormen);
    $vorm = max(9 / 16, min(3 / 2, $vormen[intdiv($aantal, 2)]));
    if ($breed && $aantal <= 2) $vorm = max($aantal === 1 ? 4 / 3 : 5 / 6, $vorm);
    $kolommen = !$breed ? min(2, $aantal) : ($vorm > 1 ? min(3, $aantal) : min(4, $aantal));
    $meta = implode(', ', array_filter([$p['dienst'], $p['plaats'], periode_tekst($p['periode'])]));
    ?>
    <article class="project">
      <header>
        <div>
          <h3><?= h($p['titel'] ?: ($p['dienst'] ?: 'Project')) ?></h3>
          <?php if ($meta && $p['titel']): ?><p class="meta"><?= h($meta) ?></p><?php endif ?>
        </div>
        <?php if ($p['beschrijving']): ?><p><?= nl2br(h($p['beschrijving'])) ?></p><?php endif ?>
      </header>
      <div class="photos" style="--kolommen: <?= $kolommen ?>; --vorm: <?= number_format($vorm, 4, '.', '') ?>">
        <?php foreach ($fotos as [$groot, $klein, $b, $hg, $alt]): ?>
        <a href="<?= h(foto_url($p['id'], $groot)) ?>"><img src="<?= h(foto_url($p['id'], $klein)) ?>" width="<?= $b ?>" height="<?= $hg ?>" loading="lazy" alt="<?= h($alt) ?>"></a>
        <?php endforeach ?>
      </div>
    </article>
    <?php
}

/** Kleine projecten (1 of 2 foto's) staan met z'n tweeen naast elkaar. Bij een oneven rij staat de eerste groot. */
function toon_projecten(array $lijst): void {
    for ($i = 0; $i < count($lijst);) {
        $rij = [];
        while (isset($lijst[$i]) && count($lijst[$i]['fotos']) <= 2) $rij[] = $lijst[$i++];
        if (!$rij) { toon_project($lijst[$i++], true); continue; }
        if (count($rij) % 2) toon_project(array_shift($rij), true);
        foreach (array_chunk($rij, 2) as [$a, $b]) {
            echo '<div class="pair">';
            toon_project($a, false);
            toon_project($b, false);
            echo '</div>';
        }
    }
}
