<?php
declare(strict_types=1);
// Gedeeld door api.php en pdf.php: instellingen lezen en de sessie starten

// Buiten de webmap, dus niet op te vragen via de browser
const PRIVE = __DIR__ . '/../../prive';

function maak_map(string $map, int $rechten = 0755): void {
    if (!is_dir($map) && !mkdir($map, $rechten, true)) throw new RuntimeException("Map maken mislukt: $map");
}

$config = json_decode((string) @file_get_contents(PRIVE . '/config.json'), true) ?: [];
$hash = (string) ($config['wachtwoord_hash'] ?? '');

function start_sessie(): void {
    $lokaal = in_array(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0], ['localhost', '127.0.0.1'], true);
    maak_map(PRIVE . '/sessies', 0700);
    session_name('beheer');
    session_start([
        'save_path' => PRIVE . '/sessies', 'use_strict_mode' => 1, 'gc_maxlifetime' => 5184000,
        'cookie_lifetime' => 5184000, 'cookie_path' => '/beheer/', 'cookie_httponly' => 1,
        'cookie_samesite' => 'Strict', 'cookie_secure' => $lokaal ? 0 : 1,
    ]);
}
function ingelogd(string $hash): bool { return $hash !== '' && hash_equals(hash('sha256', $hash), (string) ($_SESSION['wie'] ?? '')); }
