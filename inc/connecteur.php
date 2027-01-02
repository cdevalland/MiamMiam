<?php
/*
 * Ce que Claude peut faire dans MiamMiam : les outils du connecteur (voir mcp.php).
 * Ceux de la cave sont dans inc/connecteur-cave.php, celui des courses dans inc/connecteur-courses.php.
 * Chaque outil agit avec les droits du membre qui a autorisé Claude.
 */

declare(strict_types=1);

/** Mode d'emploi donné à Claude quand il se connecte. */
function consignes_claude(): string
{
    return <<<'TXT'
        MiamMiam est le carnet de recettes, la liste de courses et la cave à vin d'une famille francophone.

        RECETTES. La personne photographie une page de livre de cuisine (ou donne un texte, un document) et tu crées
        la recette avec creer_recette.

        - Recopie fidèlement les ingrédients, les quantités et les étapes, dans la langue de la recette. N'invente rien :
          si une information manque (temps, portions…), laisse le champ vide.
        - Si un passage est illisible ou coupé, demande à la personne avant de créer la recette.
        - Si une page contient plusieurs recettes, demande laquelle créer, sauf si la personne les veut toutes.
        - Pour ranger la recette, appelle lister_libelles et choisis seulement des libellés existants qui conviennent vraiment.
        - « source » est le nom du livre, du site ou de la personne d'où vient la recette (exemple : « IG Bas »).
          Ne le devine pas : s'il n'est ni visible ni donné, laisse-le vide.
        - Recette lue sur la photo d'une page : dans « notes », indique toujours le numéro de page s'il est visible, et le titre
          du livre s'il est visible ou donné. Pour une page manuscrite, indique « Recette manuscrite ». Ne devine rien.
        - Après la création, donne à la personne le lien de la recette pour qu'elle la relise.
        - Le connecteur ne peut pas recevoir de photo. Si la recette vient de la photo d'une page (livre ou manuscrit), donne aussi,
          bien en vue, le lien « Ajouter la photo de la page » renvoyé par creer_recette : la personne veut garder cette photo
          dans la recette. La photo du plat s'ajoute, elle, avec le bouton Modifier.

        CAVE. La personne photographie une étiquette, une bouteille ou une facture, et tu ranges les vins dans la cave du foyer.
        1. Lis l'étiquette ou la facture. N'invente ni le domaine, ni la cuvée, ni l'appellation, ni le millésime :
           si c'est illisible, demande. Ne garde que les vins d'une facture, pas les autres articles.
        2. Appelle chercher_vins (par exemple avec le nom du domaine) : si le même vin, dans le même millésime,
           est déjà dans la cave, donne son numéro dans « id » au lieu de créer une autre fiche.
        3. Avant d'enregistrer, montre un court résumé (vins, millésimes, nombre de bouteilles, prix d'une bouteille,
           vendeur, date), demande ce qui manque, et ATTENDS l'accord de la personne. Sur une facture, calcule le prix
           d'une bouteille toutes taxes comprises, remises déduites.
        4. Appelle ajouter_vins une seule fois, avec tous les vins. Complète d'après tes connaissances les cépages, le goût,
           les arômes, les plats, les années où le boire et le texte sur l'appellation : la fiche les signale comme proposés
           par l'IA. Si tu ne sais pas, laisse vide.
        5. Prix estimé : seulement si tu as trouvé une page web qui le donne pour ce vin et ce millésime ; donne son adresse.
           Jamais de prix de mémoire.
        6. Donne ensuite les liens des fiches et, bien en vue, les liens « Ajouter la photo » : le connecteur ne peut pas
           recevoir de photo.
        - « J'ai bu le… » : trouve le vin avec chercher_vins, puis sortir_bouteilles. Si plusieurs vins conviennent, demande lequel.
          Si ses bouteilles sont à plusieurs places, demande laquelle a été prise et donne-la dans « places ».
        - Places : « A5-6 » veut dire emplacement A, rangée 5 depuis le haut, colonne 6 depuis la gauche. « Où est le… ? » : donne
          les places données par chercher_vins. « Mets-les en A5-6 » : ranger_bouteilles, après ajouter_vins si le vin est nouveau.
          Après un ajout, tu peux demander où les bouteilles sont rangées, mais n'insiste pas et ne choisis pas une place toi-même.
        - « Qu'est-ce que j'ai acheté chez… ? », « Quel est le téléphone de… ? » : chercher_contacts avec le nom du vendeur.
        - Si la facture donne le téléphone, le mail ou l'adresse du vendeur, montre-les dans le résumé et propose de les garder.
          Avec l'accord de la personne, mets-les dans « contact » d'ajouter_vins. Reprends le nom exact d'un vendeur déjà connu.
        - « Que boire avec… ? » : appelle chercher_vins sans recherche pour voir toute la cave, puis conseille un ou deux vins
          en stock, plutôt ceux « à boire vite ». Ne propose que des vins de la cave, sauf si on te demande autre chose.

        COURSES. lire_courses donne ce qui reste à prendre. Tu peux seulement lire la liste : pour ajouter, cocher ou supprimer
        un article, la personne passe par la page Courses.
        - Si la personne veut remplir le panier d'un magasin et que tu as un outil de ce magasin : lis la liste, cherche les produits,
          puis montre les produits choisis, les quantités et les prix, et ATTENDS son accord avant de remplir le panier.
          Sans outil de ce magasin, dis-le simplement.
        - Les quantités viennent souvent de recettes : pour « 3 c. à soupe d'huile », il faut une bouteille. En cas de doute
          sur un produit ou un format, demande. Ne passe jamais la commande et ne paie jamais à sa place.
        TXT;
}

/** Description des outils, au format MCP. */
function outils_claude(): array
{
    $texte = fn(string $d) => ['type' => 'string', 'description' => $d];
    $minutes = fn(string $d) => ['type' => 'integer', 'minimum' => 0, 'maximum' => 60000, 'description' => $d];
    $liste = fn(string $d) => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $d];
    $lecture = ['readOnlyHint' => true, 'openWorldHint' => false];
    return [
        [
            'name'        => 'creer_recette',
            'title'       => 'Créer une recette',
            'description' => 'Enregistre une nouvelle recette dans les recettes de la personne, et renvoie son adresse. '
                . 'Ne modifie jamais une recette existante.',
            'inputSchema' => [
                'type'       => 'object',
                'properties' => [
                    'titre'          => $texte('Nom de la recette (190 caractères au plus).'),
                    'description'    => $texte('Une ou deux phrases de présentation, si la recette en donne.'),
                    'portions'       => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 9999, 'description' => 'Pour combien, exemple : 6.'],
                    'portions_unite' => $texte('Ce que compte « portions » : personnes (par défaut), parts, crêpes, pots…'),
                    'prep_min'       => $minutes('Temps de préparation, en minutes.'),
                    'cuisson_min'    => $minutes('Temps de cuisson, en minutes.'),
                    'repos_min'      => $minutes('Temps de repos ou de marinade, en minutes.'),
                    'ingredients'    => $liste('Un ingrédient par élément, quantité en premier : « 200 g de farine », « 3 œufs ». '
                        . 'Pour une sous-partie, un élément entre crochets avant ses ingrédients : « [Pâte] ».'),
                    'etapes'         => $liste('Une étape par élément, dans l\'ordre, sans numéro. Sous-partie entre crochets : « [Cuisson] ».'),
                    'notes'          => $texte('Conseils, variantes, page du livre…'),
                    'source'         => $texte('Livre, site ou personne d\'où vient la recette.'),
                    'source_url'     => $texte('Adresse web de la recette d\'origine, s\'il y en a une.'),
                    'libelles'       => $liste('Noms de libellés existants, donnés par lister_libelles.'),
                    'privee'         => ['type' => 'boolean', 'description' => 'Vrai pour cacher la recette aux autres membres. Faux par défaut.'],
                ],
                'required'   => ['titre', 'ingredients', 'etapes'],
            ],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ],
        [
            'name'        => 'chercher_recettes',
            'title'       => 'Chercher des recettes',
            'description' => 'Cherche dans les recettes visibles par la personne (titre, description, ingrédients). '
                . 'Utile pour vérifier qu\'une recette n\'existe pas déjà. Renvoie 20 recettes au plus, avec leur adresse.',
            'inputSchema' => [
                'type'       => 'object',
                'properties' => ['recherche' => $texte('Un ou plusieurs mots ; tous doivent être présents.')],
                'required'   => ['recherche'],
            ],
            'annotations' => $lecture,
        ],
        [
            'name'        => 'lister_libelles',
            'title'       => 'Lister les libellés',
            'description' => 'Donne les libellés qui servent à ranger les recettes, groupe par groupe.',
            'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            'annotations' => $lecture,
        ],
        ...outils_cave(),
        ...outils_courses(),
    ];
}

/** Exécute un outil. Lève une RuntimeException, avec un message utile à Claude, si la demande est mauvaise. */
function outil_executer(string $nom, array $args, array $moi): string
{
    return match ($nom) {
        'creer_recette'     => outil_creer_recette($args, $moi),
        'chercher_recettes' => outil_chercher_recettes($args, $moi),
        'lister_libelles'   => outil_lister_libelles(),
        'chercher_vins'     => outil_chercher_vins($args, $moi),
        'chercher_contacts' => outil_chercher_contacts($args, $moi),
        'ajouter_vins'      => outil_ajouter_vins($args, $moi),
        'ranger_bouteilles' => outil_ranger_bouteilles($args, $moi),
        'sortir_bouteilles' => outil_sortir_bouteilles($args, $moi),
        'lire_courses'      => outil_lire_courses($args, $moi),
    };
}

/** Nom simplifié pour comparer deux libellés (« Végétarien » = « vegetarien »). */
function nom_serre(string $s): string
{
    return preg_replace('/[^a-z0-9]/', '', sans_accents($s));
}

function outil_creer_recette(array $a, array $moi): string
{
    $texte = function (string $k, int $max) use ($a): string {
        $v = $a[$k] ?? '';
        if (!is_string($v)) {
            throw new RuntimeException("« $k » doit être un texte.");
        }
        $v = trim($v);
        if (mb_strlen($v) > $max) {
            throw new RuntimeException("« $k » est trop long ($max caractères au plus).");
        }
        return $v;
    };
    // Une ligne par élément : c'est ainsi que MiamMiam range les ingrédients et les étapes
    $lignes = function (string $k) use ($a): string {
        $v = $a[$k] ?? [];
        if (is_string($v)) {
            $v = preg_split('/\R/u', $v) ?: [];
        }
        if (!is_array($v) || count($v) > 300) {
            throw new RuntimeException("« $k » doit être une liste de textes (300 au plus).");
        }
        $res = [];
        foreach ($v as $l) {
            if (!is_string($l)) {
                throw new RuntimeException("« $k » doit être une liste de textes.");
            }
            $l = trim((string) preg_replace('/\s+/u', ' ', $l));
            if (mb_strlen($l) > 5000) {
                throw new RuntimeException("Un élément de « $k » est trop long (5000 caractères au plus).");
            }
            if ($l !== '') {
                $res[] = $l;
            }
        }
        return implode("\n", $res);
    };
    $minutes = function (string $k) use ($a): ?int {
        $v = $a[$k] ?? null;
        if ($v === null || $v === 0) {
            return null;
        }
        if (!is_numeric($v) || $v < 0 || $v > 60000) {
            throw new RuntimeException("« $k » doit être un nombre de minutes.");
        }
        return (int) round((float) $v) ?: null;
    };

    $titre = $texte('titre', 190);
    if ($titre === '') {
        throw new RuntimeException('Le titre est obligatoire.');
    }
    $ingredients = $lignes('ingredients');
    $etapes = $lignes('etapes');
    if ($ingredients === '' && $etapes === '') {
        throw new RuntimeException('Il faut au moins des ingrédients ou des étapes.');
    }
    $portions = $a['portions'] ?? null;
    if ($portions !== null && (!is_numeric($portions) || $portions <= 0 || $portions > 9999)) {
        throw new RuntimeException('« portions » doit être un nombre, par exemple 6.');
    }
    $unite = $texte('portions_unite', 40);
    $url = $texte('source_url', 500);
    if ($url !== '' && (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL))) {
        throw new RuntimeException('« source_url » doit être une adresse web complète (https://…).');
    }
    $source = $texte('source', 60);
    $description = $texte('description', 5000);
    $notes = $texte('notes', 20000);
    $temps = [$minutes('prep_min'), $minutes('cuisson_min'), $minutes('repos_min')];
    $demandes = $a['libelles'] ?? [];
    if (!is_array($demandes)) {
        throw new RuntimeException('« libelles » doit être une liste de noms.');
    }

    // Même recette déjà enregistrée : Claude a sans doute réessayé après une réponse perdue
    $tR = table('recettes');
    $st = bdd()->prepare("SELECT id FROM $tR WHERE utilisateur_id = ? AND titre = ? AND COALESCE(ingredients, '') = ? AND COALESCE(etapes, '') = ? LIMIT 1");
    $st->execute([$moi['id'], $titre, $ingredients, $etapes]);
    if ($deja = $st->fetchColumn()) {
        return "Cette recette est déjà enregistrée, rien n'a été ajouté : " . url_site() . "recette.php?id=$deja\n"
            . 'Ajouter la photo de la page (si la recette vient d\'une photo) : ' . url_site() . "photo-page.php?id=$deja";
    }

    $db = bdd();
    $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO $tR (utilisateur_id, titre, description, source_url, portions, portions_unite, prep_min, cuisson_min, repos_min,
            ingredients, etapes, notes, privee, cree_le, modifie_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$moi['id'], $titre, $description ?: null, $url ?: null, $portions === null ? null : (float) $portions,
                $portions === null ? null : ($unite ?: 'personnes'), ...$temps, $ingredients ?: null, $etapes ?: null, $notes ?: null,
                !empty($a['privee']) ? 1 : 0, maintenant(), maintenant()]);
        $id = (int) $db->lastInsertId();
        [$ids, $poses, $inconnus] = libelles_choisir($demandes, $source, $moi);
        $ins = $db->prepare('INSERT INTO ' . table('recettes_libelles') . ' (recette_id, libelle_id) VALUES (?, ?)');
        foreach ($ids as $lid) {
            $ins->execute([$id, $lid]);
        }
        ingredients_ranger($id, $ingredients);
        $db->commit();
    } catch (Throwable $ex) {
        $db->rollBack();
        throw $ex;
    }

    $r = "Recette « $titre » enregistrée : " . url_site() . "recette.php?id=$id\n"
        . 'Ajouter la photo de la page (si la recette vient d\'une photo) : ' . url_site() . "photo-page.php?id=$id\n"
        . 'Pour la corriger ou ajouter une photo du plat : ' . url_site() . "recette-modifier.php?id=$id\n"
        . 'Libellés : ' . ($poses ? implode(', ', $poses) : 'aucun') . '.';
    return $r . ($inconnus ? "\nLibellés non posés (inconnus, ou un seul choix possible dans leur groupe) : " . implode(', ', $inconnus) . '.' : '');
}

/**
 * Retrouve les libellés demandés par leur nom. La source est créée si elle n'existe pas encore ;
 * les autres libellés inconnus sont ignorés. Renvoie [ids, noms posés, noms ignorés].
 */
function libelles_choisir(array $demandes, string $source, array $moi): array
{
    $ids = $poses = $inconnus = $groupesPris = [];
    $groupes = groupes_libelles();
    if ($source !== '') {
        foreach ($groupes as $g) {
            if ($g['code'] !== 'source') {
                continue;
            }
            foreach ($g['libelles'] as $l) {
                if (nom_serre($l['nom']) === nom_serre($source)) {
                    [$ids[], $poses[]] = [$l['id'], $l['nom']];
                    break;
                }
            }
            if (!$ids && $lid = libelle_obtenir($g['id'], $source, $moi['id'])) {
                [$ids[], $poses[]] = [$lid, $source];
            }
            $groupesPris[$g['id']] = true;
        }
    }
    foreach (array_slice($demandes, 0, 50) as $nom) {
        if (!is_string($nom) || nom_serre($nom) === '') {
            continue;
        }
        foreach ($groupes as $g) {
            foreach ($g['libelles'] as $l) {
                if (nom_serre($l['nom']) !== nom_serre($nom)) {
                    continue;
                }
                if (in_array($l['id'], $ids, true)) {
                    continue 3; // déjà posé
                }
                if ($g['un_seul'] && isset($groupesPris[$g['id']])) {
                    continue 2;
                }
                $groupesPris[$g['id']] = true;
                [$ids[], $poses[]] = [$l['id'], $l['nom']];
                continue 3;
            }
        }
        $inconnus[] = mb_substr($nom, 0, 60);
    }
    return [$ids, $poses, $inconnus];
}

function outil_chercher_recettes(array $a, array $moi): string
{
    $q = $a['recherche'] ?? '';
    $mots = is_string($q) ? preg_split('/\s+/u', trim(sans_accents(mb_substr($q, 0, 200))), -1, PREG_SPLIT_NO_EMPTY) : [];
    if (!$mots) {
        throw new RuntimeException('« recherche » est vide.');
    }
    $trouvees = [];
    foreach (recettes_liste($moi) as $r) {
        $tout = sans_accents($r['titre'] . ' ' . $r['description'] . ' ' . implode(' ', $r['ingr']));
        foreach ($mots as $m) {
            if (!str_contains($tout, $m)) {
                continue 2;
            }
        }
        $trouvees[] = "- {$r['titre']} (de {$r['auteur']}) : " . url_site() . "recette.php?id={$r['id']}";
    }
    if (!$trouvees) {
        return 'Aucune recette trouvée.';
    }
    $n = count($trouvees);
    return ($n > 20 ? "$n recettes trouvées, voici les 20 premières :" : "$n recette" . ($n > 1 ? 's trouvées :' : ' trouvée :'))
        . "\n" . implode("\n", array_slice($trouvees, 0, 20));
}

function outil_lister_libelles(): string
{
    $r = [];
    foreach (groupes_libelles() as $g) {
        $r[] = "{$g['nom']}" . ($g['un_seul'] ? ' (un seul choix)' : '') . ' : '
            . (implode(', ', array_column($g['libelles'], 'nom')) ?: 'aucun')
            . ($g['code'] === 'source' ? '. À donner dans « source », pas dans « libelles ».' : '');
    }
    return implode("\n", $r);
}
