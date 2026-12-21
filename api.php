<?php
/*
 * Petites actions appelées par le JavaScript des pages (réponses en JSON).
 * POST seulement, avec l'en-tête X-CSRF (jeton anti-falsification).
 *
 *   action=reglages : enregistre le filtre par défaut et/ou les options d'affichage
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function repondre(array $donnees, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE);
    exit;
}

$moi = utilisateur_connecte();
if (!$moi) {
    repondre(['erreur' => 'Non connecté.'], 401);
}
if (!est_post() || !csrf_ok()) {
    repondre(['erreur' => 'Requête refusée. Recharge la page.'], 400);
}
$corps = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
$action = (string) ($_GET['action'] ?? $corps['action'] ?? '');

switch ($action) {
    case 'reglages':
        $ch = [];
        if (isset($corps['filtre']) && is_array($corps['filtre'])) {
            $ch['filtre'] = $corps['filtre'];
        }
        if (isset($corps['affichage']) && is_array($corps['affichage'])) {
            $ch['affichage'] = $corps['affichage'];
        }
        if (!$ch || strlen(json_encode($ch)) > 20000) {
            repondre(['erreur' => 'Réglages non valables.'], 400);
        }
        enregistrer_reglages($moi['id'], $ch);
        repondre(['ok' => true]);

    default:
        repondre(['erreur' => 'Action inconnue.'], 400);
}
