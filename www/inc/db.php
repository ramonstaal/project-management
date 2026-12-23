<?php
declare(strict_types=1);
// Aanvragen, offertes, facturen, prijzen en bedrijfsgegevens. Bedragen staan in centen, aantallen in honderdsten.

const DB_BESTAND = __DIR__ . '/../../prive/nima.sqlite';
const EENHEDEN = ['stuk', 'm²', 'm', 'uur', 'vast'];
const BTW = [21, 9, 0];
const BEDRIJF = ['naam' => 'Nima Projects', 'persoon' => 'Nima Heydari', 'adres' => '', 'postcode_plaats' => '', 'telefoon' => '06 27 38 55 63',
    'email' => 'nima@nima-projects.nl', 'kvk' => '', 'btw_nr' => '', 'iban' => '', 'geldig_dagen' => 30, 'betaal_dagen' => 14, 'aanbetaling' => 40, 'voorwaarden' => ''];

const TALEN = ['nl', 'en', 'pl', 'bg', 'tr', 'ary', 'fa']; // van het beheer, zie beheer/i18n
const TALEN_UIT = ['aan' => false, 'standaard' => 'nl'];

function db(): PDO {
    static $db = null;
    if ($db) return $db;
    if (!file_exists(DB_BESTAND)) { touch(DB_BESTAND); chmod(DB_BESTAND, 0600); }
    $db = new PDO('sqlite:' . DB_BESTAND, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 10]);
    if ((int) $db->query('PRAGMA user_version')->fetchColumn() < 4) maak_tabellen($db);
    return $db;
}

function sql(string $sql, array $waarden = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($waarden);
    return $s;
}

function maak_tabellen(PDO $db): void {
    $db->exec('BEGIN IMMEDIATE');
    $versie = (int) $db->query('PRAGMA user_version')->fetchColumn(); // opnieuw lezen: een ander kan net voor zijn geweest
    if ($versie < 1) maak_versie_1($db);
    if ($versie < 2) {
        // Een factuur krijgt pas een nummer als hij definitief is. Daarna verandert hij niet meer.
        $db->exec('CREATE TABLE facturen (id INTEGER PRIMARY KEY AUTOINCREMENT, nummer TEXT UNIQUE, offerte_id INTEGER, credit_van INTEGER, data TEXT NOT NULL,
            gemaakt INTEGER NOT NULL, gewijzigd INTEGER NOT NULL, definitief INTEGER, verstuurd INTEGER, verstuurd_naar TEXT, betaald INTEGER)');
        $db->exec('CREATE TABLE bijlagen (id INTEGER PRIMARY KEY AUTOINCREMENT, aanvraag_id INTEGER NOT NULL, naam TEXT NOT NULL, bestand TEXT NOT NULL, type TEXT NOT NULL, grootte INTEGER NOT NULL)');
        $db->exec('PRAGMA user_version = 2');
    }
    if ($versie < 3) {
        $db->exec('ALTER TABLE facturen ADD COLUMN aanbetaling INTEGER'); // percentage van de offerte, leeg bij een gewone factuur
        $db->exec('PRAGMA user_version = 3');
    }
    if ($versie < 4) {
        // Eigen vertalingen van de prijslijst, per taal. Standaardonderdelen hebben hun vertaling in beheer/i18n.
        $db->exec('CREATE TABLE onderdeel_vertalingen (onderdeel_id INTEGER NOT NULL, taal TEXT NOT NULL, naam TEXT NOT NULL, PRIMARY KEY (onderdeel_id, taal))');
        $db->exec("INSERT INTO onderdeel_vertalingen SELECT id, 'fa', naam_fa FROM onderdelen WHERE naam_fa <> ''");
        $db->exec('ALTER TABLE onderdelen DROP COLUMN naam_fa');
        $db->exec('PRAGMA user_version = 4');
    }
    $db->exec('COMMIT');
}

function maak_versie_1(PDO $db): void {
    $db->exec('CREATE TABLE aanvragen (id INTEGER PRIMARY KEY AUTOINCREMENT, gemaakt INTEGER NOT NULL, soort TEXT NOT NULL, start TEXT NOT NULL, naam TEXT NOT NULL,
        plaats TEXT NOT NULL, email TEXT NOT NULL, telefoon TEXT NOT NULL, bericht TEXT NOT NULL, gemaild INTEGER NOT NULL DEFAULT 0, gezien INTEGER NOT NULL DEFAULT 0)');
    $db->exec('CREATE TABLE offertes (id INTEGER PRIMARY KEY AUTOINCREMENT, nummer TEXT NOT NULL UNIQUE, aanvraag_id INTEGER, data TEXT NOT NULL,
        gemaakt INTEGER NOT NULL, gewijzigd INTEGER NOT NULL, verstuurd INTEGER, verstuurd_naar TEXT)');
    $db->exec('CREATE TABLE onderdelen (id INTEGER PRIMARY KEY AUTOINCREMENT, soort TEXT NOT NULL, naam TEXT NOT NULL, naam_fa TEXT NOT NULL, eenheid TEXT NOT NULL, prijs INTEGER, btw INTEGER NOT NULL)');
    $db->exec('CREATE TABLE instellingen (sleutel TEXT PRIMARY KEY, waarde TEXT NOT NULL)');
    $s = $db->prepare('INSERT INTO onderdelen (soort, naam, naam_fa, eenheid, btw) VALUES (?, ?, ?, ?, 21)');
    foreach ([ // zonder prijzen, die vult Nima zelf in
        ['Algemeen', 'Arbeid', 'دستمزد', 'uur'], ['Algemeen', 'Voorrijkosten', 'هزینه رفت و آمد', 'vast'], ['Algemeen', 'Bouwafval afvoeren', 'حمل نخاله', 'vast'],
        ['Badkamer', 'Oude badkamer slopen', 'تخریب حمام قدیمی', 'vast'], ['Badkamer', 'Leidingwerk voor water en afvoer', 'لوله‌کشی آب و فاضلاب', 'vast'],
        ['Badkamer', 'Wanden en vloer waterdicht maken', 'عایق‌کاری دیوار و کف', 'm²'], ['Badkamer', 'Inloopdouche plaatsen', 'نصب دوش', 'stuk'], ['Badkamer', 'Bad plaatsen', 'نصب وان', 'stuk'],
        ['Badkamer', 'Wastafelmeubel plaatsen', 'نصب کابینت روشویی', 'stuk'], ['Badkamer', 'Spiegel met verlichting plaatsen', 'نصب آینه چراغ‌دار', 'stuk'],
        ['Wc', 'Zwevend toilet met inbouwreservoir plaatsen', 'نصب توالت دیواری', 'stuk'], ['Wc', 'Fonteintje plaatsen', 'نصب روشویی کوچک', 'stuk'],
        ['Tegelwerk', 'Wandtegels zetten', 'کاشی‌کاری دیوار', 'm²'], ['Tegelwerk', 'Vloertegels leggen', 'کاشی‌کاری کف', 'm²'],
        ['Tegelwerk', 'Mozaïek of steenstrips aanbrengen', 'نصب موزاییک یا سنگ نواری', 'm²'], ['Tegelwerk', 'Nis maken en betegelen', 'ساخت و کاشی‌کاری طاقچه دیواری', 'stuk'],
        ['Uitbouw', 'Fundering', 'فونداسیون', 'vast'], ['Uitbouw', 'Wanden en dak bouwen', 'ساخت دیوار و سقف', 'm²'], ['Uitbouw', 'Kozijn plaatsen', 'نصب پنجره یا در', 'stuk'], ['Uitbouw', 'Stucwerk', 'گچ‌کاری', 'm²'],
        ['Overkapping', 'Overkapping op maat bouwen', 'ساخت سایبان سفارشی', 'm²'], ['Overkapping', 'Dakbedekking aanbrengen', 'نصب پوشش سقف', 'm²'],
        ['Elektra en water', 'Stopcontact of schakelaar plaatsen', 'نصب پریز یا کلید', 'stuk'], ['Elektra en water', 'Inbouwspot plaatsen', 'نصب چراغ توکار', 'stuk'],
        ['Elektra en water', 'Kraan aansluiten', 'نصب شیر آب', 'stuk'], ['Elektra en water', 'Extra groep in de meterkast', 'افزودن فیوز به تابلو برق', 'stuk'],
    ] as $r) $s->execute($r);
}

function instelling(string $sleutel, mixed $anders): mixed {
    $w = sql('SELECT waarde FROM instellingen WHERE sleutel = ?', [$sleutel])->fetchColumn();
    return $w === false ? $anders : json_decode($w, true);
}
function zet_instelling(string $sleutel, mixed $waarde): void {
    sql('INSERT INTO instellingen VALUES (?, ?) ON CONFLICT (sleutel) DO UPDATE SET waarde = excluded.waarde', [$sleutel, json_encode($waarde, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
}
function bedrijf(): array { return array_merge(BEDRIJF, instelling('bedrijf', [])); }
/** Of het beheer andere talen dan Nederlands gebruikt, en in welke taal een nieuw apparaat begint. */
function talen(): array { return array_merge(TALEN_UIT, instelling('talen', [])); }
