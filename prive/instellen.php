<?php
// Stelt het wachtwoord van de beheer-app in, en eventueel de sleutel van Google Translate.
// Uitvoeren in de terminal: php prive/instellen.php
if (PHP_SAPI !== 'cli') exit;
$bestand = __DIR__ . '/config.json';
$config = json_decode((string) @file_get_contents($bestand), true) ?: [];

function vraag(string $tekst): string {
    echo $tekst;
    if (stream_isatty(STDIN)) shell_exec('stty -echo');
    $antwoord = trim((string) fgets(STDIN));
    if (stream_isatty(STDIN)) shell_exec('stty echo');
    echo "\n";
    return $antwoord;
}

echo "Wat je typt is niet zichtbaar. Leeg laten = niet wijzigen.\n\n";
$ww = vraag('Nieuw wachtwoord voor de app (minstens 10 tekens): ');
if ($ww !== '') {
    if (mb_strlen($ww) < 10) exit("Te kort. Er is niets gewijzigd.\n");
    if ($ww !== vraag('Nog een keer: ')) exit("De wachtwoorden zijn niet gelijk. Er is niets gewijzigd.\n");
    $config['wachtwoord_hash'] = password_hash($ww, PASSWORD_DEFAULT);
}
$sleutel = vraag('Google Translate API-sleutel: ');
if ($sleutel !== '') $config['google_sleutel'] = $sleutel;

umask(0077);
file_put_contents($bestand, json_encode($config, JSON_PRETTY_PRINT));
chmod($bestand, 0600);
echo "Opgeslagen.\n";
