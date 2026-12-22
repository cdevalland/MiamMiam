<?php
/*
 * Outils du connecteur IA pour la cave : chercher, ajouter des vins, sortir des bouteilles.
 * L'IA complète les champs vides d'une fiche, mais ne remplace jamais ce qui y est déjà écrit.
 */

declare(strict_types=1);

/** Description des outils de la cave, au format MCP. */
function outils_cave(): array
{
    $texte = fn(string $d) => ['type' => 'string', 'description' => $d];
    $entier = fn(int $min, int $max, string $d) => ['type' => 'integer', 'minimum' => $min, 'maximum' => $max, 'description' => $d];
    $liste = fn(string $d) => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $d];
    $jour = $texte('Date au format AAAA-MM-JJ. Aujourd\'hui si elle est absente.');
    $an = (int) date('Y');
    $ecriture = ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
    return [
        [
            'name'        => 'chercher_vins',
            'title'       => 'Chercher dans la cave',
            'description' => 'Donne les vins de la cave du foyer : numéro, bouteilles restantes, quand les boire, goût, plats conseillés, adresse. '
                . 'Sans « recherche » : toute la cave.',
            'inputSchema' => [
                'type'       => 'object',
                'properties' => [
                    'recherche' => $texte('Un ou plusieurs mots (domaine, appellation, année, couleur, cépage…) ; tous doivent être présents. Vide : tous les vins.'),
                    'epuises'   => ['type' => 'boolean', 'description' => 'Vrai pour voir aussi les vins dont il ne reste rien. Toujours le cas quand « recherche » est donnée.'],
                ],
            ],
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ],
        [
            'name'        => 'ajouter_vins',
            'title'       => 'Ajouter des vins à la cave',
            'description' => 'Ajoute des bouteilles à la cave du foyer, un ou plusieurs vins à la fois. Crée les fiches qui manquent, et complète les champs vides de celles qui existent. '
                . 'À appeler seulement après l\'accord de la personne sur le résumé. Tout est enregistré, ou rien en cas d\'erreur.',
            'inputSchema' => [
                'type'       => 'object',
                'properties' => [
                    'vendeur' => $texte('Où les vins ont été achetés : domaine, caviste, magasin. Vide si inconnu.'),
                    'jour'    => ['description' => 'Date d\'achat, au format AAAA-MM-JJ. Aujourd\'hui si elle est absente.'] + $jour,
                    'en_plus' => ['type' => 'boolean', 'description' => 'Vrai seulement si MiamMiam a répondu que cet ajout vient déjà d\'être fait et que la personne confirme que ce sont d\'autres bouteilles.'],
                    'vins'    => [
                        'type' => 'array', 'minItems' => 1, 'maxItems' => 60,
                        'items' => [
                            'type'       => 'object',
                            'properties' => [
                                'id'          => $entier(1, 4294967295, 'Numéro du vin s\'il est déjà dans la cave (donné par chercher_vins). Les autres champs ne servent alors qu\'à compléter ce qui est vide.'),
                                'nombre'      => $entier(0, 999, 'Nombre de bouteilles à ajouter. 0 : compléter la fiche sans ajouter de bouteille.'),
                                'prix'        => ['type' => 'number', 'minimum' => 0, 'maximum' => 999999, 'description' => 'Prix d\'achat d\'UNE bouteille, en euros. Absent si inconnu ou si c\'est un cadeau.'],
                                'couleur'     => ['type' => 'string', 'enum' => array_keys(MM_COULEURS_VIN), 'description' => 'Obligatoire pour un nouveau vin. « bulles » pour tout effervescent, « moelleux » pour un blanc doux ou liquoreux.'],
                                'domaine'     => $texte('Domaine, château ou maison. Le domaine ou la cuvée est obligatoire pour un nouveau vin.'),
                                'cuvee'       => $texte('Nom de la cuvée, s\'il y en a un.'),
                                'appellation' => $texte('Appellation, sans « AOC », « appellation » ni « contrôlée ». Exemple : « Côtes de Provence ».'),
                                'region'      => $texte('Région viticole. Exemples : Provence, Vallée du Rhône, Sud-Ouest, Toscane.'),
                                'pays'        => $texte('Pays. France si absent.'),
                                'millesime'   => $entier(1850, $an, 'Année du vin. Absent si le vin n\'a pas de millésime.'),
                                'degre'       => ['type' => 'number', 'minimum' => 1, 'maximum' => 60, 'description' => 'Degré d\'alcool lu sur l\'étiquette.'],
                                'contenance'  => ['type' => 'number', 'minimum' => 5, 'maximum' => 3000, 'description' => 'En centilitres : 75 par défaut, 37.5, 150…'],
                                'cepages'     => $liste('Cépages, le principal en premier.'),
                                'boire_de'    => $entier(1850, $an + 100, 'Première année où le boire.'),
                                'boire_a'     => $entier(1850, $an + 100, 'Dernière année où le boire.'),
                                'gout'        => [
                                    'type' => 'object', 'description' => 'Goût, de 0 à 100 sur chaque axe.',
                                    'properties' => [
                                        'puissance' => $entier(0, 100, '0 léger, 100 puissant.'),
                                        'tanins'    => $entier(0, 100, '0 souple, 100 tannique. Rouges seulement.'),
                                        'sucre'     => $entier(0, 100, '0 sec, 100 moelleux.'),
                                        'acidite'   => $entier(0, 100, '0 peu acide, 100 acide.'),
                                    ],
                                ],
                                'aromes'      => $liste('Trois à cinq arômes, en un ou deux mots : fraise, agrumes, vanille.'),
                                'plats'       => $liste('Trois à cinq plats qui vont avec, en un à trois mots : canard, fromages affinés.'),
                                'texte_appellation' => $texte('Deux ou trois phrases simples sur l\'appellation et ses vins. Ignoré si le foyer en a déjà un.'),
                                'texte_region'      => $texte('Deux ou trois phrases simples sur la région viticole. Ignoré s\'il y en a déjà un.'),
                                'prix_estime'       => ['type' => 'number', 'minimum' => 0, 'maximum' => 999999, 'description' => 'Prix actuel d\'une bouteille, trouvé sur une page web. Demande « prix_estime_source ».'],
                                'prix_estime_source' => $texte('Adresse complète (https://…) de la page web qui donne ce prix.'),
                            ],
                            'required'   => ['nombre'],
                        ],
                    ],
                ],
                'required'   => ['vins'],
            ],
            'annotations' => $ecriture,
        ],
        [
            'name'        => 'sortir_bouteilles',
            'title'       => 'Sortir des bouteilles',
            'description' => 'Note qu\'une ou plusieurs bouteilles d\'un vin ont été bues, offertes ou cassées. La fiche est gardée.',
            'inputSchema' => [
                'type'       => 'object',
                'properties' => [
                    'id'      => $entier(1, 4294967295, 'Numéro du vin, donné par chercher_vins.'),
                    'nombre'  => $entier(1, 999, 'Nombre de bouteilles. 1 par défaut.'),
                    'raison'  => ['type' => 'string', 'enum' => array_keys(MM_RAISONS), 'description' => '« bue » par défaut ; « cassee » vaut aussi pour une bouteille bouchonnée.'],
                    'jour'    => $jour,
                    'note'    => $entier(1, 5, 'Nombre d\'étoiles, seulement si la personne en donne une.'),
                    'en_plus' => ['type' => 'boolean', 'description' => 'Vrai seulement si MiamMiam a répondu que cette sortie vient déjà d\'être notée et que la personne confirme que c\'en est une autre.'],
                ],
                'required'   => ['id'],
            ],
            'annotations' => $ecriture,
        ],
    ];
}

function cave_prete(): void
{
    if (!schema_a_jour()) {
        throw new RuntimeException('La base de MiamMiam attend une mise à jour : un administrateur doit ouvrir la page Installation.');
    }
}

/** « Château des Tilleuls, Saint-Émilion, 2016 ». */
function vin_nom_complet(array $v): string
{
    return implode(', ', array_filter([$v['domaine'], $v['cuvee'], $v['appellation'], $v['millesime'] ?: 'sans millésime',
        $v['contenance'] == 75 ? '' : str_replace('.', ',', (string) $v['contenance']) . ' cl']));
}

function outil_chercher_vins(array $a, array $moi): string
{
    cave_prete();
    $q = $a['recherche'] ?? '';
    $mots = is_string($q) ? preg_split('/[\s,]+/u', sans_accents(mb_substr($q, 0, 200)), -1, PREG_SPLIT_NO_EMPTY) : [];
    $r = [];
    $epuises = 0;
    foreach (cave_vins(foyer_de($moi['id']), $moi['id']) as $v) {
        $couleur = MM_COULEURS_VIN[$v['couleur']]['nom'];
        $tout = sans_accents(implode(' ', [$v['domaine'], $v['cuvee'], $v['appellation'], $v['region'], $v['pays'], $v['millesime'], $couleur, $v['cepages'], $v['plats'], $v['aromes']]));
        foreach ($mots as $m) {
            if (!str_contains($tout, $m)) {
                continue 2;
            }
        }
        if ($v['stock'] <= 0 && !$mots && empty($a['epuises'])) {
            $epuises++;
            continue;
        }
        $gout = [];
        foreach (MM_GOUTS as $k => [$nom]) {
            if ($v[$k] !== null) {
                $gout[] = mb_strtolower($nom) . " {$v[$k]}/100";
            }
        }
        $r[] = "- n° {$v['id']} : " . implode(' ; ', array_filter([
            vin_nom_complet($v), $couleur, $v['region'], $v['stock'] . ' bouteille' . ($v['stock'] > 1 ? 's' : ''), $v['stock'] > 0 ? vin_quand($v) : '',
            $v['boire_de'] || $v['boire_a'] ? 'garde ' . ($v['boire_de'] ?: '?') . '-' . ($v['boire_a'] ?: '?') : '',
            $v['cepages'], implode(', ', $gout), $v['plats'] === '' ? '' : 'plats : ' . $v['plats'],
            $v['note'] ? "ma note {$v['note']}/5" : '', $v['favori'] ? 'favori' : '', url_site() . 'vin.php?id=' . $v['id'],
        ]));
    }
    $n = count($r);
    if (!$n) {
        return $mots ? 'Aucun vin ne correspond dans la cave.' : 'Il n\'y a aucune bouteille dans la cave.';
    }
    return ($n > 200 ? "$n vins, voici les 200 premiers :" : "$n vin" . ($n > 1 ? 's' : '') . ' :') . "\n" . implode("\n", array_slice($r, 0, 200))
        . ($epuises ? "\n($epuises vin" . ($epuises > 1 ? 's épuisés non affichés' : ' épuisé non affiché') . '.)' : '');
}

/** Lit un vin donné par l'IA. Renvoie les colonnes de la fiche, vides comprises. */
function vin_lire_ia(array $x): array
{
    $texte = function (string $k, int $max) use ($x): string {
        $v = $x[$k] ?? '';
        if (!is_string($v)) {
            throw new RuntimeException("« $k » doit être un texte.");
        }
        $v = trim($v);
        if (mb_strlen($v) > $max) {
            throw new RuntimeException("« $k » est trop long ($max caractères au plus).");
        }
        return $v;
    };
    $liste = function (string $k, int $max) use ($x): string {
        $v = $x[$k] ?? [];
        $v = is_string($v) ? [$v] : $v;
        if (!is_array($v) || array_filter($v, fn($e) => !is_string($e))) {
            throw new RuntimeException("« $k » doit être une liste de textes.");
        }
        $v = virgules_ranger(implode(',', $v));
        if (mb_strlen($v) > $max) {
            throw new RuntimeException("« $k » est trop long ($max caractères au plus en tout).");
        }
        return $v;
    };
    $nombre = function (string $k, float $min, float $max, int $decimales) use ($x): ?float {
        $v = $x[$k] ?? null;
        if ($v === null || $v === '') {
            return null;
        }
        if (!is_numeric($v) || $v < $min || $v > $max || ($decimales === 0 && (float) $v !== floor((float) $v))) {
            throw new RuntimeException("« $k » doit être un nombre de $min à $max" . ($decimales ? '.' : ', sans virgule.'));
        }
        return round((float) $v, $decimales);
    };
    $entier = fn(string $k, int $min, int $max) => ($n = $nombre($k, $min, $max, 0)) === null ? null : (int) $n;
    $an = (int) date('Y');
    $v = [
        'couleur' => $texte('couleur', 10), 'domaine' => $texte('domaine', 120), 'cuvee' => $texte('cuvee', 120), 'appellation' => $texte('appellation', 100),
        'region' => $texte('region', 60), 'pays' => $texte('pays', 60), 'millesime' => $entier('millesime', 1850, $an),
        'degre' => $nombre('degre', 1, 60, 1), 'contenance' => $nombre('contenance', 5, 3000, 1),
        'cepages' => $liste('cepages', 250), 'aromes' => $liste('aromes', 400), 'plats' => $liste('plats', 400),
        'boire_de' => $entier('boire_de', 1850, $an + 100), 'boire_a' => $entier('boire_a', 1850, $an + 100),
        'prix_estime' => $nombre('prix_estime', 0, 999999, 2), 'estime_source' => $texte('prix_estime_source', 500),
    ];
    if ($v['couleur'] !== '' && !isset(MM_COULEURS_VIN[$v['couleur']])) {
        throw new RuntimeException('« couleur » doit être : ' . implode(', ', array_keys(MM_COULEURS_VIN)) . '.');
    }
    if ($v['boire_de'] && $v['boire_a'] && $v['boire_de'] > $v['boire_a']) {
        throw new RuntimeException('« boire_de » est après « boire_a ».');
    }
    if ($v['prix_estime'] !== null && (!preg_match('#^https?://#i', $v['estime_source']) || !filter_var($v['estime_source'], FILTER_VALIDATE_URL))) {
        throw new RuntimeException('« prix_estime » demande l\'adresse de la page web qui le donne, dans « prix_estime_source ». Sans page web, ne donne pas de prix estimé.');
    }
    $gout = is_array($x['gout'] ?? null) ? $x['gout'] : [];
    foreach (array_keys(MM_GOUTS) as $k) {
        $g = $gout[$k] ?? null;
        if ($g !== null && (!is_numeric($g) || $g < 0 || $g > 100)) {
            throw new RuntimeException("« gout.$k » doit aller de 0 à 100.");
        }
        $v[$k] = $g === null ? null : (int) round((float) $g);
    }
    $v['textes'] = ['appellation' => $texte('texte_appellation', 3000), 'region' => $texte('texte_region', 3000)];
    return $v;
}

function outil_ajouter_vins(array $a, array $moi): string
{
    cave_prete();
    $vins = $a['vins'] ?? null;
    if (!is_array($vins) || !array_is_list($vins) || !$vins || count($vins) > 60) {
        throw new RuntimeException('« vins » doit être une liste de 1 à 60 vins.');
    }
    $achat = ['vendeur' => is_string($a['vendeur'] ?? null) ? $a['vendeur'] : '', 'jour' => is_string($a['jour'] ?? null) ? $a['jour'] : ''];
    $foyer = foyer_de($moi['id']);
    return en_transaction(function () use ($vins, $achat, $foyer, $moi, $a): string {
        // Un seul ajout à la fois par foyer : une demande renvoyée en double attend la première, puis la reconnaît
        bdd()->prepare('SELECT id FROM ' . table('foyers') . ' WHERE id = ? FOR UPDATE')->execute([$foyer]);
        $avant = dernier_mouvement($foyer);
        $r = [];
        foreach ($vins as $k => $x) {
            try {
                $r[] = vin_ajouter_ia(is_array($x) ? $x : [], $achat, $foyer, $moi, empty($a['en_plus']) ? $avant : 0);
            } catch (RuntimeException $ex) {
                if ($ex instanceof PDOException) {
                    throw $ex;
                }
                $nom = is_array($x) && is_string($x['domaine'] ?? null) ? ' (' . mb_substr($x['domaine'], 0, 60) . ')' : '';
                throw new RuntimeException('Vin ' . ($k + 1) . "$nom : " . $ex->getMessage() . ' Aucun vin n\'a été enregistré.');
            }
        }
        return implode("\n\n", $r);
    });
}

/** Numéro de la dernière ligne d'historique du foyer. */
function dernier_mouvement(int $foyer): int
{
    $st = bdd()->prepare('SELECT COALESCE(MAX(m.id), 0) FROM ' . table('vins_mouvements') . ' m JOIN ' . table('vins') . ' v ON v.id = m.vin_id WHERE v.foyer_id = ?');
    $st->execute([$foyer]);
    return (int) $st->fetchColumn();
}

/** Vrai si le même mouvement a été noté il y a moins de 15 minutes, avec un numéro d'au plus $jusque : l'IA a sans doute réessayé. */
function mouvement_deja_note(int $vinId, int $moiId, string $sens, array $d, int $jusque): bool
{
    $st = bdd()->prepare('SELECT COUNT(*) FROM ' . table('vins_mouvements') . ' WHERE vin_id = ? AND auteur_id = ? AND sens = ? AND nombre = ? AND jour = ?
        AND prix <=> ? AND raison = ? AND cree_le > ? AND id <= ?');
    $st->execute([$vinId, $moiId, $sens, (int) $d['nombre'], jour_lire($d['jour'] ?? '') ?: null, isset($d['prix']) && $d['prix'] !== '' ? prix_lire($d['prix']) : null,
        $d['raison'] ?? '', maintenant(-900), $jusque]);
    return (int) $st->fetchColumn() > 0;
}

/** Ajoute un vin, ou complète sa fiche s'il est déjà là, puis ses bouteilles. Renvoie le compte rendu. */
function vin_ajouter_ia(array $x, array $achat, int $foyer, array $moi, int $avant): string
{
    $nombre = filter_var($x['nombre'] ?? null, FILTER_VALIDATE_INT);
    if ($nombre === false || $nombre < 0 || $nombre > 999) {
        throw new RuntimeException('« nombre » doit être un nombre de bouteilles, de 0 à 999.');
    }
    $prix = $x['prix'] ?? null;
    if ($prix !== null && (!is_numeric($prix) || $prix < 0 || $prix > 999999)) {
        throw new RuntimeException('« prix » doit être le prix d\'une bouteille, en euros.');
    }
    $v = vin_lire_ia($x);
    $cave = cave_vins($foyer, $moi['id']);
    $regions = regions_connues($cave);
    $v['appellation'] = nom_connu($v['appellation'], array_keys($regions));
    $v['region'] = nom_connu($v['region'], [...array_keys(MM_APPELLATIONS), ...array_column($cave, 'region')]);

    // Déjà dans la cave ? Par son numéro, sinon par son nom, sans tenir compte des accents ni des majuscules
    $deja = null;
    $proches = [];
    if (!empty($x['id'])) {
        $deja = array_values(array_filter($cave, fn($c) => $c['id'] === (int) $x['id']))[0] ?? null;
        if (!$deja) {
            throw new RuntimeException('Le vin n° ' . (int) $x['id'] . ' n\'est pas dans la cave. Utilise chercher_vins.');
        }
    } else {
        if ($v['couleur'] === '') {
            throw new RuntimeException('« couleur » est obligatoire pour un nouveau vin.');
        }
        if ($v['domaine'] === '' && $v['cuvee'] === '') {
            throw new RuntimeException('Il faut au moins le domaine ou la cuvée.');
        }
        foreach ($cave as $c) {
            if ($c['couleur'] !== $v['couleur'] || $c['millesime'] !== $v['millesime'] || nom_serre($c['domaine']) !== nom_serre($v['domaine'])) {
                continue;
            }
            if (nom_serre($c['cuvee']) === nom_serre($v['cuvee']) && nom_serre($c['appellation']) === nom_serre($v['appellation']) && $c['contenance'] == ($v['contenance'] ?? 75)) {
                $deja = $c;
                break;
            }
            $proches[] = "n° {$c['id']} (" . vin_nom_complet($c) . ')';
        }
    }

    // Ce qui est vide sur la fiche, et que l'IA sait remplir
    $base = $deja ?? ['couleur' => '', 'domaine' => '', 'cuvee' => '', 'appellation' => '', 'region' => '', 'pays' => '', 'millesime' => null, 'degre' => null,
        'cepages' => '', 'aromes' => '', 'plats' => '', 'boire_de' => null, 'boire_a' => null, 'prix_estime' => null, 'propose_ia' => ''] + array_fill_keys(array_keys(MM_GOUTS), null);
    if ($base['region'] === '' && $v['region'] === '') { // une appellation connue donne la région
        [$v['region'], $paysConnu] = $regions[$base['appellation'] ?: $v['appellation']] ?? ['', ''];
        $v['pays'] = $v['pays'] ?: $paysConnu;
    }
    $cols = [];
    $vide = fn($y) => $y === null || $y === '';
    // Sur une fiche existante, l'identité du vin (nom, millésime, contenance) ne change pas
    foreach ($deja ? ['appellation', 'region', 'pays', 'degre'] : ['couleur', 'domaine', 'cuvee', 'appellation', 'region', 'pays', 'millesime', 'degre'] as $k) {
        if ($vide($base[$k]) && !$vide($v[$k])) {
            $cols[$k] = $v[$k];
        }
    }
    $propose = $base['propose_ia'] === '' ? [] : explode(',', $base['propose_ia']);
    foreach (MM_CHAMPS_IA as $nom => $champs) {
        if (!array_filter($champs, fn($k) => !$vide($base[$k])) && $donnes = array_filter(array_intersect_key($v, array_flip($champs)), fn($y) => !$vide($y))) {
            $cols += $donnes;
            $propose[] = $nom;
        }
    }
    $rouge = ($deja['couleur'] ?? $v['couleur']) === 'rouge';
    $gout = array_filter(array_intersect_key($v, MM_GOUTS), fn($y, $k) => $y !== null && ($k !== 'tanins' || $rouge), ARRAY_FILTER_USE_BOTH);
    if ($gout && !array_filter(array_intersect_key($base, MM_GOUTS), fn($y) => $y !== null)) {
        $cols += $gout + ['gout_source' => 'Curseurs proposés par l\'IA.'];
    }
    if ($v['prix_estime'] !== null && $base['prix_estime'] === null) {
        $cols += ['prix_estime' => $v['prix_estime'], 'estime_source' => $v['estime_source'], 'estime_le' => date('Y-m-d')];
    }

    $tV = table('vins');
    if ($deja) {
        $id = $deja['id'];
        if ($cols) {
            $cols += ['propose_ia' => implode(',', array_unique($propose)), 'modifie_le' => maintenant()];
            bdd()->prepare("UPDATE $tV SET " . implode(', ', array_map(fn($c) => "$c = ?", array_keys($cols))) . ' WHERE id = ?')->execute([...array_values($cols), $id]);
        }
    } else {
        $cols += ['pays' => 'France', 'contenance' => $v['contenance'] ?? 75, 'propose_ia' => implode(',', $propose), 'foyer_id' => $foyer,
            'auteur_id' => $moi['id'], 'cree_le' => maintenant(), 'modifie_le' => maintenant()];
        bdd()->prepare("INSERT INTO $tV (" . implode(', ', array_keys($cols)) . ') VALUES (?' . str_repeat(', ?', count($cols) - 1) . ')')->execute(array_values($cols));
        $id = (int) bdd()->lastInsertId();
    }

    // Descriptifs : seulement là où il n'y a encore rien
    foreach ($v['textes'] as $genre => $t) {
        $nom = $cols[$genre] ?? $base[$genre];
        if ($t !== '' && $nom !== '' && cave_texte($foyer, $genre, $nom)['texte'] === '') {
            bdd()->prepare('REPLACE INTO ' . table('vins_textes') . ' (foyer_id, genre, nom, texte, source) VALUES (?, ?, ?, ?, ?)')->execute([$foyer, $genre, $nom, $t, MM_SOURCE_IA]);
        }
    }

    $entree = ['nombre' => $nombre, 'prix' => $prix === null ? '' : number_format((float) $prix, 2, '.', '')] + $achat;
    $double = $nombre > 0 && $deja && mouvement_deja_note($id, $moi['id'], 'entree', $entree, $avant);
    if ($nombre > 0 && !$double) {
        vin_bouger($id, $moi, 'entree', $entree);
    }
    $fiche = cave_vins($foyer, $moi['id'], $id)[0];
    $pl = fn(int $n) => "$n bouteille" . ($n > 1 ? 's' : '');
    return 'Vin n° ' . $id . ', ' . vin_nom_complet($fiche) . ' : '
        . ($double ? 'ces ' . $pl($nombre) . ' viennent déjà d\'être ajoutées il y a quelques minutes, rien n\'a été compté deux fois. Si la personne en a vraiment d\'autres, recommence avec « en_plus »'
            : ($deja ? 'déjà dans la cave, ' : 'fiche créée, ') . ($nombre ? $pl($nombre) . ' ajoutée' . ($nombre > 1 ? 's' : '') : 'aucune bouteille ajoutée'))
        . '. En stock : ' . $fiche['stock'] . '.'
        . "\nFiche : " . url_site() . "vin.php?id=$id"
        . ($fiche['photo'] ? '' : "\nAjouter la photo : " . url_site() . "photo-vin.php?id=$id")
        . ($proches && !$deja ? "\nAttention, vin proche déjà dans la cave : " . implode(', ', $proches) . '. Signale-le à la personne : c\'est peut-être le même.' : '');
}

function outil_sortir_bouteilles(array $a, array $moi): string
{
    cave_prete();
    $v = vin_charger((int) ($a['id'] ?? 0), $moi);
    if (!$v) {
        throw new RuntimeException('Ce vin n\'est pas dans la cave. Utilise chercher_vins pour trouver son numéro.');
    }
    $note = $a['note'] ?? null;
    if ($note !== null && filter_var($note, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]) === false) {
        throw new RuntimeException('« note » doit aller de 1 à 5.');
    }
    $d = ['nombre' => $a['nombre'] ?? 1, 'raison' => is_string($a['raison'] ?? null) ? $a['raison'] : 'bue', 'jour' => is_string($a['jour'] ?? null) ? $a['jour'] : ''];
    $double = en_transaction(function () use ($v, $moi, $d, $a, $note): bool {
        vin_stock_verrouille($v['id']); // une demande renvoyée en double attend la première
        if (empty($a['en_plus']) && mouvement_deja_note($v['id'], $moi['id'], 'sortie', $d, PHP_INT_MAX)) {
            return true;
        }
        vin_bouger($v['id'], $moi, 'sortie', $d);
        if ($note !== null) {
            vin_avis_enregistrer($v['id'], $moi['id'], ['note' => (int) $note]);
        }
        return false;
    });
    $reste = vin_charger($v['id'], $moi)['stock'];
    return ($double ? 'Cette sortie vient déjà d\'être notée il y a quelques minutes, rien n\'a été compté deux fois. Si c\'en est une autre, recommence avec « en_plus ».' : 'C\'est noté.')
        . ' ' . vin_nom_complet($v) . ' : ' . ($reste ? "il en reste $reste." : 'c\'était la dernière, la fiche est gardée.') . "\nFiche : " . url_site() . 'vin.php?id=' . $v['id'];
}
