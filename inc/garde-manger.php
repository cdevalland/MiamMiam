<?php
/*
 * Garde-manger du foyer : ce qu'il y a à la maison, sans quantités ni emplacements.
 *
 * Un produit a trois états : « plein » (il y en a), « bas » (bientôt fini) et « vide » (fini).
 * La date « à manger avant » est facultative ; elle disparaît quand le produit est fini.
 * Les produits se reconnaissent par leur nom simplifié (article_cle) : c'est ce qui les relie aux courses et aux recettes.
 */

declare(strict_types=1);

const MM_ETATS_GARDE = ['plein', 'bas', 'vide'];
const MM_MAX_GARDE = 500;   // produits suivis par foyer

/** Nom simplifié d'un article : « Pommes » et « pomme » sont le même. Mêmes règles que cle() dans assets/js/courses-commun.js. */
function article_cle(string $s): string
{
    $s = strtr(mb_strtolower($s), [
        'œ' => 'oe', 'æ' => 'ae', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i', 'ñ' => 'n', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y',
    ]);
    $s = (string) preg_replace('/\p{Mn}+/u', '', $s); // accents écrits à part (collés depuis un Mac)
    $s = (string) preg_replace(['/demi[ -]sel/', '/[’\']/u', '/\s+/u'], ['demisel', ' ', ' '], $s);
    $mots = array_map(fn($m) => mb_strlen($m) > 3 ? (string) preg_replace('/[sx]$/', '', $m) : $m, explode(' ', trim($s)));
    return mb_substr(implode(' ', $mots), 0, 150);
}

/** État de chaque produit suivi : ['farine' => 'plein', …]. */
function garde_etats(int $foyerId): array
{
    $st = bdd()->prepare('SELECT article, etat FROM ' . table('garde_manger') . ' WHERE foyer_id = ? ORDER BY article');
    $st->execute([$foyerId]);
    return $st->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Tout ce que la page affiche. */
function garde_etat(array $moi): array
{
    $f = foyer_de($moi['id']);
    $st = bdd()->prepare('SELECT id, nom, etat, avant_le FROM ' . table('garde_manger') . ' WHERE foyer_id = ? ORDER BY id');
    $st->execute([$f]);
    $produits = array_map(fn($p) => ['id' => (int) $p['id'], 'n' => $p['nom'], 'e' => $p['etat'], 'av' => (string) $p['avant_le']], $st->fetchAll());
    $c = courses_etat($moi);
    return [
        'produits' => $produits,
        // Ce qui reste à prendre dans la liste « Courses » ; r : ajouté par une recette
        'courses'  => array_map(fn($l) => ['n' => $l['n'], 'r' => $l['r'] !== null], garde_courses($c)),
        'memoire'  => $c['memoire'],
        'habitues' => array_column($c['habitues'], 'n'),
    ];
}

/** Les lignes à prendre de la liste « Courses » (la première). */
function garde_courses(array $etatCourses): array
{
    $liste = $etatCourses['listes'][0]['id'];
    return array_values(array_filter($etatCourses['lignes'], fn($l) => $l['l'] === $liste && !$l['p']));
}

/* ------------------------------------------------------------------ */
/* Changer (à appeler dans une transaction)                            */
/* ------------------------------------------------------------------ */

function garde_produit(int $foyerId, int $id): array
{
    $st = bdd()->prepare('SELECT * FROM ' . table('garde_manger') . ' WHERE id = ? AND foyer_id = ?');
    $st->execute([$id, $foyerId]);
    return $st->fetch() ?: throw new RuntimeException('Ce produit n\'est plus dans le garde-manger.');
}

/** Une date facultative : null si elle est vide. */
function garde_date(mixed $j): ?string
{
    if ($j === null || $j === '') {
        return null;
    }
    return reserves_jour_ok($j) ? $j : throw new RuntimeException('Vérifie la date.');
}

/** Un nom de produit propre. */
function garde_nom(mixed $n): string
{
    $n = is_string($n) ? trim((string) preg_replace('/\s+/u', ' ', $n)) : '';
    if ($n === '' || mb_strlen($n) > 120 || article_cle($n) === '') {
        throw new RuntimeException($n === '' ? 'Écris le nom du produit.' : 'Ce nom ne convient pas (120 caractères au plus).');
    }
    return mb_strtoupper(mb_substr($n, 0, 1)) . mb_substr($n, 1);
}

function garde_changement(array $c, array $moi, int $f): void
{
    $t = table('garde_manger');
    bdd()->prepare('SELECT id FROM ' . table('foyers') . ' WHERE id = ? FOR UPDATE')->execute([$f]);
    $etat = in_array($c['etat'] ?? null, MM_ETATS_GARDE, true) ? $c['etat'] : null;

    switch ((string) ($c['quoi'] ?? '')) {
        case '': // seulement relire
            return;

        case 'ajouter': // noms ; etat et av : pour remettre un produit retiré. Un produit déjà suivi ne change pas.
            $noms = array_map('garde_nom', array_slice(is_array($c['noms'] ?? null) ? $c['noms'] : [], 0, MM_MAX_GARDE));
            $av = garde_date($c['av'] ?? null);
            foreach ($noms as $nom) {
                bdd()->prepare("INSERT IGNORE INTO $t (foyer_id, article, nom, etat, avant_le, auteur_id, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$f, article_cle($nom), $nom, $etat ?? 'plein', $etat === 'vide' ? null : $av, $moi['id'], maintenant()]);
            }
            $st = bdd()->prepare("SELECT COUNT(*) FROM $t WHERE foyer_id = ?");
            $st->execute([$f]);
            if ((int) $st->fetchColumn() > MM_MAX_GARDE) {
                throw new RuntimeException('Le garde-manger est plein : ' . MM_MAX_GARDE . ' produits au plus.');
            }
            return;

        case 'etat': // id, etat ; av : seulement pour annuler
            $p = garde_produit($f, (int) ($c['id'] ?? 0));
            if (!$etat) {
                throw new RuntimeException('État non valable.');
            }
            $av = array_key_exists('av', $c) ? garde_date($c['av']) : $p['avant_le'];
            bdd()->prepare("UPDATE $t SET etat = ?, avant_le = ?, achat_etat = NULL, achat_avant_le = NULL WHERE id = ?")->execute([$etat, $etat === 'vide' ? null : $av, $p['id']]);
            return;

        case 'date': // id, av
            $p = garde_produit($f, (int) ($c['id'] ?? 0));
            if ($p['etat'] === 'vide') {
                throw new RuntimeException('Ce produit est fini : il n\'a plus de date.');
            }
            bdd()->prepare("UPDATE $t SET avant_le = ? WHERE id = ?")->execute([garde_date($c['av'] ?? null), $p['id']]);
            return;

        case 'renommer': // id, nom ; rayon : celui à garder, si le nouveau nom en ferait changer
            $p = garde_produit($f, (int) ($c['id'] ?? 0));
            $nom = garde_nom($c['nom'] ?? null);
            $cle = article_cle($nom);
            $st = bdd()->prepare("SELECT COUNT(*) FROM $t WHERE foyer_id = ? AND article = ? AND id <> ?");
            $st->execute([$f, $cle, $p['id']]);
            if ((int) $st->fetchColumn()) {
                throw new RuntimeException('« ' . $nom . ' » est déjà dans le garde-manger.');
            }
            bdd()->prepare("UPDATE $t SET nom = ?, article = ? WHERE id = ?")->execute([$nom, $cle, $p['id']]);
            // Dans les courses aussi, sinon le produit acheté ne serait plus reconnu
            $ids = array_column(array_filter(garde_courses(courses_etat($moi)), fn($l) => $l['r'] === null && article_cle($l['n']) === $p['article']), 'id');
            courses_changement(['quoi' => 'renommer', 'ids' => $ids, 'n' => $nom, 'h' => true], $moi, $f);
            courses_changement(['quoi' => 'rayon', 'article' => $cle, 'rayon' => $c['rayon'] ?? ''], $moi, $f);
            return;

        case 'rayon': // id, rayon : retenu pour tout le foyer, comme dans les courses
            courses_changement(['quoi' => 'rayon', 'article' => garde_produit($f, (int) ($c['id'] ?? 0))['article'], 'rayon' => $c['rayon'] ?? ''], $moi, $f);
            return;

        case 'retirer': // id
            bdd()->prepare("DELETE FROM $t WHERE id = ? AND foyer_id = ?")->execute([(int) ($c['id'] ?? 0), $f]);
            return;

        case 'acheter': // ids : les mettre dans la liste « Courses », s'ils n'y sont pas déjà
            $la = array_flip(array_map(fn($l) => article_cle($l['n']), garde_courses(courses_etat($moi))));
            foreach (array_slice(is_array($c['ids'] ?? null) ? $c['ids'] : [], 0, MM_MAX_GARDE) as $id) {
                $p = garde_produit($f, (int) $id);
                if (!isset($la[$p['article']])) {
                    courses_changement(['quoi' => 'ajouter', 'id' => uid_nouveau(), 'n' => $p['nom']], $moi, $f);
                }
            }
            return;

        case 'ne-pas-acheter': // id : l'enlever des courses, sauf si une recette en a besoin
            $p = garde_produit($f, (int) ($c['id'] ?? 0));
            $lignes = array_filter(garde_courses(courses_etat($moi)), fn($l) => article_cle($l['n']) === $p['article']);
            if (array_filter($lignes, fn($l) => $l['r'] !== null)) {
                throw new RuntimeException($p['nom'] . ' est dans les courses pour une recette. Retire-le depuis la page Courses.');
            }
            courses_changement(['quoi' => 'supprimer', 'ids' => array_column($lignes, 'id')], $moi, $f);
            return;
    }
    throw new RuntimeException('Action inconnue.');
}

/**
 * Des articles viennent d'être mis dans le caddie ($pris), ou remis dans la liste (erreur) :
 * les produits suivis repassent à « il y en a », ou reprennent leur état d'avant.
 */
function garde_achat(array $noms, bool $pris, int $foyerId): void
{
    $t = table('garde_manger');
    // MySQL calcule de gauche à droite : l'état d'avant est noté avant d'être changé
    $st = bdd()->prepare($pris
        ? "UPDATE $t SET achat_etat = etat, achat_avant_le = avant_le, etat = 'plein' WHERE foyer_id = ? AND article = ?"
        : "UPDATE $t SET etat = achat_etat, avant_le = achat_avant_le, achat_etat = NULL, achat_avant_le = NULL WHERE foyer_id = ? AND article = ? AND achat_etat IS NOT NULL");
    foreach (array_unique(array_map('article_cle', $noms)) as $article) {
        $st->execute([$foyerId, $article]);
    }
}

/** Quelqu'un rejoint un foyer : ses produits le suivent, sauf ceux que le foyer suit déjà. */
function garde_demenager(int $de, int $vers): void
{
    bdd()->prepare('UPDATE IGNORE ' . table('garde_manger') . ' SET foyer_id = ? WHERE foyer_id = ?')->execute([$vers, $de]);
}
