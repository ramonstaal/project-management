<?php
declare(strict_types=1);
require __DIR__ . '/sessie.php';
require __DIR__ . '/offerte-api.php';

const DIENSTEN = ['Badkamer', 'Uitbouw', 'Overkapping', 'Tegelwerk', 'Wc', 'Elektra en water'];

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function klaar(array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function fout(string $code, int $http = 400): never { klaar(['fout' => $code], $http); }

set_exception_handler(function (Throwable $e) { error_log((string) $e); fout('server', 500); });

function schrijf(string $bestand, array $data): void {
    $tmp = $bestand . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (file_put_contents($tmp, $json) === false || !rename($tmp, $bestand)) throw new RuntimeException("Schrijven mislukt: $bestand");
}

// Een eigen header kan een andere website niet meesturen (bescherming tegen CSRF)
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_BEHEER'] ?? '') !== '1') fout('verzoek', 405);

if ($hash === '') fout('niet_ingesteld', 503);

start_sessie();

$in = str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
    ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : $_POST;
$actie = tekst($_GET['actie'] ?? '');

if ($actie === 'inloggen') {
    $f = fopen(PRIVE . '/pogingen.json', 'c+');
    flock($f, LOCK_EX);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $pogingen = array_filter(array_map(
        fn($t) => array_values(array_filter($t, fn($x) => $x > time() - 900)),
        json_decode((string) stream_get_contents($f), true) ?: []));
    $goed = false;
    $geblokkeerd = count($pogingen[$ip] ?? []) >= 8;
    if (!$geblokkeerd) {
        $goed = password_verify(is_string($in['wachtwoord'] ?? null) ? $in['wachtwoord'] : '', $hash);
        if ($goed) unset($pogingen[$ip]); else $pogingen[$ip][] = time();
        ftruncate($f, 0); rewind($f); fwrite($f, json_encode($pogingen));
    }
    fclose($f);
    if ($geblokkeerd) fout('te_vaak', 429);
    if (!$goed) fout('wachtwoord', 401);
    session_regenerate_id(true);
    $_SESSION['wie'] = hash('sha256', $hash); // nieuw wachtwoord = overal uitgelogd
}

if (!ingelogd($hash)) fout('inloggen', 401);
if ($actie === 'uitloggen') { $_SESSION = []; session_destroy(); klaar(['ok' => true]); }
session_write_close();

function map_van(array $in): string {
    $id = tekst($in['id'] ?? '');
    if (!in_array($id, project_mappen(), true)) fout('project_weg', 404);
    return $id;
}
function knip(mixed $v, int $max): string { return mb_substr(tekst($v), 0, $max); }
function maand(mixed $v): string { return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', tekst($v)) ? tekst($v) : ''; }

function voor_app(array $p): array {
    foreach ($p['fotos'] as &$f) {
        $f['klein'] = foto_url($p['id'], versie($p['id'], $f['bestand'], 640));
    }
    return $p;
}

// Een schrijfactie tegelijk
$slot = fopen(PRIVE . '/slot', 'c');
if ($actie !== 'vertaal') flock($slot, LOCK_EX);

offerte_actie($actie, $in);

switch ($actie) {
    case 'inloggen':
    case 'lijst':
        klaar(['projecten' => array_map('voor_app', alle_projecten(true)), 'kop' => lees_kop(), 'nieuw' => (int) sql('SELECT COUNT(*) FROM aanvragen WHERE gezien = 0')->fetchColumn(), 'diensten' => DIENSTEN, 'vertalen' => !empty($config['google_sleutel'])]);

    case 'nieuw':
        $eerste = min([0, ...array_column(alle_projecten(true), 'volgorde')]) - 1;
        $id = 'nieuw-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2));
        maak_map(PROJECTEN . "/$id");
        schrijf(PROJECTEN . "/$id/project.json", ['titel' => '', 'beschrijving' => '', 'dienst' => '', 'plaats' => '',
            'periode' => ['van' => '', 'tot' => ''], 'zichtbaar' => false, 'volgorde' => $eerste, 'fotos' => []]);
        klaar(['project' => voor_app(lees_project($id))]);

    case 'opslaan':
        $id = map_van($in);
        $p = is_array($in['project'] ?? null) ? $in['project'] : fout('verzoek');
        $oud = lees_project($id);
        $bestaand = array_column($oud['fotos'], null, 'bestand');
        $fotos = [];
        foreach (is_array($p['fotos'] ?? null) ? $p['fotos'] : [] as $f) {
            $naam = tekst($f['bestand'] ?? '');
            if (isset($bestaand[$naam])) $fotos[$naam] = ['bestand' => $naam, 'omschrijving' => knip($f['omschrijving'] ?? '', 300)];
        }
        $taal = tekst($p['bron']['taal'] ?? '');
        $data = array_merge(ruwe_data($id), [
            'titel' => knip($p['titel'] ?? '', 120),
            'beschrijving' => knip($p['beschrijving'] ?? '', 3000),
            'dienst' => in_array($p['dienst'] ?? '', [...DIENSTEN, $oud['dienst']], true) ? $p['dienst'] : '',
            'plaats' => knip($p['plaats'] ?? '', 80),
            'periode' => ['van' => maand($p['periode']['van'] ?? ''), 'tot' => maand($p['periode']['tot'] ?? '')],
            'zichtbaar' => ($p['zichtbaar'] ?? false) === true,
            'volgorde' => $oud['volgorde'],
            'fotos' => array_values($fotos + $bestaand),
            'bron' => ['taal' => in_array($taal, [...TALEN, 'ar'], true) ? $taal : 'fa',
                'titel' => knip($p['bron']['titel'] ?? '', 120), 'beschrijving' => knip($p['bron']['beschrijving'] ?? '', 3000)],
        ]);
        schrijf(PROJECTEN . "/$id/project.json", $data);

        // Een nieuw project krijgt een mapnaam die bij de titel past
        if (str_starts_with($id, 'nieuw-') && $data['titel'] !== '') {
            $kaal = strtr(mb_strtolower($data['titel']), ['á' => 'a', 'à' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'í' => 'i', 'ï' => 'i', 'ó' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', "'" => '']);
            $basis = trim(substr(trim(preg_replace('/[^a-z0-9]+/', '-', $kaal), '-'), 0, 60), '-');
            if ($basis !== '' && !str_starts_with($basis, 'nieuw-')) {
                for ($n = 1, $nieuw = $basis; file_exists(PROJECTEN . "/$nieuw"); $nieuw = $basis . '-' . ++$n);
                if (rename(PROJECTEN . "/$id", PROJECTEN . "/$nieuw")) {
                    // Foto's op de homepage verwijzen naar de mapnaam
                    $kop = json_decode((string) @file_get_contents(KOP_BESTAND), true);
                    if (is_array($kop)) schrijf(KOP_BESTAND, array_map(fn($k) => str_starts_with((string) $k, "$id/") ? $nieuw . substr($k, strlen($id)) : $k, $kop));
                    $id = $nieuw;
                }
            }
        }
        klaar(['project' => voor_app(lees_project($id)), 'kop' => lees_kop()]);

    case 'kop':
        $kop = geldige_kop($in['fotos'] ?? null);
        schrijf(KOP_BESTAND, $kop);
        klaar(['kop' => $kop]);

    case 'foto':
        $id = map_van($in);
        $f = $_FILES['foto'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) fout('foto');
        // Altijd opnieuw opslaan als afbeelding: zo komt er nooit iets anders dan een foto in de map
        $naam = 'foto-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.webp';
        if (!maak_webp($f['tmp_name'], PROJECTEN . "/$id/$naam", 2000)) fout('foto');
        $data = ruwe_data($id);
        $data['fotos'] = array_map(fn($x) => ['bestand' => $x['bestand'], 'omschrijving' => $x['omschrijving']], lees_project($id)['fotos']);
        schrijf(PROJECTEN . "/$id/project.json", $data);
        klaar(['foto' => ['bestand' => $naam, 'omschrijving' => '', 'klein' => foto_url($id, versie($id, $naam, 640))]]);

    case 'foto_weg':
        $id = map_van($in);
        $naam = tekst($in['bestand'] ?? '');
        if (!in_array($naam, array_column(lees_project($id)['fotos'], 'bestand'), true)) fout('foto_weg', 404);
        maak_map(PRIVE . "/prullenbak/$id", 0700);
        if (!rename(PROJECTEN . "/$id/$naam", PRIVE . "/prullenbak/$id/" . date('Ymd-His') . "-$naam")) fout('server', 500);
        foreach ([640, 1600] as $b) @unlink(PROJECTEN . "/$id/klein/$naam-$b.webp");
        $data = ruwe_data($id);
        $data['fotos'] = lees_project($id)['fotos'];
        schrijf(PROJECTEN . "/$id/project.json", $data);
        klaar(['ok' => true]);

    case 'project_weg':
        $id = map_van($in);
        maak_map(PRIVE . '/prullenbak', 0700);
        if (!rename(PROJECTEN . "/$id", PRIVE . '/prullenbak/' . date('Ymd-His') . "-$id")) fout('server', 500);
        klaar(['ok' => true]);

    case 'volgorde':
        $ids = is_array($in['ids'] ?? null) ? $in['ids'] : [];
        foreach (project_mappen() as $id) {
            $plek = array_search($id, $ids, true);
            if ($plek === false) continue;
            schrijf(PROJECTEN . "/$id/project.json", array_merge(ruwe_data($id), ['volgorde' => $plek + 1]));
        }
        klaar(['ok' => true]);

    case 'vertaal':
        if (!talen()['aan']) fout('verzoek', 403);
        $sleutel = (string) ($config['google_sleutel'] ?? '');
        if ($sleutel === '') fout('geen_sleutel');
        $teksten = array_map(fn($t) => knip($t, 3000), array_slice(array_values(is_array($in['teksten'] ?? null) ? $in['teksten'] : []), 0, 2));
        $talen = ['nl', 'en', 'pl', 'bg', 'tr', 'ar', 'fa']; // zoals Google ze noemt
        if (!$teksten || !in_array($in['van'] ?? '', $talen, true) || !in_array($in['naar'] ?? '', $talen, true)) fout('verzoek');
        $c = curl_init(getenv('VERTAAL_URL') ?: 'https://translation.googleapis.com/language/translate/v2');
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "X-goog-api-key: $sleutel"],
            CURLOPT_POSTFIELDS => json_encode(['q' => $teksten, 'source' => $in['van'], 'target' => $in['naar'], 'format' => 'text']),
        ]);
        $antwoord = json_decode((string) curl_exec($c), true);
        $uit = array_column($antwoord['data']['translations'] ?? [], 'translatedText');
        if (count($uit) !== count($teksten)) {
            error_log('Vertalen mislukt: ' . ($antwoord['error']['message'] ?? curl_error($c)));
            fout('vertalen', 502);
        }
        klaar(['teksten' => $uit]);
}
fout('verzoek', 404);
