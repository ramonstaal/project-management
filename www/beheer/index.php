<?php
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
// De taal is nodig voor het inloggen. Lukt het lezen niet, dan start de app in het Nederlands.
require __DIR__ . '/../inc/db.php';
try { $talen = talen(); } catch (Throwable $e) { error_log((string) $e); $talen = TALEN_UIT; }
$versie = max(array_map('filemtime', glob(__DIR__ . '/i18n/*.json')));
$v = fn($f) => $f . '?v=' . filemtime(__DIR__ . "/$f");
?>
<!doctype html>
<html lang="nl" data-talen="<?= (int) $talen['aan'] ?>" data-taal="<?= $talen['standaard'] ?>" data-versie="<?= $versie ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Nima Projects beheer</title>
<meta name="robots" content="noindex">
<meta name="theme-color" content="#eeeeec">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="../img/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="icoon-192.png">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;600&family=Vazirmatn:wght@400;500;600&display=swap">
<link rel="stylesheet" href="<?= $v('app.css') ?>">
</head>
<body>
<aside id="menu" hidden></aside>
<div id="app"></div>
<div id="melding" role="status"></div>
<noscript>JavaScript is nodig voor deze app.</noscript>
<script src="<?= $v('i18n.js') ?>"></script>
<script src="<?= $v('offerte.js') ?>"></script>
<script src="<?= $v('app.js') ?>"></script>
</body>
</html>
