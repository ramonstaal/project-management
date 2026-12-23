<?php
declare(strict_types=1);
// Toont een foto of bestand bij een aanvraag, alleen na inloggen
require __DIR__ . '/sessie.php';
require __DIR__ . '/../inc/bijlagen.php';

ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
start_sessie();
if (!ingelogd($hash)) { header('Location: ./'); exit; }
session_write_close();

$b = sql('SELECT * FROM bijlagen WHERE id = ?', [(int) ($_GET['id'] ?? 0)])->fetch();
$pad = $b ? BIJLAGEN . "/{$b['aanvraag_id']}/{$b['bestand']}" : '';
if (!$b || !is_file($pad)) { http_response_code(404); exit('Dit bestand bestaat niet meer.'); }
header('Cache-Control: private, max-age=86400');
header('Content-Type: ' . MIME[pathinfo($pad, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize($pad));
// Een foto opent in de browser, een bestand van een onbekende wordt gedownload
header('Content-Disposition: ' . ($b['type'] === 'foto' ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($b['naam']));
readfile($pad);
