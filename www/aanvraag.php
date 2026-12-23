<?php
declare(strict_types=1);
require __DIR__ . '/inc/db.php';
require __DIR__ . '/inc/mail.php';
require __DIR__ . '/inc/bijlagen.php';
// Contactformulier. GET geeft een nieuwe leidingpuzzel (de captcha), POST controleert, bewaart en mailt de aanvraag.
// Met bijlagen gaat het in drie stappen: POST met "controle", dan elk bestand naar ?bestand=naam, dan de aanvraag zelf.

const PRIVE = __DIR__ . '/../prive';
const SOORTEN = ['Badkamer', 'Wc', 'Tegelwerk', 'Uitbouw', 'Overkapping', 'Elektra en water', 'Iets anders'];
const STARTS = ['Zo snel mogelijk', 'Binnen drie maanden', 'Later', 'Weet ik nog niet'];
const MAX_PER_UUR = 5;   // per bezoeker
const MAX_PER_DAG = 60;  // in totaal

// Openingen van een leiding: boven 1, rechts 2, onder 4, links 8
const KOLOMMEN = 3;
const RIJEN = 2;

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function klaar(array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
set_exception_handler(function (Throwable $e) { error_log((string) $e); klaar(['fout' => 'server'], 500); });

function draai(int $vorm, int $keer): int {
    for ($i = 0; $i < $keer % 4; $i++) $vorm = (($vorm << 1) | ($vorm >> 3)) & 15;
    return $vorm;
}

function water_loopt(array $vormen, int $in, int $uit): bool {
    [$k, $r, $van] = [$in, 0, 1];
    for ($stap = 0; $stap < KOLOMMEN * RIJEN; $stap++) {
        $vorm = $vormen[$r * KOLOMMEN + $k];
        if (!($vorm & $van)) return false;
        $naar = $vorm ^ $van;
        if ($naar === 4 && $r === RIJEN - 1) return $k === $uit;
        [$k, $r] = match ($naar) { 1 => [$k, $r - 1], 2 => [$k + 1, $r], 4 => [$k, $r + 1], 8 => [$k - 1, $r], default => [-1, -1] };
        if ($k < 0 || $r < 0 || $k >= KOLOMMEN) return false;
        $van = draai($naar, 2);
    }
    return false;
}

function nieuwe_puzzel(): array {
    $in = random_int(0, 1) * 2;
    $uit = 2 - $in;
    $bocht = random_int(0, 2);
    $vormen = array_fill(0, KOLOMMEN * RIJEN, 0);
    $leg = function (int $rij, int $van, int $tot) use (&$vormen) {
        $vormen[$rij * KOLOMMEN + $van] |= 1;
        $vormen[$rij * KOLOMMEN + $tot] |= 4;
        for ($k = min($van, $tot); $k < max($van, $tot); $k++) {
            $vormen[$rij * KOLOMMEN + $k] |= 2;
            $vormen[$rij * KOLOMMEN + $k + 1] |= 8;
        }
    };
    $leg(0, $in, $bocht);
    $leg(1, $bocht, $uit);
    do {
        $start = array_map(fn($v) => draai($v, random_int(0, 3)), $vormen);
        $fout = count(array_filter(array_keys($vormen), fn($i) => $start[$i] !== $vormen[$i]));
    } while ($fout < 2);
    return $_SESSION['puzzel'] = ['vormen' => $start, 'in' => $in, 'uit' => $uit];
}

$lokaal = in_array(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0], ['localhost', '127.0.0.1'], true);
$map = PRIVE . '/sessies-formulier';
if (!is_dir($map) && !mkdir($map, 0700) && !is_dir($map)) throw new RuntimeException('Sessiemap maken mislukt');
session_name('aanvraag');
session_start([
    'save_path' => $map, 'use_strict_mode' => 1, 'gc_maxlifetime' => 14400, 'gc_probability' => 1, 'gc_divisor' => 50,
    'cookie_path' => '/aanvraag.php', 'cookie_httponly' => 1, 'cookie_samesite' => 'Strict', 'cookie_secure' => $lokaal ? 0 : 1,
]);

if ($_SERVER['REQUEST_METHOD'] === 'GET') klaar(['puzzel' => nieuwe_puzzel()]);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') klaar(['fout' => 'verzoek'], 405);

$klaarzetten = PRIVE . '/bijlagen-tijdelijk/' . hash('sha256', session_id());
if (isset($_GET['bestand'])) {
    if (($_SESSION['uploaden_tot'] ?? 0) < time()) klaar(['fout' => 'puzzel_eerst'], 403);
    $al = $_SESSION['bestanden'] ?? [];
    if (count($al) >= MAX_AANTAL * 2) klaar(['fout' => 'te_veel'], 429); // ruimte om na een fout opnieuw te proberen
    if (!is_dir($klaarzetten) && !mkdir($klaarzetten, 0700, true)) throw new RuntimeException('Map maken mislukt');
    $tmp = "$klaarzetten/" . bin2hex(random_bytes(6)) . '.tmp';
    $uit = fopen($tmp, 'wb');
    $grootte = stream_copy_to_stream(fopen('php://input', 'rb'), $uit, MAX_BESTAND + 1);
    fclose($uit);
    $f = $grootte > 0 && $grootte <= MAX_BESTAND ? neem_aan($tmp, is_string($_GET['bestand']) ? $_GET['bestand'] : '', $klaarzetten) : null;
    unlink($tmp);
    if (!$f) klaar(['fout' => $grootte > MAX_BESTAND ? 'te_groot' : 'bestand'], 422);
    $_SESSION['bestanden'][$f['bestand']] = $f;
    klaar(['id' => $f['bestand']]);
}

$in = json_decode((string) file_get_contents('php://input', length: 60000), true);
if (!is_array($in)) klaar(['fout' => 'verzoek'], 400);

// Stuurtekens eruit, zodat niemand eigen mailkoppen kan toevoegen
$regel = fn(string $veld, int $max): string => mb_substr(trim(preg_replace('/[\p{C}\s]+/u', ' ', is_string($in[$veld] ?? null) ? mb_scrub($in[$veld]) : '')), 0, $max);
$soorten = array_values(array_intersect(SOORTEN, is_array($in['soort'] ?? null) ? array_filter($in['soort'], 'is_string') : []));
$start = $regel('start', 40);
$start = in_array($start, STARTS, true) ? $start : '';
$naam = $regel('naam', 80);
$plaats = $regel('plaats', 80);
$telefoon = $regel('telefoon', 30);
$email = $regel('email', 200);
$bericht = is_string($in['bericht'] ?? null) ? mb_substr(trim(preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", mb_scrub($in['bericht'])))), 0, 4000) : '';

$mis = [];
if (!$soorten) $mis[] = 'soort';
if ($bericht === '') $mis[] = 'bericht';
if ($naam === '') $mis[] = 'naam';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $mis[] = 'email';
if ($mis) klaar(['fout' => 'velden', 'velden' => $mis], 422);

$puzzel = $_SESSION['puzzel'] ?? null;
$beurten = $in['beurten'] ?? null;
$goed = $puzzel && is_array($beurten) && array_is_list($beurten) && count($beurten) === KOLOMMEN * RIJEN
    && !array_filter($beurten, fn($b) => !is_int($b) || $b < 0)
    && water_loopt(array_map('draai', $puzzel['vormen'], $beurten), $puzzel['in'], $puzzel['uit']);
if (!$goed) klaar(['fout' => 'puzzel', 'puzzel' => nieuwe_puzzel()], 422);

$teller = fopen(PRIVE . '/aanvragen.json', 'c+');
if (!$teller || !flock($teller, LOCK_EX)) throw new RuntimeException('Teller openen mislukt');
$nu = time();
$wie = substr(hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''), 0, 16);
$verstuurd = array_values(array_filter(json_decode((string) stream_get_contents($teller), true) ?: [], fn($v) => $v[0] > $nu - 86400));
$van_hem = array_filter($verstuurd, fn($v) => $v[1] === $wie && $v[0] > $nu - 3600);
if (count($van_hem) >= MAX_PER_UUR || count($verstuurd) >= MAX_PER_DAG) klaar(['fout' => 'te_vaak'], 429);

// De puzzel klopt en de limiet is niet bereikt: nu mogen er bestanden komen
if (($in['controle'] ?? false) === true) {
    $_SESSION['uploaden_tot'] = $nu + 1800;
    klaar(['ok' => true]);
}
$bijlagen = [];
foreach (array_slice(is_array($in['bestanden'] ?? null) ? $in['bestanden'] : [], 0, MAX_AANTAL) as $b) {
    $f = is_string($b) ? ($_SESSION['bestanden'][$b] ?? null) : null;
    if (!$f || !is_file("$klaarzetten/{$f['bestand']}")) klaar(['fout' => 'bestanden_kwijt'], 422);
    $bijlagen[$b] = $f;
}
if (array_sum(array_column($bijlagen, 'grootte')) > MAX_SAMEN) klaar(['fout' => 'samen_te_groot'], 422);

// Foto's en bestanden gaan mee in de mail, tot een grootte die mailservers nog aannemen
$mee = [];
$ruimte = 12 * 1024 * 1024;
foreach ($bijlagen as $f) if ($f['grootte'] <= $ruimte) {
    $ruimte -= $f['grootte'];
    $mee[] = [$f['naam'], file_get_contents("$klaarzetten/{$f['bestand']}"), MIME[pathinfo($f['bestand'], PATHINFO_EXTENSION)]];
}
$over = count($bijlagen) - count($mee);

$tekst = implode("\n", [
    'Nieuwe aanvraag via nima-projects.nl', '',
    'Klus:      ' . implode(', ', $soorten),
    'Start:     ' . ($start ?: 'Niet ingevuld'),
    'Naam:      ' . $naam,
    'Plaats:    ' . ($plaats ?: 'Niet ingevuld'),
    'Telefoon:  ' . ($telefoon ?: 'Niet ingevuld'),
    'E-mail:    ' . $email, '',
    $bericht, '',
    ...($bijlagen ? ['Bijlagen: ' . count($bijlagen) . ($over ? ", waarvan $over te groot voor de mail. Die staan in het beheer." : ''), ''] : []),
    '--', "Beantwoord deze e-mail om $naam te antwoorden.",
]);
// Eerst bewaren, dan mailen: lukt een van de twee, dan is de aanvraag binnen
$id = null;
try {
    sql('INSERT INTO aanvragen (gemaakt, soort, start, naam, plaats, email, telefoon, bericht) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$nu, json_encode($soorten, JSON_UNESCAPED_UNICODE), $start, $naam, $plaats, $email, $telefoon, $bericht]);
    $id = (int) db()->lastInsertId();
    if ($bijlagen) {
        $doel = BIJLAGEN . "/$id";
        if (!mkdir($doel, 0700, true)) throw new RuntimeException('Map voor bijlagen maken mislukt');
        foreach ($bijlagen as $f) {
            if (!copy("$klaarzetten/{$f['bestand']}", "$doel/{$f['bestand']}")) throw new RuntimeException('Bijlage bewaren mislukt');
            sql('INSERT INTO bijlagen (aanvraag_id, naam, bestand, type, grootte) VALUES (?, ?, ?, ?, ?)', [$id, $f['naam'], $f['bestand'], $f['type'], $f['grootte']]);
        }
    }
} catch (Throwable $e) { error_log('Aanvraag bewaren mislukt: ' . $e->getMessage()); }
$gemaild = stuur_mail(MAIL_ADRES, 'Aanvraag ' . implode(', ', $soorten) . ' van ' . $naam . ($plaats ? " uit $plaats" : ''), $tekst, 'Website Nima Projects', $email, $mee);
if (!$gemaild) error_log('Aanvraag mailen mislukt');
if (!$gemaild && !$id) klaar(['fout' => 'mail'], 502);
if ($gemaild && $id) try { sql('UPDATE aanvragen SET gemaild = 1 WHERE id = ?', [$id]); } catch (Throwable $e) { error_log($e->getMessage()); }

unset($_SESSION['puzzel'], $_SESSION['bestanden'], $_SESSION['uploaden_tot']); // elke puzzel werkt maar een keer
wis_map($klaarzetten);
foreach (glob(PRIVE . '/bijlagen-tijdelijk/*', GLOB_ONLYDIR) ?: [] as $oud) if (filemtime($oud) < $nu - 14400) wis_map($oud); // afgebroken aanvragen
$verstuurd[] = [$nu, $wie];
ftruncate($teller, 0); rewind($teller); fwrite($teller, json_encode($verstuurd));
klaar(['ok' => true]);
