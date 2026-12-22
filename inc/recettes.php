<?php
/*
 * Tout ce qui concerne les recettes : droits, lecture, enregistrement,
 * analyse des ingrédients et des étapes, photos.
 */

declare(strict_types=1);

const MM_MAX_PHOTOS = 10;

/**
 * Photo de la page (livre, feuille manuscrite) d'où vient la recette : rangée après les photos
 * du plat, à partir de ce numéro d'ordre. Elle n'est principale que s'il n'y a pas de photo du plat.
 */
const MM_ORDRE_PAGE = 900;

/* ------------------------------------------------------------------ */
/* Droits                                                              */
/* ------------------------------------------------------------------ */

/**
 * Condition SQL « recette visible par ce membre » (alias r pour la recette, a pour l'auteur) :
 * ses propres recettes, et celles des membres qui partagent, sauf les recettes privées.
 */
function sql_visible(array $moi): string
{
    return '(r.utilisateur_id = ' . (int) $moi['id'] . ' OR (a.partage = 1 AND r.privee = 0))';
}

/**
 * Condition SQL « recette au planning de mon foyer » (alias r) : une recette privée ou non partagée d'un membre
 * de mon foyer se lit tant qu'elle est au planning. Elle n'apparaît pas pour autant dans la liste des recettes.
 */
function sql_au_planning(array $moi): string
{
    static $pret = null;
    if (!($pret ??= version_schema_base() >= 8)) {
        return '(1 = 0)'; // tables pas encore créées (page Installation)
    }
    $m = table('foyers_membres');
    return '(EXISTS (SELECT 1 FROM ' . table('planning_plats') . ' pp JOIN ' . table('planning_repas') . " pr ON pr.uid = pp.repas_uid
        JOIN $m fm ON fm.foyer_id = pr.foyer_id AND fm.utilisateur_id = " . (int) $moi['id'] . "
        JOIN $m fa ON fa.foyer_id = pr.foyer_id AND fa.utilisateur_id = r.utilisateur_id
        WHERE pp.recette_id = r.id))";
}

function peut_modifier(array $recette, array $moi): bool
{
    if (!empty($recette['par_planning'])) {
        return false; // lisible seulement grâce au planning du foyer : lecture seule
    }
    return (int) $recette['utilisateur_id'] === $moi['id'] || $moi['role'] === 'admin';
}

/* ------------------------------------------------------------------ */
/* Libellés                                                            */
/* ------------------------------------------------------------------ */

/** Groupes de libellés (sans « Auteur »), chacun avec ses libellés. */
function groupes_libelles(): array
{
    $groupes = bdd()->query('SELECT * FROM ' . table('groupes') . ' ORDER BY ordre, nom')->fetchAll();
    $libelles = bdd()->query('SELECT id, groupe_id, nom, icone FROM ' . table('libelles') . ' ORDER BY ordre, nom')->fetchAll();
    $parId = [];
    foreach ($groupes as &$g) {
        $g['id'] = (int) $g['id'];
        $g['libelles'] = [];
        $parId[$g['id']] = &$g;
    }
    unset($g);
    foreach ($libelles as $l) {
        $l['id'] = (int) $l['id'];
        if (isset($parId[(int) $l['groupe_id']])) {
            $parId[(int) $l['groupe_id']]['libelles'][] = $l;
        }
    }
    // Tri alphabétique à la française dans les groupes sans icônes (Source, Occasion…)
    foreach ($groupes as &$g) {
        if ($g['code'] !== 'type' && $g['code'] !== 'saison') {
            usort($g['libelles'], fn($x, $y) => strcoll(sans_accents($x['nom']), sans_accents($y['nom'])));
        }
    }
    unset($g);
    return $groupes;
}

function sans_accents(string $s): string
{
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    return mb_strtolower($t === false ? $s : $t);
}

/** Trouve ou crée un libellé dans un groupe ; renvoie son id. */
function libelle_obtenir(int $groupeId, string $nom, int $parQui): ?int
{
    $nom = trim(preg_replace('/\s+/u', ' ', $nom));
    if ($nom === '' || mb_strlen($nom) > 60) {
        return null;
    }
    $st = bdd()->prepare('SELECT id FROM ' . table('libelles') . ' WHERE groupe_id = ? AND nom = ?');
    $st->execute([$groupeId, $nom]);
    $id = $st->fetchColumn();
    if ($id) {
        return (int) $id;
    }
    $g = bdd()->prepare('SELECT COUNT(*) FROM ' . table('groupes') . ' WHERE id = ?');
    $g->execute([$groupeId]);
    if (!(int) $g->fetchColumn()) {
        return null;
    }
    bdd()->prepare('INSERT INTO ' . table('libelles') . ' (groupe_id, nom, ordre, cree_par, cree_le) VALUES (?, ?, 100, ?, ?)')
        ->execute([$groupeId, $nom, $parQui, maintenant()]);
    return (int) bdd()->lastInsertId();
}

/* ------------------------------------------------------------------ */
/* Durées                                                              */
/* ------------------------------------------------------------------ */

/** Lit une durée tapée : « 90 », « 90 min », « 1 h 30 », « 1h », « 2 heures ». Renvoie des minutes. */
function duree_lire(string $s): ?int
{
    $s = mb_strtolower(trim($s));
    if ($s === '') {
        return null;
    }
    if (preg_match('/^(\d+)\s*(?:h|heures?)\s*(\d+)?\s*(?:min|mn|minutes?)?$/u', $s, $m)) {
        return (int) $m[1] * 60 + (int) ($m[2] ?? 0);
    }
    if (preg_match('/^(\d+)\s*(?:min|mn|minutes?)?$/u', $s, $m)) {
        return (int) $m[1];
    }
    return null;
}

/** 95 → « 1 h 35 », 40 → « 40 min ». */
function duree_txt(?int $min): string
{
    if (!$min) {
        return '';
    }
    if ($min < 60) {
        return $min . ' min';
    }
    $h = intdiv($min, 60);
    $r = $min % 60;
    return $h . ' h' . ($r ? ' ' . str_pad((string) $r, 2, '0', STR_PAD_LEFT) : '');
}

/** Nombre à la française : 1.5 → « 1,5 », 2.0 → « 2 ». */
function nombre_txt(?float $n): string
{
    if ($n === null) {
        return '';
    }
    $t = rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    return $t;
}

/* ------------------------------------------------------------------ */
/* Ingrédients et étapes                                               */
/* ------------------------------------------------------------------ */

/** Unités reconnues (formes écrites → forme rangée). Les plus longues d'abord. */
function unites(): array
{
    static $u = null;
    if ($u !== null) {
        return $u;
    }
    $liste = [
        'c. à soupe' => ['cuillères à soupe', 'cuillère à soupe', 'cuillers à soupe', 'cuiller à soupe', 'cuil. à soupe', 'c. à soupe', 'c. à s.', 'c.à.s.', 'c.à.s', 'c à s', 'càs', 'cas', 'cs', 'c.s.'],
        'c. à café'  => ['cuillères à café', 'cuillère à café', 'cuillers à café', 'cuiller à café', 'cuil. à café', 'c. à café', 'c. à c.', 'c.à.c.', 'c.à.c', 'c à c', 'càc', 'cac', 'cc', 'c.c.'],
        'kg' => ['kilogrammes', 'kilogramme', 'kilos', 'kilo', 'kg'],
        'g'  => ['grammes', 'gramme', 'gr.', 'gr', 'g'],
        'mg' => ['mg'],
        'l'  => ['litres', 'litre', 'l'],
        'dl' => ['dl'], 'cl' => ['cl'], 'ml' => ['ml'],
        'pincée'   => ['pincées', 'pincée'],
        'sachet'   => ['sachets', 'sachet'],
        'tranche'  => ['tranches', 'tranche'],
        'gousse'   => ['gousses', 'gousse'],
        'boîte'    => ['boîtes', 'boîte', 'boites', 'boite'],
        'verre'    => ['verres', 'verre'],
        'bol'      => ['bols', 'bol'],
        'tasse'    => ['tasses', 'tasse'],
        'brin'     => ['brins', 'brin'],
        'branche'  => ['branches', 'branche'],
        'feuille'  => ['feuilles', 'feuille'],
        'botte'    => ['bottes', 'botte'],
        'bouquet'  => ['bouquets', 'bouquet'],
        'poignée'  => ['poignées', 'poignée'],
        'morceau'  => ['morceaux', 'morceau'],
        'filet'    => ['filets', 'filet'],
        'pot'      => ['pots', 'pot'],
        'cube'     => ['cubes', 'cube'],
        'rouleau'  => ['rouleaux', 'rouleau'],
        'paquet'   => ['paquets', 'paquet'],
        'tablette' => ['tablettes', 'tablette'],
        'carré'    => ['carrés', 'carré'],
        'louche'   => ['louches', 'louche'],
        'bâton'    => ['bâtons', 'bâton'],
        'noisette' => ['noisettes', 'noisette'],
        'zeste'    => ['zestes', 'zeste'],
        'trait'    => ['traits', 'trait'],
        'goutte'   => ['gouttes', 'goutte'],
        'bouteille' => ['bouteilles', 'bouteille'],
        'brique'    => ['briques', 'brique'],
        'barquette' => ['barquettes', 'barquette'],
        'pack'      => ['packs', 'pack'],
        'canette'   => ['canettes', 'canette'],
    ];
    $u = [];
    foreach ($liste as $range => $formes) {
        foreach ($formes as $f) {
            $u[$f] = $range;
        }
    }
    uksort($u, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    return $u;
}

/** Lit « 1,5 », « 1/2 », « 1 1/2 », « ½ », « 1½ » ; renvoie un nombre ou null. */
function quantite_lire(string $s): ?float
{
    $s = strtr(trim($s), ['½' => ' 1/2', '¼' => ' 1/4', '¾' => ' 3/4', '⅓' => ' 1/3', '⅔' => ' 2/3', ',' => '.']);
    $s = trim($s);
    if (preg_match('/^(\d+)\s+(\d+)\/(\d+)$/', $s, $m) && (int) $m[3] > 0) {
        return (int) $m[1] + (int) $m[2] / (int) $m[3];
    }
    if (preg_match('/^(\d+)\/(\d+)$/', $s, $m) && (int) $m[2] > 0) {
        return (int) $m[1] / (int) $m[2];
    }
    if (preg_match('/^\d+(?:\.\d+)?$/', $s)) {
        return (float) $s;
    }
    return null;
}

/**
 * Analyse la zone de texte des ingrédients, une ligne par ingrédient,
 * « [Pâte] » pour une sous-partie. Renvoie des lignes :
 * ['partie' => ?string, 'quantite' => ?float, 'quantite2' => ?float, 'unite' => ?string, 'nom' => string, 'texte' => string]
 */
function ingredients_analyser(?string $texte): array
{
    $res = [];
    $partie = null;
    $nombre = '(?:\d+\s+\d+\/\d+|\d+\/\d+|\d+(?:[.,]\d+)?\s*[½¼¾⅓⅔]?|[½¼¾⅓⅔])';
    foreach (preg_split('/\R/u', (string) $texte) as $ligne) {
        $ligne = trim(preg_replace('/^[-•*·]\s*/u', '', trim($ligne)));
        if ($ligne === '') {
            continue;
        }
        if (preg_match('/^\[(.+)\]$/u', $ligne, $m)) {
            $partie = trim($m[1]);
            continue;
        }
        $q = $q2 = null;
        $unite = null;
        $reste = $ligne;
        if (preg_match('/^(' . $nombre . ')(?:\s*(?:-|à|ou)\s*(' . $nombre . '))?\s*(.*)$/u', $ligne, $m)) {
            $q = quantite_lire($m[1]);
            $q2 = isset($m[2]) && $m[2] !== '' ? quantite_lire($m[2]) : null;
            $reste = $m[3];
            if ($q !== null) {
                $bas = mb_strtolower($reste);
                foreach (unites() as $forme => $range) {
                    $n = mb_strlen($forme);
                    if (mb_substr($bas, 0, $n) === $forme) {
                        $apres = mb_substr($reste, $n, 1);
                        if ($apres === '' || $apres === ' ' || $apres === "'" || $apres === '’' || $apres === '.' || preg_match('/[.]$/', $forme)) {
                            $unite = $range;
                            $reste = ltrim(mb_substr($reste, $n), '. ');
                            break;
                        }
                    }
                }
                if ($unite !== null) {
                    $reste = preg_replace('/^(?:de\s+|d\'\s*|d’\s*)/iu', '', $reste);
                }
            } else {
                $reste = $ligne;
            }
        }
        $res[] = ['partie' => $partie, 'quantite' => $q, 'quantite2' => $q2, 'unite' => $unite,
                  'nom' => trim($reste) !== '' ? trim($reste) : $ligne, 'texte' => $ligne];
    }
    return $res;
}

/** Repère une durée dans une étape (« cuire 20 min », « 1 h 30 », « 20 à 25 minutes »). En minutes. */
function duree_dans_texte(string $t): ?int
{
    $t = mb_strtolower($t);
    // « h » seul doit être suivi d'un chiffre, d'une espace ou de la fin (pas « 4 harengs »)
    if (preg_match('/(\d+)\s*(?:h(?![a-zà-ÿ])|heures?)\s*(\d{1,2})?(?!\d)/u', $t, $m)) {
        return (int) $m[1] * 60 + (int) ($m[2] ?? 0);
    }
    if (preg_match('/(\d+)\s*(?:(?:-|à)\s*(\d+)\s*)?(?:min\b|mn\b|minutes?)/u', $t, $m)) {
        return (int) (isset($m[2]) && $m[2] !== '' ? $m[2] : $m[1]);
    }
    return null;
}

/**
 * Analyse la zone de texte des étapes : une étape par ligne, « [Cuisson] » pour une sous-partie.
 * Renvoie [['nom' => ?string, 'etapes' => [['num' => int, 'texte' => string, 'minutes' => ?int]]]]
 */
function etapes_analyser(?string $texte): array
{
    $parties = [];
    $courante = ['nom' => null, 'etapes' => []];
    $num = 0;
    foreach (preg_split('/\R/u', (string) $texte) as $ligne) {
        $ligne = trim($ligne);
        $ligne = trim(preg_replace('/^(?:\d+\s*[.)-]\s+|[-•*·]\s*)/u', '', $ligne));
        if ($ligne === '') {
            continue;
        }
        if (preg_match('/^\[(.+)\]$/u', $ligne, $m)) {
            if ($courante['etapes'] || $courante['nom'] !== null) {
                $parties[] = $courante;
            }
            $courante = ['nom' => trim($m[1]), 'etapes' => []];
            continue;
        }
        $courante['etapes'][] = ['num' => ++$num, 'texte' => $ligne, 'minutes' => duree_dans_texte($ligne)];
    }
    if ($courante['etapes'] || $courante['nom'] !== null) {
        $parties[] = $courante;
    }
    return $parties;
}

/* ------------------------------------------------------------------ */
/* Lecture                                                             */
/* ------------------------------------------------------------------ */

/**
 * Une recette lisible par ce membre, avec auteur, libellés et photos ; null sinon.
 * « au_planning » : au planning de son foyer ; « par_planning » : lisible seulement pour cette raison.
 */
function recette_charger(int $id, array $moi): ?array
{
    $st = bdd()->prepare(
        'SELECT r.*, a.prenom AS auteur, ' . sql_visible($moi) . ' AS visible, ' . sql_au_planning($moi) . ' AS au_planning
           FROM ' . table('recettes') . ' r JOIN ' . table('utilisateurs') . ' a ON a.id = r.utilisateur_id
          WHERE r.id = ? HAVING visible = 1 OR au_planning = 1'
    );
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) {
        return null;
    }
    $r['au_planning'] = (bool) $r['au_planning'];
    $r['par_planning'] = !$r['visible'];
    unset($r['visible']);
    $r['id'] = (int) $r['id'];
    $r['utilisateur_id'] = (int) $r['utilisateur_id'];
    $r['portions'] = $r['portions'] === null ? null : (float) $r['portions'];
    foreach (['prep_min', 'cuisson_min', 'repos_min'] as $k) {
        $r[$k] = $r[$k] === null ? null : (int) $r[$k];
    }

    $st = bdd()->prepare('SELECT l.id, l.nom, l.icone, l.groupe_id, g.code, g.nom AS groupe, g.fond, g.bord
        FROM ' . table('recettes_libelles') . ' rl JOIN ' . table('libelles') . ' l ON l.id = rl.libelle_id
        JOIN ' . table('groupes') . ' g ON g.id = l.groupe_id WHERE rl.recette_id = ? ORDER BY g.ordre, l.ordre, l.nom');
    $st->execute([$id]);
    $r['libelles'] = $st->fetchAll();

    $st = bdd()->prepare('SELECT id, fichier, largeur, hauteur, principale, ordre FROM ' . table('photos') . ' WHERE recette_id = ? ORDER BY principale DESC, ordre, id');
    $st->execute([$id]);
    $r['photos'] = $st->fetchAll();

    $st = bdd()->prepare('SELECT IF(recette_a = ?, recette_b, recette_a) FROM ' . table('liens') . ' WHERE recette_a = ? OR recette_b = ?');
    $st->execute([$id, $id, $id]);
    $r['liees_ids'] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    return $r;
}

/** Le libellé « Type de plat » d'une recette (pour l'icône quand il n'y a pas de photo). */
function recette_type(array $r): ?array
{
    foreach ($r['libelles'] as $l) {
        if ($l['code'] === 'type') {
            return $l;
        }
    }
    return null;
}

/** Icône 3D à afficher sans photo. */
function icone_plat(?array $type): string
{
    $ic = $type['icone'] ?? null;
    return 'assets/icones/3d/' . ($ic && preg_match('/^[a-z0-9-]+$/', $ic) && is_file(__DIR__ . "/../assets/icones/3d/$ic.webp") ? $ic : 'plat-assiette') . '.webp';
}

/** Couleur de fond derrière l'icône du type de plat. */
function fond_plat(?array $type): string
{
    return [
        'plat-entree' => '#dff3e8', 'plat-plat' => '#fde3dc', 'plat-dessert' => '#f3e3f3', 'plat-soupe' => '#fff1c9',
        'plat-boisson' => '#dfeefb', 'plat-sauce' => '#ffe6cc', 'plat-aperitif' => '#e6f4d7', 'plat-petit-dej' => '#fff1c9',
    ][$type['icone'] ?? ''] ?? '#fde3dc';
}

/** Liste courte des recettes visibles (id, titre, auteur), pour choisir les recettes liées. */
function recettes_visibles_courtes(array $moi): array
{
    return bdd()->query('SELECT r.id, r.titre, a.prenom AS auteur FROM ' . table('recettes') . ' r JOIN ' . table('utilisateurs') . ' a ON a.id = r.utilisateur_id
        WHERE ' . sql_visible($moi) . ' ORDER BY r.titre')->fetchAll();
}

/**
 * Toutes les recettes visibles, en version « tuile » : id, titre, description, auteur,
 * photo principale, libellés (ids), ma note, source.
 */
function recettes_liste(array $moi): array
{
    $r = bdd()->query('SELECT r.id, r.titre, r.description, r.utilisateur_id, a.prenom AS auteur, r.privee, r.cree_le,
            (SELECT p.fichier FROM ' . table('photos') . ' p WHERE p.recette_id = r.id ORDER BY p.principale DESC, p.ordre, p.id LIMIT 1) AS photo,
            (SELECT n.note FROM ' . table('notes') . ' n WHERE n.recette_id = r.id AND n.utilisateur_id = ' . (int) $moi['id'] . ') AS note
        FROM ' . table('recettes') . ' r JOIN ' . table('utilisateurs') . ' a ON a.id = r.utilisateur_id
        WHERE ' . sql_visible($moi) . ' ORDER BY r.titre')->fetchAll();
    $libs = bdd()->query('SELECT rl.recette_id, rl.libelle_id FROM ' . table('recettes_libelles') . ' rl')->fetchAll();
    $parRecette = [];
    foreach ($libs as $x) {
        $parRecette[(int) $x['recette_id']][] = (int) $x['libelle_id'];
    }
    $ingr = [];
    foreach (bdd()->query('SELECT recette_id, nom FROM ' . table('ingredients') . ' ORDER BY recette_id, ordre') as $x) {
        $ingr[(int) $x['recette_id']][] = $x['nom'];
    }
    foreach ($r as &$x) {
        $x['ingr'] = $ingr[(int) $x['id']] ?? [];
        $x['id'] = (int) $x['id'];
        $x['utilisateur_id'] = (int) $x['utilisateur_id'];
        $x['note'] = $x['note'] === null ? null : (int) $x['note'];
        $x['libelles'] = $parRecette[$x['id']] ?? [];
    }
    unset($x);
    return $r;
}

/* ------------------------------------------------------------------ */
/* Photos                                                              */
/* ------------------------------------------------------------------ */

function dossier_photos(): string
{
    $d = __DIR__ . '/../photos';
    if (!is_dir($d)) {
        mkdir($d, 0755, true);
    }
    // Aucun script ne doit pouvoir s'exécuter dans ce dossier, et pas de liste des fichiers.
    // Pas de « php_flag » ici : chez OVH (PHP-FPM), Apache refuse alors tout le dossier (erreur 500).
    $regles = "Options -Indexes\n<FilesMatch \"\\.(php\\d?|phtml|phar|pl|py|cgi|sh)$\">\n    Require all denied\n</FilesMatch>\n";
    if (!is_file("$d/.htaccess") || file_get_contents("$d/.htaccess") !== $regles) {
        file_put_contents("$d/.htaccess", $regles);
    }
    return $d;
}

function photo_url(string $fichier, bool $vignette = false): string
{
    return 'photos/' . rawurlencode($fichier) . ($vignette ? '-v' : '') . '.webp';
}

/**
 * Convertit une image envoyée en WebP (grande : 1600 px de côté au plus, vignette : 480 px).
 * Renvoie [nom, largeur, hauteur] ou lève une exception avec un message lisible.
 */
function photo_convertir(string $tmp): array
{
    if (!function_exists('imagewebp')) {
        throw new RuntimeException('Le serveur ne sait pas créer d\'images WebP (extension GD).');
    }
    $info = @getimagesize($tmp);
    if (!$info) {
        throw new RuntimeException('Ce fichier n\'est pas une image.');
    }
    $img = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
        IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
        IMAGETYPE_WEBP => @imagecreatefromwebp($tmp),
        IMAGETYPE_GIF  => @imagecreatefromgif($tmp),
        default        => false,
    };
    if (!$img) {
        throw new RuntimeException('Format d\'image non reconnu (JPEG, PNG, WebP ou GIF).');
    }
    // Photos de téléphone : remettre à l'endroit
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int) (@exif_read_data($tmp)['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle) {
            $img = imagerotate($img, $angle, 0);
        }
    }
    $nom = bin2hex(random_bytes(12));
    $d = dossier_photos();
    [$l, $h] = photo_reduire($img, 1600, "$d/$nom.webp", 82);
    photo_reduire($img, 480, "$d/$nom-v.webp", 78);
    imagedestroy($img);
    return [$nom, $l, $h];
}

function photo_reduire($img, int $max, string $chemin, int $qualite): array
{
    $l = imagesx($img);
    $h = imagesy($img);
    $k = min(1, $max / max($l, $h));
    $nl = max(1, (int) round($l * $k));
    $nh = max(1, (int) round($h * $k));
    $dst = imagecreatetruecolor($nl, $nh);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagecopyresampled($dst, $img, 0, 0, 0, 0, $nl, $nh, $l, $h);
    imagewebp($dst, $chemin, $qualite);
    imagedestroy($dst);
    return [$nl, $nh];
}

function photo_supprimer_fichiers(string $fichier): void
{
    if (preg_match('/^[a-f0-9]{24}$/', $fichier)) {
        $d = __DIR__ . '/../photos';
        @unlink("$d/$fichier.webp");
        @unlink("$d/$fichier-v.webp");
    }
}

/* ------------------------------------------------------------------ */
/* Enregistrement                                                      */
/* ------------------------------------------------------------------ */

/** Réécrit les lignes analysées des ingrédients d'une recette. */
function ingredients_ranger(int $recetteId, ?string $texte): void
{
    bdd()->prepare('DELETE FROM ' . table('ingredients') . ' WHERE recette_id = ?')->execute([$recetteId]);
    $ins = bdd()->prepare('INSERT INTO ' . table('ingredients') . ' (recette_id, ordre, partie, quantite, quantite2, unite, nom) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach (ingredients_analyser($texte) as $i => $l) {
        $ins->execute([$recetteId, $i, $l['partie'] !== null ? mb_substr($l['partie'], 0, 120) : null,
            $l['quantite'], $l['quantite2'], $l['unite'], mb_substr($l['nom'], 0, 250)]);
    }
}

/** Combien de fois ce membre a cuisiné la recette, et la dernière fois. */
function cuisinee_resume(int $recetteId, int $utilisateurId): array
{
    $st = bdd()->prepare('SELECT COUNT(*) AS nb, MAX(le) AS derniere FROM ' . table('cuisinees') . ' WHERE recette_id = ? AND utilisateur_id = ?');
    $st->execute([$recetteId, $utilisateurId]);
    $x = $st->fetch();
    return ['nb' => (int) $x['nb'], 'derniere' => $x['derniere'] ? date('d/m/Y', strtotime($x['derniere'])) : null];
}

/** Ma note et la moyenne des autres membres. */
function notes_resume(int $recetteId, int $utilisateurId): array
{
    $st = bdd()->prepare('SELECT utilisateur_id, note FROM ' . table('notes') . ' WHERE recette_id = ?');
    $st->execute([$recetteId]);
    $moi = null;
    $autres = [];
    foreach ($st->fetchAll() as $n) {
        if ((int) $n['utilisateur_id'] === $utilisateurId) {
            $moi = (int) $n['note'];
        } else {
            $autres[] = (int) $n['note'];
        }
    }
    return ['moi' => $moi, 'moyenne' => $autres ? array_sum($autres) / count($autres) : null, 'nb' => count($autres)];
}

/** Copie une recette dans les recettes d'un membre (libellés et photos compris). Renvoie le nouvel id. */
function recette_copier(array $r, array $moi): int
{
    $db = bdd();
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO ' . table('recettes') . ' (utilisateur_id, titre, description, source_url, portions, portions_unite, prep_min, cuisson_min, repos_min,
            ingredients, etapes, notes, privee, copie_de, copie_de_txt, cree_le, modifie_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)')
            ->execute([$moi['id'], $r['titre'], $r['description'], $r['source_url'], $r['portions'], $r['portions_unite'], $r['prep_min'], $r['cuisson_min'],
                $r['repos_min'], $r['ingredients'], $r['etapes'], $r['notes'], $r['id'], mb_substr('copiée de la recette de ' . $r['auteur'], 0, 250), maintenant(), maintenant()]);
        $id = (int) $db->lastInsertId();
        $ins = $db->prepare('INSERT INTO ' . table('recettes_libelles') . ' (recette_id, libelle_id) VALUES (?, ?)');
        foreach ($r['libelles'] as $l) {
            $ins->execute([$id, $l['id']]);
        }
        ingredients_ranger($id, $r['ingredients']);
        $d = dossier_photos();
        $insP = $db->prepare('INSERT INTO ' . table('photos') . ' (recette_id, fichier, largeur, hauteur, principale, ordre, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($r['photos'] as $k => $ph) {
            $nouveau = bin2hex(random_bytes(12));
            if (@copy("$d/{$ph['fichier']}.webp", "$d/$nouveau.webp") && @copy("$d/{$ph['fichier']}-v.webp", "$d/$nouveau-v.webp")) {
                $insP->execute([$id, $nouveau, $ph['largeur'], $ph['hauteur'], $ph['principale'],
                    (int) $ph['ordre'] >= MM_ORDRE_PAGE ? (int) $ph['ordre'] : $k, maintenant()]);
            }
        }
        $db->commit();
        return $id;
    } catch (Throwable $ex) {
        $db->rollBack();
        throw $ex;
    }
}

/** Supprime une recette et ses photos. */
function recette_supprimer(int $id): void
{
    $st = bdd()->prepare('SELECT fichier FROM ' . table('photos') . ' WHERE recette_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $f) {
        photo_supprimer_fichiers($f);
    }
    bdd()->prepare('DELETE FROM ' . table('recettes') . ' WHERE id = ?')->execute([$id]);
}
