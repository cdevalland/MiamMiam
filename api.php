<?php
/*
 * Petites actions appelées par le JavaScript des pages (réponses en JSON).
 * POST seulement, avec l'en-tête X-CSRF (jeton anti-falsification).
 *
 *   action=reglages : enregistre le filtre par défaut et/ou les options d'affichage
 *   action=note     : ma note d'une recette (1 à 5, 0 pour l'effacer)
 *   action=faite    : « je l'ai faite aujourd'hui » (une fois par jour au plus)
 *   action=privee   : rendre une de mes recettes privée, ou la partager à nouveau
 *   action=courses  : applique des changements aux listes du foyer et renvoie leur état
 *   action=courses-recettes : les recettes que je peux ajouter aux courses
 *   action=courses-recette  : les ingrédients d'une recette, pour les ajouter aux courses
 *   action=planning : applique des changements au planning du foyer et renvoie son état
 *   action=planning-courses : les ingrédients de plusieurs recettes du planning, et les listes de courses
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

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

    case 'note':
        $r = recette_charger((int) ($corps['id'] ?? 0), $moi);
        $note = (int) ($corps['note'] ?? -1);
        if (!$r || $note < 0 || $note > 5) {
            repondre(['erreur' => 'Recette ou note non valable.'], 400);
        }
        if ($note === 0) {
            bdd()->prepare('DELETE FROM ' . table('notes') . ' WHERE recette_id = ? AND utilisateur_id = ?')->execute([$r['id'], $moi['id']]);
        } else {
            bdd()->prepare('REPLACE INTO ' . table('notes') . ' (recette_id, utilisateur_id, note, modifie_le) VALUES (?, ?, ?, ?)')
                ->execute([$r['id'], $moi['id'], $note, maintenant()]);
        }
        repondre(['ok' => true, 'note' => $note]);

    case 'faite':
        $r = recette_charger((int) ($corps['id'] ?? 0), $moi);
        if (!$r) {
            repondre(['erreur' => 'Recette introuvable.'], 404);
        }
        $deja = bdd()->prepare('SELECT COUNT(*) FROM ' . table('cuisinees') . ' WHERE recette_id = ? AND utilisateur_id = ? AND le = CURDATE()');
        $deja->execute([$r['id'], $moi['id']]);
        $etaitDeja = (int) $deja->fetchColumn() > 0;
        if (!$etaitDeja) {
            bdd()->prepare('INSERT INTO ' . table('cuisinees') . ' (recette_id, utilisateur_id, le) VALUES (?, ?, CURDATE())')->execute([$r['id'], $moi['id']]);
        }
        repondre(['ok' => true, 'deja' => $etaitDeja] + cuisinee_resume($r['id'], $moi['id']));

    case 'privee':
        $r = recette_charger((int) ($corps['id'] ?? 0), $moi);
        if (!$r || $r['utilisateur_id'] !== $moi['id']) {
            repondre(['erreur' => 'Seul l\'auteur peut changer cela.'], 403);
        }
        $p = !empty($corps['privee']) ? 1 : 0;
        bdd()->prepare('UPDATE ' . table('recettes') . ' SET privee = ? WHERE id = ?')->execute([$p, $r['id']]);
        repondre(['ok' => true, 'privee' => (bool) $p]);

    case 'courses':
    case 'courses-recettes':
    case 'courses-recette':
        if (!schema_a_jour()) {
            repondre(['erreur' => 'La base de MiamMiam attend une mise à jour (page Installation).'], 503);
        }
        if ($action === 'courses-recettes') {
            repondre(['recettes' => courses_recettes($moi)]);
        }
        if ($action === 'courses-recette') {
            $r = recette_charger((int) ($corps['id'] ?? 0), $moi);
            if (!$r) {
                repondre(['erreur' => 'Recette introuvable.'], 404);
            }
            repondre(['recette' => courses_recette($r)] + courses_etat($moi));
        }
        $changements = is_array($corps['changements'] ?? null) ? $corps['changements'] : [];
        if (count($changements) > 1000) {
            repondre(['erreur' => 'Trop de changements à la fois.'], 400);
        }
        if ($changements) {
            courses_appliquer($changements, $moi);
        }
        $etat = courses_etat($moi);
        // Rien de neuf depuis la dernière fois : réponse courte
        repondre(($corps['version'] ?? '') === $etat['version'] ? ['version' => $etat['version'], 'quand' => $etat['quand']] : $etat);

    case 'planning':
    case 'planning-courses':
        if (!schema_a_jour()) {
            repondre(['erreur' => 'La base de MiamMiam attend une mise à jour (page Installation).'], 503);
        }
        if ($action === 'planning-courses') {
            $ids = is_array($corps['ids'] ?? null) ? array_slice(array_unique(array_map('intval', $corps['ids'])), 0, 100) : [];
            $recettes = array_filter(array_map(fn($id) => recette_charger($id, $moi), $ids));
            $etat = courses_etat($moi);
            repondre(['recettes' => array_values(array_map('courses_recette', $recettes)), 'listes' => $etat['listes'], 'maison' => $etat['maison']]);
        }
        $changements = is_array($corps['changements'] ?? null) ? $corps['changements'] : [];
        if (count($changements) > 1000) {
            repondre(['erreur' => 'Trop de changements à la fois.'], 400);
        }
        if ($changements) {
            planning_appliquer($changements, $moi);
        }
        $etat = planning_etat($moi);
        repondre(($corps['version'] ?? '') === $etat['version'] ? ['version' => $etat['version'], 'quand' => $etat['quand']] : $etat);

    default:
        repondre(['erreur' => 'Action inconnue.'], 400);
}
