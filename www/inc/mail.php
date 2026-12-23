<?php
declare(strict_types=1);

const MAIL_ADRES = 'nima@nima-projects.nl';

/** Verstuurt een tekstmail vanaf het adres van Nima, eventueel met bijlagen: [[naam, inhoud, mime-type], ...]. */
function stuur_mail(string $naar, string $onderwerp, string $tekst, string $afzender, string $antwoord = MAIL_ADRES, array $bijlagen = [], bool $kopie = false): bool {
    $koppen = ['From' => "$afzender <" . MAIL_ADRES . '>', 'Reply-To' => $antwoord, 'MIME-Version' => '1.0'];
    if ($kopie) $koppen['Bcc'] = MAIL_ADRES;
    $deel = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($tekst));
    if ($bijlagen) {
        $grens = 'deel-' . bin2hex(random_bytes(12));
        $koppen['Content-Type'] = "multipart/mixed; boundary=\"$grens\"";
        $romp = "--$grens\r\n$deel\r\n";
        foreach ($bijlagen as [$naam, $inhoud, $mime]) {
            $kaal = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $naam); // voor mailprogramma's die filename* niet kennen
            $romp .= "--$grens\r\nContent-Type: $mime\r\nContent-Transfer-Encoding: base64\r\n"
                . "Content-Disposition: attachment; filename=\"$kaal\"" . ($kaal === $naam ? '' : ";\r\n filename*=UTF-8''" . rawurlencode($naam)) . "\r\n\r\n" . chunk_split(base64_encode($inhoud)) . "\r\n";
        }
        $romp .= "--$grens--\r\n";
    } else {
        $koppen['Content-Type'] = 'text/plain; charset=UTF-8';
        $koppen['Content-Transfer-Encoding'] = 'base64';
        $romp = chunk_split(base64_encode($tekst));
    }
    mb_internal_encoding('UTF-8');
    return mail($naar, mb_encode_mimeheader($onderwerp, 'UTF-8', 'B', "\r\n"), $romp, $koppen, '-f' . MAIL_ADRES);
}
