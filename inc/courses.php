<?php
/*
 * Listes de courses et foyers.
 *
 * Un foyer regroupe les membres qui partagent les mêmes listes ; chacun n'a qu'un foyer.
 * Quelqu'un qui n'en a rejoint aucun a un foyer à lui seul : ses listes ne sont visibles que par lui.
 *
 * Le navigateur envoie des « changements » (ajouter, prendre, supprimer…) et reçoit l'état complet.
 * Chaque changement peut être rejoué sans dégât : sans réseau, le navigateur les garde et les
 * renvoie plus tard, parfois deux fois.
 */

declare(strict_types=1);

require_once __DIR__ . '/planning.php';
require_once __DIR__ . '/cave.php';
require_once __DIR__ . '/reserves.php';
require_once __DIR__ . '/garde-manger.php';

const MM_RAYONS = ['legumes', 'viande', 'poisson', 'cremerie', 'pain', 'conserve', 'sale', 'sucre', 'boisson', 'surgele', 'maison', 'autre'];
const MM_ICONES_LISTE = ['panier', 'tente', 'sapin', 'gateau'];
const MM_TOUJOURS_MAISON = ['Sel', 'Poivre', 'Huile'];
const MM_MAX_LISTES = 30;
const MM_MAX_LIGNES = 1000;
const MM_MAX_HABITUES = 400;   // produits déjà achetés affichés

/* ------------------------------------------------------------------ */
/* Foyers                                                              */
/* ------------------------------------------------------------------ */

function uid_nouveau(): string
{
    return bin2hex(random_bytes(10));
}

function uid_ok(mixed $u): bool
{
    return is_string($u) && preg_match('/^[a-z0-9]{20}$/', $u) === 1;
}

/** Exécute $f dans une transaction. */
function en_transaction(callable $f): mixed
{
    bdd()->beginTransaction();
    try {
        $r = $f();
        bdd()->commit();
        return $r;
    } catch (Throwable $ex) {
        bdd()->rollBack();
        throw $ex;
    }
}

/** Numéro du foyer d'un membre ; crée un foyer à lui seul, avec sa liste « Courses », s'il n'en a pas. */
function foyer_de(int $utilisateurId): int
{
    $lire = function () use ($utilisateurId): int {
        $st = bdd()->prepare('SELECT foyer_id FROM ' . table('foyers_membres') . ' WHERE utilisateur_id = ?');
        $st->execute([$utilisateurId]);
        return (int) $st->fetchColumn();
    };
    if ($id = $lire()) {
        return $id;
    }
    try {
        return en_transaction(function () use ($utilisateurId): int {
            bdd()->prepare('INSERT INTO ' . table('foyers') . ' (maison, ordre, cree_le) VALUES (?, ?, ?)')
                ->execute([json_encode(MM_TOUJOURS_MAISON, JSON_UNESCAPED_UNICODE), json_encode(MM_RAYONS), maintenant()]);
            $id = (int) bdd()->lastInsertId();
            bdd()->prepare('INSERT INTO ' . table('foyers_membres') . ' (utilisateur_id, foyer_id, depuis_le) VALUES (?, ?, ?)')
                ->execute([$utilisateurId, $id, maintenant()]);
            bdd()->prepare('INSERT INTO ' . table('courses_listes') . " (uid, foyer_id, nom, icone, principale, cree_le) VALUES (?, ?, 'Courses', 'panier', 1, ?)")
                ->execute([uid_nouveau(), $id, maintenant()]);
            return $id;
        });
    } catch (PDOException $ex) {
        // Deux pages ouvertes en même temps : l'autre vient de créer le foyer
        if ($id = $lire()) {
            return $id;
        }
        throw $ex;
    }
}

/** Membres actifs d'un foyer, dans l'ordre d'arrivée : [['id' =>, 'prenom' =>], …]. */
function foyer_membres(int $foyerId): array
{
    $st = bdd()->prepare('SELECT u.id, u.prenom FROM ' . table('foyers_membres') . ' m JOIN ' . table('utilisateurs') . ' u ON u.id = m.utilisateur_id
        WHERE m.foyer_id = ? AND u.actif = 1 ORDER BY m.depuis_le, u.id');
    $st->execute([$foyerId]);
    return array_map(fn($x) => ['id' => (int) $x['id'], 'prenom' => $x['prenom']], $st->fetchAll());
}

/** Les membres actifs hors de ce foyer : ['id', 'prenom', 'pris' => a déjà un foyer à plusieurs]. */
function foyer_autres(int $foyerId): array
{
    $tM = table('foyers_membres');
    $tU = table('utilisateurs');
    $st = bdd()->prepare("SELECT u.id, u.prenom,
            (SELECT COUNT(*) FROM $tM x JOIN $tU v ON v.id = x.utilisateur_id AND v.actif = 1 WHERE x.foyer_id = m.foyer_id) AS nb
        FROM $tU u LEFT JOIN $tM m ON m.utilisateur_id = u.id
        WHERE u.actif = 1 AND (m.foyer_id IS NULL OR m.foyer_id <> ?) ORDER BY u.prenom");
    $st->execute([$foyerId]);
    return array_map(fn($x) => ['id' => (int) $x['id'], 'prenom' => $x['prenom'], 'pris' => (int) $x['nb'] > 1], $st->fetchAll());
}

/**
 * Fait entrer quelqu'un dans mon foyer. Refusé s'il en partage déjà un autre.
 * Ses listes personnelles le suivent : sa liste « Courses » se fond dans celle du foyer.
 * Ses repas prévus, ses vins, ses congélateurs et son garde-manger aussi (voir planning_demenager, cave_demenager, reserves_demenager et garde_demenager).
 */
function foyer_ajouter(array $moi, int $autreId): bool
{
    $st = bdd()->prepare('SELECT COUNT(*) FROM ' . table('utilisateurs') . ' WHERE id = ? AND actif = 1');
    $st->execute([$autreId]);
    if (!(int) $st->fetchColumn()) {
        return false;
    }
    $monFoyer = foyer_de($moi['id']);
    $sien = foyer_de($autreId);
    if ($monFoyer === $sien) {
        return true;
    }
    return en_transaction(function () use ($monFoyer, $sien, $autreId): bool {
        // Verrou des deux foyers, toujours dans le même ordre, le temps du déménagement
        $verrou = bdd()->prepare('SELECT id FROM ' . table('foyers') . ' WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
        $verrou->execute([$monFoyer, $sien]);
        if (count($verrou->fetchAll()) < 2 || count(foyer_membres($sien)) !== 1) {
            return false;
        }
        $tL = table('courses_listes');
        $principale = bdd()->prepare("SELECT uid FROM $tL WHERE foyer_id = ? AND principale = 1");
        $principale->execute([$monFoyer]);
        $arrivee = $principale->fetchColumn();
        $principale->execute([$sien]);
        $depart = $principale->fetchColumn();
        bdd()->prepare('UPDATE ' . table('courses_lignes') . ' SET liste_uid = ? WHERE liste_uid = ?')->execute([$arrivee, $depart]);
        bdd()->prepare("UPDATE $tL SET foyer_id = ? WHERE foyer_id = ? AND principale = 0")->execute([$monFoyer, $sien]);
        // Ses produits déjà achetés s'ajoutent aux nôtres
        $tH = table('courses_habitues');
        bdd()->prepare("INSERT INTO $tH (foyer_id, nom, quantite, unite, fois, vu_le) SELECT ?, s.nom, s.quantite, s.unite, s.fois, s.vu_le FROM $tH s WHERE s.foyer_id = ?
            ON DUPLICATE KEY UPDATE fois = $tH.fois + VALUES(fois)")->execute([$monFoyer, $sien]);
        planning_demenager($sien, $monFoyer);
        cave_demenager($sien, $monFoyer);
        reserves_demenager($sien, $monFoyer);
        garde_demenager($sien, $monFoyer);
        bdd()->prepare('UPDATE ' . table('foyers_membres') . ' SET foyer_id = ?, depuis_le = ? WHERE utilisateur_id = ?')
            ->execute([$monFoyer, maintenant(), $autreId]);
        // Un membre désactivé peut encore y être rattaché : dans ce cas, on garde l'ancien foyer pour lui
        $reste = bdd()->prepare('SELECT COUNT(*) FROM ' . table('foyers_membres') . ' WHERE foyer_id = ?');
        $reste->execute([$sien]);
        if (!(int) $reste->fetchColumn()) {
            bdd()->prepare('DELETE FROM ' . table('foyers') . ' WHERE id = ?')->execute([$sien]);
        }
        return true;
    });
}

/** Quitte un foyer partagé : les listes, le planning, la cave, le congélateur et le garde-manger y restent, on repart avec les siens, vides. */
function foyer_quitter(array $moi): bool
{
    if (count(foyer_membres(foyer_de($moi['id']))) < 2) {
        return false;
    }
    bdd()->prepare('DELETE FROM ' . table('foyers_membres') . ' WHERE utilisateur_id = ?')->execute([$moi['id']]);
    foyer_de($moi['id']);
    return true;
}

/* ------------------------------------------------------------------ */
/* État des listes                                                     */
/* ------------------------------------------------------------------ */

/** Tout ce qu'il faut pour afficher les listes du foyer. « version » change dès que quelque chose change. */
function courses_etat(array $moi): array
{
    $f = foyer_de($moi['id']);
    $st = bdd()->prepare('SELECT maison, ordre FROM ' . table('foyers') . ' WHERE id = ?');
    $st->execute([$f]);
    $foyer = $st->fetch();

    $st = bdd()->prepare('SELECT uid, nom, icone, principale FROM ' . table('courses_listes') . ' WHERE foyer_id = ? ORDER BY principale DESC, cree_le, uid');
    $st->execute([$f]);
    $listes = array_map(fn($l) => ['id' => $l['uid'], 'nom' => $l['nom'], 'icone' => $l['icone'], 'principale' => (bool) $l['principale']], $st->fetchAll());

    $st = bdd()->prepare('SELECT g.uid, g.liste_uid, g.nom, g.quantite, g.unite, g.recette, g.pris, u.prenom
        FROM ' . table('courses_lignes') . ' g JOIN ' . table('courses_listes') . ' l ON l.uid = g.liste_uid
        LEFT JOIN ' . table('utilisateurs') . ' u ON u.id = g.auteur_id
        WHERE l.foyer_id = ? ORDER BY g.cree_le, g.uid');
    $st->execute([$f]);
    $lignes = array_map(fn($g) => [
        'id' => $g['uid'], 'l' => $g['liste_uid'], 'n' => $g['nom'], 'q' => $g['quantite'] === null ? null : (float) $g['quantite'],
        'u' => (string) $g['unite'], 'r' => $g['recette'], 'a' => (string) $g['prenom'], 'p' => (bool) $g['pris'],
    ], $st->fetchAll());

    $st = bdd()->prepare('SELECT article, rayon FROM ' . table('courses_rayons') . ' WHERE foyer_id = ? ORDER BY article');
    $st->execute([$f]);
    $memoire = $st->fetchAll(PDO::FETCH_KEY_PAIR);

    // Produits déjà achetés, les plus fréquents d'abord
    $st = bdd()->prepare('SELECT nom, quantite, unite, fois FROM ' . table('courses_habitues') . ' WHERE foyer_id = ? ORDER BY fois DESC, vu_le DESC, nom LIMIT ' . MM_MAX_HABITUES);
    $st->execute([$f]);
    $habitues = array_map(fn($h) => ['n' => $h['nom'], 'q' => $h['quantite'] === null ? null : (float) $h['quantite'], 'u' => (string) $h['unite'], 'f' => (int) $h['fois']], $st->fetchAll());

    $etat = [
        'foyer'   => array_map(fn($m) => ['prenom' => $m['prenom'], 'moi' => $m['id'] === $moi['id']], foyer_membres($f)),
        'listes'  => $listes,
        'lignes'  => $lignes,
        'maison'  => json_decode($foyer['maison'], true) ?: [],
        'ordre'   => rayons_ordonner(json_decode($foyer['ordre'], true)),
        'memoire' => (object) $memoire,
        'habitues' => $habitues,
        // Produits suivis dans le garde-manger : nom simplifié => état
        'garde'   => (object) garde_etats($f),
    ];
    return $etat + ['version' => md5(json_encode($etat)), 'quand' => (int) (microtime(true) * 1000)];
}

/** Un ordre de rayons complet et sans intrus, même si la liste des rayons change un jour. */
function rayons_ordonner(mixed $ordre): array
{
    $ordre = array_values(array_unique(array_filter(is_array($ordre) ? $ordre : [], fn($r) => in_array($r, MM_RAYONS, true))));
    // Un rayon qui manque (ajouté au site après coup) se place juste après son voisin habituel
    foreach (MM_RAYONS as $i => $r) {
        if (!in_array($r, $ordre, true)) {
            $avant = $i ? array_search(MM_RAYONS[$i - 1], $ordre, true) + 1 : 0;
            array_splice($ordre, $avant, 0, [$r]);
        }
    }
    return $ordre;
}

/* ------------------------------------------------------------------ */
/* Changements                                                         */
/* ------------------------------------------------------------------ */

/**
 * Applique des changements venus du navigateur, dans l'ordre. Un changement non valable ou qui vise
 * une liste d'un autre foyer est ignoré, pour ne pas bloquer ceux qui le suivent.
 */
function courses_appliquer(array $changements, array $moi): void
{
    $f = foyer_de($moi['id']);
    en_transaction(function () use ($changements, $moi, $f): void {
        bdd()->prepare('SELECT id FROM ' . table('foyers') . ' WHERE id = ? FOR UPDATE')->execute([$f]);
        foreach ($changements as $c) {
            if (is_array($c)) {
                courses_changement($c, $moi, $f);
            }
        }
    });
}

function courses_changement(array $c, array $moi, int $f): void
{
    $tL = table('courses_listes');
    $tG = table('courses_lignes');
    $texte = fn(string $k, int $max): string => is_scalar($c[$k] ?? null) ? mb_substr(trim((string) $c[$k]), 0, $max) : '';
    $quantite = fn(mixed $q): ?float => is_numeric($q) && $q > 0 ? min((float) $q, 999999) : null;
    // Les lignes visées, limitées au foyer
    $ids = array_values(array_filter(is_array($c['ids'] ?? null) ? $c['ids'] : [], 'uid_ok'));
    $ici = "liste_uid IN (SELECT uid FROM $tL WHERE foyer_id = ?)";
    $marques = implode(',', array_fill(0, count($ids), '?'));

    switch ($c['quoi'] ?? '') {
        case 'ajouter': // une ligne : id, l (liste), n (nom), q, u, r (recette), p (déjà pris)
            $nom = $texte('n', 250);
            if (!uid_ok($c['id'] ?? null) || $nom === '') {
                return;
            }
            // Liste disparue entre-temps (supprimée, ou foyer changé) : l'article va dans « Courses »
            $st = bdd()->prepare("SELECT uid FROM $tL WHERE foyer_id = ? AND (uid = ? OR principale = 1) ORDER BY uid = ? DESC LIMIT 1");
            $liste = uid_ok($c['l'] ?? null) ? $c['l'] : '';
            $st->execute([$f, $liste, $liste]);
            $liste = $st->fetchColumn();
            $nb = bdd()->prepare("SELECT COUNT(*) FROM $tG WHERE liste_uid = ?");
            $nb->execute([$liste]);
            if ((int) $nb->fetchColumn() >= MM_MAX_LIGNES) {
                return;
            }
            // « Annuler » remet des lignes ajoutées par d'autres : on garde le prénom d'origine s'il est du foyer
            $auteur = $moi['id'];
            foreach (foyer_membres($f) as $m) {
                if ($m['prenom'] === ($c['a'] ?? null) && $moi['prenom'] !== $m['prenom']) {
                    $auteur = $m['id'];
                }
            }
            bdd()->prepare("INSERT IGNORE INTO $tG (uid, liste_uid, nom, quantite, unite, recette, auteur_id, pris, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$c['id'], $liste, $nom, $quantite($c['q'] ?? null), $texte('u', 40) ?: null, $texte('r', 190) ?: null, $auteur, empty($c['p']) ? 0 : 1, maintenant()]);
            return;

        case 'prendre': // ids, p : mettre dans le caddie ou remettre dans la liste
            if ($ids) {
                // À faire avant de cocher : seules les lignes qui changent vraiment comptent
                courses_retenir($ids, !empty($c['p']), $f);
                $st = bdd()->prepare("SELECT nom FROM $tG WHERE uid IN ($marques) AND $ici AND pris <> ?");
                $st->execute([...$ids, $f, empty($c['p']) ? 0 : 1]);
                garde_achat($st->fetchAll(PDO::FETCH_COLUMN), !empty($c['p']), $f);
                bdd()->prepare("UPDATE $tG SET pris = ? WHERE uid IN ($marques) AND $ici")->execute([empty($c['p']) ? 0 : 1, ...$ids, $f]);
            }
            return;

        case 'renommer': // ids, n (nouveau nom), h : le produit habituel change de nom aussi
            $nom = $texte('n', 250);
            if ($ids && $nom !== '') {
                if (!empty($c['h'])) {
                    $st = bdd()->prepare("SELECT DISTINCT nom FROM $tG WHERE uid IN ($marques) AND $ici AND recette IS NULL");
                    $st->execute([...$ids, $f]);
                    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $ancien) {
                        habitue_renommer($ancien, $nom, $f);
                    }
                }
                bdd()->prepare("UPDATE $tG SET nom = ? WHERE uid IN ($marques) AND $ici")->execute([$nom, ...$ids, $f]);
            }
            return;

        case 'oublier': // noms : retirer des produits déjà achetés
            $noms = array_slice(array_values(array_filter(is_array($c['noms'] ?? null) ? $c['noms'] : [], 'is_string')), 0, 50);
            foreach ($noms as $nom) {
                bdd()->prepare('DELETE FROM ' . table('courses_habitues') . ' WHERE foyer_id = ? AND nom = ?')->execute([$f, $nom]);
            }
            return;

        case 'quantite': // ids (une ligne), q
            if ($ids && $quantite($c['q'] ?? null) !== null) {
                bdd()->prepare("UPDATE $tG SET quantite = ? WHERE uid IN ($marques) AND $ici")->execute([$quantite($c['q']), ...$ids, $f]);
            }
            return;

        case 'supprimer': // ids
            if ($ids) {
                bdd()->prepare("DELETE FROM $tG WHERE uid IN ($marques) AND $ici")->execute([...$ids, $f]);
            }
            return;

        case 'liste-creer': // id, nom, icone
            $nb = bdd()->prepare("SELECT COUNT(*) FROM $tL WHERE foyer_id = ?");
            $nb->execute([$f]);
            if (!uid_ok($c['id'] ?? null) || $texte('nom', 60) === '' || (int) $nb->fetchColumn() >= MM_MAX_LISTES) {
                return;
            }
            bdd()->prepare("INSERT IGNORE INTO $tL (uid, foyer_id, nom, icone, principale, cree_le) VALUES (?, ?, ?, ?, 0, ?)")
                ->execute([$c['id'], $f, $texte('nom', 60), in_array($c['icone'] ?? '', MM_ICONES_LISTE, true) ? $c['icone'] : 'panier', maintenant()]);
            return;

        case 'liste-supprimer': // id ; la liste « Courses » reste toujours
            bdd()->prepare("DELETE FROM $tL WHERE uid = ? AND foyer_id = ? AND principale = 0")->execute([$texte('id', 20), $f]);
            return;

        case 'rayon': // article (nom simplifié), rayon
            if ($texte('article', 150) !== '' && in_array($c['rayon'] ?? '', MM_RAYONS, true)) {
                bdd()->prepare('REPLACE INTO ' . table('courses_rayons') . ' (foyer_id, article, rayon) VALUES (?, ?, ?)')
                    ->execute([$f, $texte('article', 150), $c['rayon']]);
            }
            return;

        case 'ordre': // ordre : tous les rayons
            bdd()->prepare('UPDATE ' . table('foyers') . ' SET ordre = ? WHERE id = ?')->execute([json_encode(rayons_ordonner($c['ordre'] ?? null)), $f]);
            return;

        case 'maison': // nom, oui : ajouter ou retirer un produit toujours à la maison
            $nom = $texte('nom', 60);
            $st = bdd()->prepare('SELECT maison FROM ' . table('foyers') . ' WHERE id = ?');
            $st->execute([$f]);
            $maison = json_decode((string) $st->fetchColumn(), true) ?: [];
            $maison = array_values(array_filter($maison, fn($m) => mb_strtolower($m) !== mb_strtolower($nom)));
            if (!empty($c['oui']) && $nom !== '' && count($maison) < 200) {
                $maison[] = $nom;
            }
            bdd()->prepare('UPDATE ' . table('foyers') . ' SET maison = ? WHERE id = ?')->execute([json_encode($maison, JSON_UNESCAPED_UNICODE), $f]);
            return;
    }
}

/**
 * Retient les produits ajoutés à la main au moment où on les met dans le caddie, avec leur quantité.
 * Si on les remet dans la liste, l'achat n'est plus compté.
 */
function courses_retenir(array $ids, bool $pris, int $f): void
{
    $tH = table('courses_habitues');
    $lignes = 'FROM ' . table('courses_lignes') . ' g JOIN ' . table('courses_listes') . ' l ON l.uid = g.liste_uid
        WHERE g.uid IN (' . implode(',', array_fill(0, count($ids), '?')) . ') AND l.foyer_id = ? AND g.recette IS NULL AND g.pris = ?';
    if ($pris) {
        bdd()->prepare("INSERT INTO $tH (foyer_id, nom, quantite, unite, fois, vu_le) SELECT l.foyer_id, g.nom, g.quantite, g.unite, 1, ? $lignes
            ON DUPLICATE KEY UPDATE fois = $tH.fois + 1, quantite = VALUES(quantite), unite = VALUES(unite), vu_le = VALUES(vu_le)")
            ->execute([maintenant(), ...$ids, $f, 0]);
        return;
    }
    $st = bdd()->prepare("SELECT g.nom $lignes");
    $st->execute([...$ids, $f, 1]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $nom) {
        bdd()->prepare("UPDATE $tH SET fois = fois - 1 WHERE foyer_id = ? AND nom = ? AND fois > 0")->execute([$f, $nom]);
        bdd()->prepare("DELETE FROM $tH WHERE foyer_id = ? AND nom = ? AND fois = 0")->execute([$f, $nom]);
    }
}

/** Change le nom d'un produit habituel. Si le nouveau nom y est déjà, les deux n'en font plus qu'un. */
function habitue_renommer(string $ancien, string $nouveau, int $f): void
{
    $tH = table('courses_habitues');
    $st = bdd()->prepare("SELECT nom, fois FROM $tH WHERE foyer_id = ? AND nom = ?");
    $st->execute([$f, $ancien]);
    $de = $st->fetch();
    $st->execute([$f, $nouveau]);
    $vers = $st->fetch();
    if (!$de) {
        return;
    }
    if ($vers && $vers['nom'] !== $de['nom']) {
        bdd()->prepare("DELETE FROM $tH WHERE foyer_id = ? AND nom = ?")->execute([$f, $ancien]);
        bdd()->prepare("UPDATE $tH SET fois = fois + ? WHERE foyer_id = ? AND nom = ?")->execute([$de['fois'], $f, $nouveau]);
    } else {
        bdd()->prepare("UPDATE $tH SET nom = ? WHERE foyer_id = ? AND nom = ?")->execute([$nouveau, $f, $ancien]);
    }
}

/* ------------------------------------------------------------------ */
/* Recettes à ajouter aux courses                                      */
/* ------------------------------------------------------------------ */

/** Les recettes visibles qui ont des ingrédients, en version « tuile ». */
function courses_recettes(array $moi): array
{
    $types = [];
    foreach (groupes_libelles() as $g) {
        if ($g['code'] === 'type') {
            $types = array_column($g['libelles'], null, 'id');
        }
    }
    $res = [];
    foreach (recettes_liste($moi) as $r) {
        if (!$r['ingr']) {
            continue;
        }
        $type = null;
        foreach ($r['libelles'] as $l) {
            $type = $types[$l] ?? $type;
        }
        $res[] = ['id' => $r['id'], 'titre' => $r['titre'], 'photo' => (bool) $r['photo'],
            'img' => $r['photo'] ? photo_url($r['photo'], true) : icone_plat($type), 'fond' => fond_plat($type)];
    }
    return $res;
}

/** Les ingrédients d'une recette, lus et séparés en quantité, unité et nom. */
function courses_recette(array $r): array
{
    return [
        'id' => (int) $r['id'], 'titre' => $r['titre'],
        'portions' => $r['portions'] ? (float) $r['portions'] : null, 'unite' => (string) $r['portions_unite'],
        'ingredients' => array_map(fn($i) => ['n' => $i['nom'], 'q' => $i['quantite2'] ?? $i['quantite'], 'u' => (string) $i['unite']],
            ingredients_analyser($r['ingredients'])),
    ];
}
