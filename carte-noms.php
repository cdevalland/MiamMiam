<?php
/*
 * Noms des villes et des villages, pour la carte de la cave (public, toujours les mêmes : le navigateur les garde un mois).
 *   carte-noms.php            : les villes d'au moins 100 000 habitants
 *   carte-noms.php?villes=1   : celles d'au moins 20 000 habitants
 *   carte-noms.php?carre=4,44 : tous les lieux du carré de 2 degrés dont le coin sud-ouest est à 4° est, 44° nord
 *   carte-noms.php?q=gigon    : des lieux pour ce début de nom, ou ce code postal
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';
require __DIR__ . '/inc/cave-carte.php';

if (isset($_GET['q'])) {
    $r = is_string($_GET['q']) ? lieux_proposer(mb_substr($_GET['q'], 0, 100)) : [];
} elseif (isset($_GET['carre'])) {
    $r = is_string($_GET['carre']) && preg_match('/^(-?\d{1,2}),(\d{1,2})$/', $_GET['carre'], $m) ? lieux_carre((int) $m[1], (int) $m[2]) : [];
} else {
    $r = lieux_grands(isset($_GET['villes']) ? 20000 : 100000);
}
if (!ini_get('zlib.output_compression')) {
    ob_start('ob_gzhandler');
}
header('Content-Type: application/json; charset=utf-8');
header_remove('Set-Cookie'); // réponse gardée en cache : elle ne doit rien contenir de personnel
header('Cache-Control: public, max-age=2592000');
echo json_encode($r, JSON_UNESCAPED_UNICODE);
