<?php
declare(strict_types=1);

/** Kleine PDF-schrijver: tekst, lijnen, vlakken en een JPEG. Maten in punten, gemeten vanaf linksboven. */
final class Pdf {
    const B = 595.28;
    const H = 841.89;
    // Breedte van teken 32 t/m 255 (Windows-1252) in Helvetica en Helvetica-Bold, per duizendste
    const MATEN = [
        [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,750,556,350,222,556,333,1000,556,556,333,1000,667,333,1000,350,611,350,350,222,222,333,333,350,556,1000,333,1000,500,333,944,350,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,552,400,549,333,333,333,576,537,333,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,549,611,556,556,556,556,500,556,500],
        [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,750,556,350,278,556,500,1000,556,556,333,1000,667,333,1000,350,611,350,350,278,278,500,500,350,556,1000,333,1000,556,333,944,350,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,552,400,549,333,333,333,576,556,333,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,549,611,611,611,611,611,556,611,556],
    ];
    // Letters die niet in de PDF-lettertypen zitten, maar wel een gewone vorm hebben
    const GEWOON = ['ğ' => 'g', 'Ğ' => 'G', 'ş' => 's', 'Ş' => 'S', 'ı' => 'i', 'İ' => 'I', 'ł' => 'l', 'Ł' => 'L', 'ą' => 'a', 'Ą' => 'A', 'ć' => 'c', 'Ć' => 'C',
        'č' => 'c', 'Č' => 'C', 'ę' => 'e', 'Ę' => 'E', 'ě' => 'e', 'ń' => 'n', 'Ń' => 'N', 'ň' => 'n', 'ř' => 'r', 'Ř' => 'R', 'ś' => 's', 'Ś' => 'S', 'ș' => 's', 'Ș' => 'S',
        'ț' => 't', 'Ț' => 'T', 'ť' => 't', 'ů' => 'u', 'ű' => 'u', 'ő' => 'o', 'ź' => 'z', 'Ź' => 'Z', 'ż' => 'z', 'Ż' => 'Z', 'ă' => 'a', 'Ă' => 'A', 'đ' => 'd', 'Đ' => 'D',
        "\u{202F}" => ' ', "\u{2009}" => ' ', "\u{200B}" => '', "\u{2011}" => '-', "\u{2212}" => '-', "\t" => ' ', "\r" => ''];

    private array $paginas = [];
    private ?array $beeld = null;

    function __construct(private string $titel) { $this->pagina(); }

    function pagina(): void { $this->paginas[] = ''; }
    function aantal(): int { return count($this->paginas); }

    static function plat(string $s): string { return mb_convert_encoding(strtr($s, self::GEWOON), 'Windows-1252', 'UTF-8'); }
    /** Kan deze tekst zonder verlies in de PDF? Farsi bijvoorbeeld niet. */
    static function past(string $s): bool { $s = strtr($s, self::GEWOON); return mb_convert_encoding(self::plat($s), 'UTF-8', 'Windows-1252') === $s; }

    static function breedte(string $s, float $maat, bool $vet = false): float {
        $som = 0;
        foreach (unpack('C*', self::plat($s)) as $c) $som += self::MATEN[(int) $vet][$c - 32] ?? 0;
        return $som * $maat / 1000;
    }

    /** Breekt tekst af op woorden, en een te lang woord op letters. */
    static function regels(string $s, float $breedte, float $maat, bool $vet = false): array {
        $uit = [];
        foreach (explode("\n", $s) as $alinea) {
            $regel = '';
            foreach (preg_split('/ +/', trim($alinea)) as $woord) {
                if (self::breedte(ltrim("$regel $woord"), $maat, $vet) <= $breedte) { $regel = ltrim("$regel $woord"); continue; }
                if ($regel !== '') $uit[] = $regel;
                $regel = '';
                foreach (mb_str_split($woord) as $letter) {
                    if (self::breedte($regel . $letter, $maat, $vet) > $breedte) { $uit[] = $regel; $regel = ''; }
                    $regel .= $letter;
                }
            }
            $uit[] = $regel;
        }
        return $uit;
    }

    private function zet(string $s, ?int $pagina = null): void { $this->paginas[$pagina ?? array_key_last($this->paginas)] .= $s . "\n"; }
    private static function kleur(string $hex): string {
        return vsprintf('%.3F %.3F %.3F', array_map(fn($x) => hexdec($x) / 255, str_split($hex, 2)));
    }

    /** $y is de onderkant van de letters. Met $rechts = true eindigt de tekst op $x. */
    function tekst(float $x, float $y, string $s, float $maat = 10, bool $vet = false, string $kleur = '2b2b2b', bool $rechts = false, ?int $pagina = null): void {
        if ($rechts) $x -= self::breedte($s, $maat, $vet);
        $this->zet(sprintf('BT /F%d %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET', $vet ? 2 : 1, $maat, self::kleur($kleur), $x, self::H - $y,
            strtr(self::plat($s), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)'])), $pagina);
    }
    function lijn(float $x1, float $y, float $x2, string $kleur = 'd4d4d0', float $dikte = .75): void {
        $this->zet(sprintf('%s RG %.2F w %.2F %.2F m %.2F %.2F l S', self::kleur($kleur), $dikte, $x1, self::H - $y, $x2, self::H - $y));
    }
    function vlak(array $punten, string $kleur): void {
        $p = array_map(fn($p) => sprintf('%.2F %.2F', $p[0], self::H - $p[1]), $punten);
        $this->zet(self::kleur($kleur) . ' rg ' . array_shift($p) . ' m ' . implode(' l ', $p) . ' l f');
    }
    function logo(string $jpeg, int $bpx, int $hpx, float $x, float $y, float $breedte): void {
        $this->beeld = [$jpeg, $bpx, $hpx];
        $hoogte = $breedte * $hpx / $bpx;
        $this->zet(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /I1 Do Q', $breedte, $hoogte, $x, self::H - $y - $hoogte));
    }

    function uit(): string {
        $utf16 = fn($s) => '<FEFF' . bin2hex(mb_convert_encoding($s, 'UTF-16BE', 'UTF-8')) . '>';
        $obj = [
            1 => '<< /Type /Catalog /Pages 2 0 R /Lang (nl-NL) >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            5 => '<< /Title ' . $utf16($this->titel) . ' /CreationDate (D:' . gmdate('YmdHis') . 'Z) >>',
        ];
        $bron = '/Font << /F1 3 0 R /F2 4 0 R >>';
        if ($this->beeld) {
            [$jpeg, $b, $h] = $this->beeld;
            $obj[6] = "<< /Type /XObject /Subtype /Image /Width $b /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpeg) . " >>\nstream\n$jpeg\nendstream";
            $bron .= ' /XObject << /I1 6 0 R >>';
        }
        $kids = [];
        foreach ($this->paginas as $inhoud) {
            $n = count($obj) + 1;
            $z = gzcompress($inhoud);
            $obj[$n] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << %s >> /Contents %d 0 R >>', self::B, self::H, $bron, $n + 1);
            $obj[$n + 1] = '<< /Filter /FlateDecode /Length ' . strlen($z) . " >>\nstream\n$z\nendstream";
            $kids[] = "$n 0 R";
        }
        $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $uit = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $plek = [];
        foreach ($obj as $n => $o) { $plek[$n] = strlen($uit); $uit .= "$n 0 obj\n$o\nendobj\n"; }
        $start = strlen($uit);
        $uit .= 'xref' . "\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
        foreach ($plek as $p) $uit .= sprintf("%010d 00000 n \n", $p);
        return $uit . 'trailer << /Size ' . (count($obj) + 1) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n$start\n%%EOF\n";
    }
}
