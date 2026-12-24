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
 *   action=cave-avis        : ma note, mon favori ou mon commentaire sur un vin
 *   action=cave-mouvement   : entrée ou sortie de bouteilles
 *   action=cave-achat       : corriger un achat (nombre, prix, vendeur, date)
 *   action=cave-annuler     : efface une ligne de l'historique d'un vin
 *   action=cave-plan       : range, déplace ou change les emplacements, et renvoie le plan
 *   action=cave-contact    : crée, modifie, supprime ou réunit des contacts
 *   action=cave-lieu       : choisit à la main d'où vient un vin, pour la carte
 *   action=cave-gout        : corrige les curseurs de goût d'un vin
 *   action=cave-texte       : corrige le descriptif d'une région ou d'une appellation
 *   action=congelateur     : range, sort, modifie des produits, règle les congélateurs et les durées, et renvoie l'état
 *   action=garde-manger   : change le garde-manger du foyer (voir garde_changement) et renvoie son état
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
        if (isset($corps['cave_affichage']) && is_array($corps['cave_affichage'])) {
            $ch['cave_affichage'] = $corps['cave_affichage'];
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

    case 'cave-avis':
    case 'cave-mouvement':
    case 'cave-achat':
    case 'cave-annuler':
    case 'cave-gout':
        if (!schema_a_jour()) {
            repondre(['erreur' => 'La base de MiamMiam attend une mise à jour (page Installation).'], 503);
        }
        $vin = vin_charger((int) ($corps['id'] ?? 0), $moi);
        if (!$vin) {
            repondre(['erreur' => 'Ce vin n\'est pas, ou plus, dans ta cave.'], 404);
        }
        // Ma note : 1 à 5, 0 pour l'effacer. Elle peut aussi accompagner la sortie d'une bouteille bue.
        $avis = [];
        if (isset($corps['note'])) {
            $note = filter_var($corps['note'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 5]]);
            if ($note === false) {
                repondre(['erreur' => 'Note non valable.'], 400);
            }
            $avis['note'] = $note ?: null;
        }
        try {
            en_transaction(function () use ($action, $corps, $vin, $moi, $avis): void {
                if ($action === 'cave-avis') {
                    if (isset($corps['favori'])) {
                        $avis['favori'] = $corps['favori'] ? 1 : 0;
                    }
                    if (isset($corps['commentaire'])) {
                        $avis['commentaire'] = mb_substr(trim((string) $corps['commentaire']), 0, 2000);
                    }
                } elseif ($action === 'cave-mouvement') {
                    vin_bouger($vin['id'], $moi, ($corps['sens'] ?? '') === 'entree' ? 'entree' : 'sortie', $corps);
                } elseif ($action === 'cave-achat') {
                    vin_modifier_achat($vin['id'], (int) ($corps['mouvement'] ?? 0), $vin['foyer_id'], $corps);
                } elseif ($action === 'cave-annuler') {
                    vin_annuler_mouvement($vin['id'], (int) ($corps['mouvement'] ?? 0), $vin['foyer_id']);
                } else {
                    $gout = is_array($corps['gout'] ?? null) ? array_intersect_key($corps['gout'], MM_GOUTS) : [];
                    foreach ($gout as $axe => $val) {
                        bdd()->prepare('UPDATE ' . table('vins') . " SET $axe = ? WHERE id = ?")->execute([max(0, min(100, (int) $val)), $vin['id']]);
                    }
                    if ($gout) {
                        bdd()->prepare('UPDATE ' . table('vins') . ' SET gout_source = ?, modifie_le = ? WHERE id = ?')
                            ->execute(['Réglé par ' . $moi['prenom'] . '.', maintenant(), $vin['id']]);
                    }
                }
                vin_avis_enregistrer($vin['id'], $moi['id'], $avis);
            });
        } catch (RuntimeException $ex) {
            if ($ex instanceof PDOException) {
                throw $ex;
            }
            repondre(['erreur' => $ex->getMessage()], 400);
        }
        repondre(['vin' => vin_etat(vin_charger($vin['id'], $moi))]);

    case 'cave-plan':
        if (!schema_a_jour()) {
            repondre(['erreur' => 'La base de MiamMiam attend une mise à jour (page Installation).'], 503);
        }
        $monFoyer = foyer_de($moi['id']);
        $quoi = (string) ($corps['quoi'] ?? '');
        $places = is_array($corps['places'] ?? null) ? array_slice(array_values($corps['places']), 0, 999) : [];
        $nom = mb_substr(trim((string) ($corps['nom'] ?? '')), 0, 60);
        $lettre = (string) ($corps['lieu'] ?? '');
        $plus = [];
        if (in_array($quoi, ['poser', 'retirer', 'deplacer', 'sortir'], true)) {
            $vin = vin_charger((int) ($corps['vin'] ?? 0), $moi);
            if (!$vin) {
                repondre(['erreur' => 'Ce vin n\'est pas, ou plus, dans ta cave.'], 404);
            }
        }
        try {
            en_transaction(function () use ($quoi, $corps, $monFoyer, $places, $nom, $lettre, $moi, &$vin, &$plus): void {
                match ($quoi) {
                    ''          => null, // seulement relire le plan
                    'poser'     => plan_poser($monFoyer, $vin['id'], $places),
                    'retirer'   => plan_retirer($monFoyer, $vin['id'], $places),
                    'deplacer'  => plan_deplacer($monFoyer, $corps['de'] ?? '', $corps['vers'] ?? '', $vin['id']),
                    'sortir'    => vin_bouger($vin['id'], $moi, 'sortie', ['nombre' => 1, 'raison' => $corps['raison'] ?? 'bue', 'places' => $places]),
                    'lieu'      => $lettre === '' ? $plus['lieu'] = lieu_creer($monFoyer, $nom, casiers_lire($corps['casiers'] ?? null))
                        : $plus['perdues'] = lieu_modifier($monFoyer, $lettre, $nom, casiers_lire($corps['casiers'] ?? null), $corps['avant'] ?? null),
                    'supprimer' => lieu_supprimer($monFoyer, $lettre),
                    default     => throw new RuntimeException('Action inconnue.'),
                };
            });
        } catch (RuntimeException $ex) {
            if ($ex instanceof PDOException) {
                throw $ex;
            }
            repondre(['erreur' => $ex->getMessage()], 400);
        }
        repondre($plus + ['plan' => plan_etat($moi)]);

    case 'cave-contact':
        if (!schema_a_jour()) {
            repondre(['erreur' => 'La base de MiamMiam attend une mise à jour (page Installation).'], 503);
        }
        $monFoyer = foyer_de($moi['id']);
        $id = (int) ($corps['id'] ?? 0);
        $autre = (int) ($corps['autre'] ?? 0);
        try {
            en_transaction(function () use ($corps, $monFoyer, $autre, &$id): void {
                match ((string) ($corps['quoi'] ?? '')) {
                    'enregistrer' => $id = contact_enregistrer($monFoyer, $id, $corps),
                    'supprimer'   => contact_supprimer($monFoyer, $id),
                    'reunir'      => contact_reunir($monFoyer, $id, $autre), // on garde « id »
                    'differents'  => contacts_differents($monFoyer, $id, $autre),
                    default       => throw new RuntimeException('Action inconnue.'),
                };
            });
        } catch (RuntimeException $ex) {
            if ($ex instanceof PDOException) {
                throw $ex;
            }
            repondre(['erreur' => $ex->getMessage()], 400);
        }
        repondre(['id' => $id]);

    case 'cave-lieu':
        if (!schema_a_jour()) {
            repondre(['erreur' => 'La base de MiamMiam attend une mise à jour (page Installation).'], 503);
        }
        require_once __DIR__ . '/inc/cave-carte.php';
        $vin = vin_charger((int) ($corps['id'] ?? 0), $moi);
        if (!$vin) {
            repondre(['erreur' => 'Ce vin n\'est pas, ou plus, dans ta cave.'], 404);
        }
        try {
            vin_lieu_enregistrer($vin, is_string($corps['lieu'] ?? null) ? $corps['lieu'] : '', $corps['lon'] ?? null, $corps['lat'] ?? null);
        } catch (RuntimeException $ex) {
            if ($ex instanceof PDOException) {
                throw $ex;
            }
            repondre(['erreur' => $ex->getMessage()], 400);
        }
        repondre(['ok' => true]);

    case 'cave-texte':
        if (!schema_a_jour()) {
            repondre(['erreur' => 'La base de MiamMiam attend une mise à jour (page Installation).'], 503);
        }
        $genre = ($corps['genre'] ?? '') === 'region' ? 'region' : 'appellation';
        $nom = mb_substr(trim((string) ($corps['nom'] ?? '')), 0, 100);
        $texte = mb_substr(trim((string) ($corps['texte'] ?? '')), 0, 3000);
        if ($nom === '') {
            repondre(['erreur' => 'Nom manquant.'], 400);
        }
        $monFoyer = foyer_de($moi['id']);
        if ($texte === '') { // effacé : on revient au texte de départ, s'il y en a un
            bdd()->prepare('DELETE FROM ' . table('vins_textes') . ' WHERE foyer_id = ? AND genre = ? AND nom = ?')->execute([$monFoyer, $genre, $nom]);
        } else {
            bdd()->prepare('REPLACE INTO ' . table('vins_textes') . ' (foyer_id, genre, nom, texte, source) VALUES (?, ?, ?, ?, ?)')
                ->execute([$monFoyer, $genre, $nom, $texte, 'Écrit par ' . $moi['prenom'] . '.']);
        }
        repondre(cave_texte($monFoyer, $genre, $nom));

    case 'congelateur':
        if (!schema_a_jour()) {
            repondre(['erreur' => 'La base de MiamMiam attend une mise à jour (page Installation).'], 503);
        }
        // Avec une photo, la demande arrive comme un formulaire ; trop lourde, PHP la vide entièrement
        if (!$corps && str_starts_with((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/')) {
            repondre(['erreur' => 'La photo est trop lourde pour le serveur.'], 400);
        }
        $monFoyer = foyer_de($moi['id']);
        $id = (int) ($corps['id'] ?? 0);
        $nouvelle = null;   // photo reçue
        $aEffacer = [];
        $plus = [];
        try {
            if (($corps['quoi'] ?? '') === 'enregistrer' && isset($_FILES['photo'])) {
                if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('La photo n\'a pas pu être envoyée. Essaie avec une photo plus légère.');
                }
                [$nouvelle] = photo_convertir($_FILES['photo']['tmp_name']);
            }
            en_transaction(function () use ($corps, $monFoyer, $moi, $id, $nouvelle, &$aEffacer, &$plus): void {
                $lettre = (string) ($corps['lieu'] ?? '');
                match ((string) ($corps['quoi'] ?? '')) {
                    ''            => null, // seulement relire
                    'enregistrer' => $aEffacer[] = produit_enregistrer($monFoyer, $moi, $id, $corps, $nouvelle),
                    'sortir'      => $plus['sorti'] = produit_sortir($monFoyer, $id, (int) ($corps['nombre'] ?? 0)),
                    'supprimer'   => $plus['sorti'] = produit_sortir($monFoyer, $id, null),
                    'remettre'    => produit_remettre($monFoyer, $id, (int) ($corps['nombre'] ?? 0)),
                    'appareil'    => appareil_enregistrer($monFoyer, $lettre, (string) ($corps['nom'] ?? ''), $corps['tiroirs'] ?? null),
                    'appareil-supprimer' => $aEffacer = appareil_supprimer($monFoyer, $lettre),
                    'durees'      => bdd()->prepare('UPDATE ' . table('foyers') . ' SET congelateur = ? WHERE id = ?')
                        ->execute([json_encode(durees_lire($corps['durees'] ?? null)), $monFoyer]),
                    default       => throw new RuntimeException('Action inconnue.'),
                };
                if (($corps['quoi'] ?? '') === 'enregistrer') {
                    array_push($aEffacer, ...reserves_nettoyer($monFoyer));
                }
            });
        } catch (Throwable $ex) {
            if ($nouvelle !== null) {
                photo_supprimer_fichiers($nouvelle);
            }
            if (!$ex instanceof RuntimeException || $ex instanceof PDOException) {
                throw $ex;
            }
            repondre(['erreur' => $ex->getMessage()], 400);
        }
        array_map('photo_supprimer_fichiers', array_filter($aEffacer));
        repondre($plus + ['etat' => congelateur_etat($moi)]);

    case 'garde-manger':
        if (!schema_a_jour()) {
            repondre(['erreur' => 'La base de MiamMiam attend une mise à jour (page Installation).'], 503);
        }
        $monFoyer = foyer_de($moi['id']);
        try {
            en_transaction(fn() => garde_changement($corps, $moi, $monFoyer));
        } catch (PDOException $ex) {
            throw $ex;
        } catch (RuntimeException $ex) {
            repondre(['erreur' => $ex->getMessage()], 400);
        }
        repondre(['etat' => garde_etat($moi)]);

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
            repondre(['recettes' => array_values(array_map('courses_recette', $recettes)), 'listes' => $etat['listes'], 'maison' => $etat['maison'], 'garde' => $etat['garde']]);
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
