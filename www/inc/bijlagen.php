<?php
declare(strict_types=1);
require_once __DIR__ . '/projecten.php';
require_once __DIR__ . '/db.php';
// Foto's en bestanden bij een aanvraag. Ze staan buiten de webmap, in prive/bijlagen/<nummer van de aanvraag>/

const BIJLAGEN = __DIR__ . '/../../prive/bijlagen';
const MAX_BESTAND = 10 * 1024 * 1024;
const MAX_SAMEN = 20 * 1024 * 1024;
const MAX_AANTAL = 8;
const MIME = ['jpg' => 'image/jpeg', 'pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

/** Kijkt naar de inhoud, niet naar de naam. Geeft jpg, pdf, doc, docx of null. */
function soort_bestand(string $pad): ?string {
    $begin = (string) file_get_contents($pad, length: 1024);
    if (str_contains($begin, '%PDF-')) return 'pdf';
    if (str_starts_with($begin, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
        return str_contains((string) file_get_contents($pad), "W\0o\0r\0d\0D\0o\0c\0u\0m\0e\0n\0t\0") ? 'doc' : null;
    }
    if (str_starts_with($begin, "PK\x03\x04")) {
        $zip = new ZipArchive();
        if ($zip->open($pad, ZipArchive::RDONLY) !== true) return null;
        $word = $zip->locateName('word/document.xml') !== false && $zip->locateName('word/vbaProject.bin') === false; // geen macro's
        $zip->close();
        return $word ? 'docx' : null;
    }
    return @getimagesize($pad) ? 'jpg' : null;
}

/** Controleert een geupload bestand en zet het klaar in $map. Foto's worden opnieuw opgeslagen, zonder locatiegegevens. */
function neem_aan(string $bron, string $naam, string $map): ?array {
    $soort = soort_bestand($bron);
    if (!$soort) return null;
    $bestand = bin2hex(random_bytes(8)) . ".$soort";
    if ($soort === 'jpg' ? !maak_beeld($bron, "$map/$bestand", 2000) : !copy($bron, "$map/$bestand")) return null;
    $kaal = trim(preg_replace('/[^\p{L}\p{N} ._()-]+/u', ' ', mb_scrub(pathinfo($naam, PATHINFO_FILENAME))), ' .');
    return ['bestand' => $bestand, 'naam' => (mb_substr($kaal, 0, 80) ?: ($soort === 'jpg' ? 'foto' : 'bestand')) . ".$soort",
        'type' => $soort === 'jpg' ? 'foto' : 'bestand', 'grootte' => filesize("$map/$bestand")];
}

function wis_map(string $map): void {
    foreach (glob("$map/*") ?: [] as $f) @unlink($f);
    @rmdir($map);
}
