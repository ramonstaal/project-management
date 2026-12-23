<?php
declare(strict_types=1);
require __DIR__ . '/sessie.php';
require __DIR__ . '/../inc/offerte.php';

ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
start_sessie();
if (!ingelogd($hash)) { header('Location: ./'); exit; }
session_write_close();

$soort = ($_GET['soort'] ?? '') === 'factuur' ? 'factuur' : 'offerte';
$rij = sql('SELECT * FROM ' . ($soort === 'factuur' ? 'facturen' : 'offertes') . ' WHERE id = ?', [(int) ($_GET['id'] ?? 0)])->fetch();
if (!$rij) { http_response_code(404); exit('Dit document bestaat niet meer.'); }
$nummer = $rij['nummer'] ?? 'Concept';
if ($soort === 'factuur' && $rij['definitief']) {
    $pdf = file_get_contents(PRIVE . "/facturen/$nummer.pdf"); // precies zoals hij definitief is gemaakt
} else {
    $data = lees_document($soort, $rij);
    if ($soort === 'factuur') $data['datum'] = date('Y-m-d');
    $credit = empty($rij['credit_van']) ? null : sql('SELECT nummer FROM facturen WHERE id = ?', [$rij['credit_van']])->fetchColumn();
    $pdf = document_pdf($soort, $nummer, $data, $credit ?: null);
}
if ($pdf === false) { http_response_code(500); exit('De PDF kan niet worden geopend.'); }
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . ucfirst($soort) . "-$nummer.pdf\"");
header('Content-Length: ' . strlen($pdf));
echo $pdf;
