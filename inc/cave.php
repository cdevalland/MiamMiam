<?php
/*
 * Cave à vin du foyer.
 *
 * Une fiche = une cuvée et un millésime. Tous les membres du foyer lisent et modifient la même cave ;
 * la note, le favori et le commentaire sont propres à chacun.
 * Le nombre de bouteilles n'est écrit nulle part : c'est la somme des entrées moins celle des sorties.
 */

declare(strict_types=1);

require_once __DIR__ . '/cave-plan.php';
require_once __DIR__ . '/cave-contacts.php';

const MM_MAX_PHOTOS_VIN = 4;

// Couleur du vin => nom, fond des tuiles, verre et capsule de la bouteille dessinée, pastille du filtre
const MM_COULEURS_VIN = [
    'rouge'    => ['nom' => 'Rouge',    'fond' => '#f7dfe3', 'verre' => '#4a1522', 'capsule' => '#a3223c', 'pastille' => '#a3223c'],
    'blanc'    => ['nom' => 'Blanc',    'fond' => '#fbf3cf', 'verre' => '#a9ad5a', 'capsule' => '#c79a1e', 'pastille' => '#f0d96b'],
    'rose'     => ['nom' => 'Rosé',     'fond' => '#fde4e4', 'verre' => '#ee9d98', 'capsule' => '#c9606c', 'pastille' => '#f3a5a5'],
    'bulles'   => ['nom' => 'Bulles',   'fond' => '#e4efe6', 'verre' => '#2f5a43', 'capsule' => '#c9a13a', 'pastille' => '#4d8a68'],
    'moelleux' => ['nom' => 'Moelleux', 'fond' => '#fde9c6', 'verre' => '#cf8a24', 'capsule' => '#7d4a10', 'pastille' => '#d98f22'],
];

// Curseurs de goût, de 0 à 100 : colonne => nom, côté gauche, côté droit
const MM_GOUTS = [
    'puissance' => ['Corps', 'Léger', 'Puissant'],
    'tanins'    => ['Tanins', 'Souple', 'Tannique'], // rouges seulement
    'sucre'     => ['Sucre', 'Sec', 'Moelleux'],
    'acidite'   => ['Acidité', 'Peu acide', 'Acide'],
];

// Ce que l'IA du connecteur peut proposer : nom dans la colonne propose_ia => colonnes de la fiche
const MM_CHAMPS_IA = [
    'cepages' => ['cepages'],
    'aromes'  => ['aromes'],
    'plats'   => ['plats'],
    'garde'   => ['boire_de', 'boire_a'],
];
const MM_SOURCE_IA = 'Proposé par l\'IA.';

const MM_RAISONS = ['bue' => 'Bue', 'offerte' => 'Offerte', 'cassee' => 'Cassée ou bouchonnée'];

// Descriptif affiché tant que le foyer n'a pas écrit le sien
const MM_REGIONS = [
    'Alsace' => 'Des coteaux abrités de la pluie par les Vosges. On y fait surtout des blancs, nommés le plus souvent d\'après leur cépage : riesling, gewurztraminer, pinot gris, sylvaner…',
    'Beaujolais' => 'Au sud de la Bourgogne, le pays du gamay. Des rouges fruités et souples, à boire jeunes, et des crus comme Morgon ou Moulin-à-Vent qui savent attendre quelques années.',
    'Bordeaux' => 'Le pays de l\'assemblage : cabernet sauvignon sur la rive gauche, merlot sur la rive droite. Les rouges y sont souvent faits pour attendre, et le Sud donne de grands vins doux.',
    'Bourgogne' => 'Ici, chaque parcelle compte. Deux cépages dominent, le pinot noir en rouge et le chardonnay en blanc, avec des goûts qui changent d\'un village à l\'autre.',
    'Champagne' => 'Un vignoble du nord, sur la craie. Le pinot noir, le meunier et le chardonnay y donnent des vins vifs, qui prennent leur mousse dans la bouteille.',
    'Corse' => 'Des vignes entre mer et montagne, avec des cépages de l\'île : niellucciu et sciaccarellu en rouge et en rosé, vermentinu en blanc.',
    'Jura' => 'Un petit vignoble de moyenne montagne aux vins très personnels. Le savagnin et le vin jaune, élevé sous un voile de levures, donnent des goûts de noix et de curry.',
    'Languedoc' => 'Un vaste vignoble de garrigue, du Gard à l\'Aude. Syrah, grenache, carignan et mourvèdre y donnent des rouges généreux ; près de l\'étang de Thau, le picpoul fait des blancs vifs.',
    'Loire' => 'Le long du fleuve, de Nantes au Centre : des blancs vifs, des rouges de cabernet franc frais et fruités, des bulles et des moelleux.',
    'Provence' => 'Un vignoble de soleil et de mistral, entre les Alpes et la Méditerranée. C\'est la terre du rosé : grenache, cinsault, syrah et mourvèdre y donnent des vins secs et frais.',
    'Roussillon' => 'Au pied des Pyrénées, un pays très ensoleillé. Des rouges chaleureux, et surtout de grands vins doux naturels : Banyuls, Maury, Rivesaltes.',
    'Savoie' => 'Des vignes en pente, face aux Alpes. Des blancs légers et frais (jacquère, altesse), parfaits avec le fromage fondu, et un rouge épicé, la mondeuse.',
    'Sud-Ouest' => 'Une mosaïque de vignobles, de Bergerac aux Pyrénées, aux cépages bien à eux : malbec à Cahors, tannat à Madiran, mansengs à Jurançon pour des blancs secs ou moelleux.',
    'Vallée du Rhône' => 'Au nord, la syrah presque seule sur des coteaux raides. Au sud, le grenache mêlé à d\'autres cépages, pour des rouges chaleureux, aux notes d\'épices et de garrigue.',
];

// Appellations courantes : elles sont proposées pendant la saisie et remplissent la région
const MM_APPELLATIONS = [
    'Alsace' => ['Alsace', 'Alsace grand cru', 'Crémant d\'Alsace'],
    'Beaujolais' => ['Beaujolais', 'Beaujolais-Villages', 'Brouilly', 'Chénas', 'Chiroubles', 'Côte de Brouilly', 'Fleurie', 'Juliénas', 'Morgon', 'Moulin-à-Vent', 'Régnié', 'Saint-Amour'],
    'Bordeaux' => ['Barsac', 'Blaye Côtes de Bordeaux', 'Bordeaux', 'Bordeaux supérieur', 'Côtes de Bourg', 'Crémant de Bordeaux', 'Entre-deux-Mers', 'Fronsac', 'Graves', 'Haut-Médoc', 'Lalande-de-Pomerol', 'Listrac-Médoc', 'Margaux', 'Médoc', 'Moulis', 'Pauillac', 'Pessac-Léognan', 'Pomerol', 'Saint-Émilion', 'Saint-Émilion grand cru', 'Saint-Estèphe', 'Saint-Julien', 'Sauternes'],
    'Bourgogne' => ['Aloxe-Corton', 'Beaune', 'Bourgogne', 'Bourgogne aligoté', 'Chablis', 'Chambolle-Musigny', 'Chassagne-Montrachet', 'Crémant de Bourgogne', 'Gevrey-Chambertin', 'Givry', 'Mâcon-Villages', 'Marsannay', 'Mercurey', 'Meursault', 'Montagny', 'Morey-Saint-Denis', 'Nuits-Saint-Georges', 'Petit Chablis', 'Pommard', 'Pouilly-Fuissé', 'Puligny-Montrachet', 'Rully', 'Saint-Véran', 'Santenay', 'Savigny-lès-Beaune', 'Volnay', 'Vosne-Romanée'],
    'Champagne' => ['Champagne', 'Coteaux champenois'],
    'Corse' => ['Ajaccio', 'Corse', 'Muscat du Cap Corse', 'Patrimonio'],
    'Jura' => ['Arbois', 'Château-Chalon', 'Côtes du Jura', 'Crémant du Jura', 'L\'Étoile', 'Macvin du Jura'],
    'Languedoc' => ['Cabardès', 'Clairette du Languedoc', 'Corbières', 'Crémant de Limoux', 'Faugères', 'Fitou', 'La Clape', 'Languedoc', 'Limoux', 'Minervois', 'Muscat de Frontignan', 'Pic Saint-Loup', 'Picpoul de Pinet', 'Saint-Chinian', 'Terrasses du Larzac'],
    'Loire' => ['Anjou', 'Bonnezeaux', 'Bourgueil', 'Cheverny', 'Chinon', 'Coteaux du Layon', 'Crémant de Loire', 'Menetou-Salon', 'Montlouis-sur-Loire', 'Muscadet', 'Muscadet Sèvre et Maine', 'Pouilly-Fumé', 'Quarts de Chaume', 'Quincy', 'Reuilly', 'Saint-Nicolas-de-Bourgueil', 'Sancerre', 'Saumur', 'Saumur-Champigny', 'Savennières', 'Touraine', 'Vouvray'],
    'Provence' => ['Bandol', 'Bellet', 'Cassis', 'Coteaux d\'Aix-en-Provence', 'Coteaux varois en Provence', 'Côtes de Provence', 'Les Baux-de-Provence', 'Palette'],
    'Roussillon' => ['Banyuls', 'Collioure', 'Côtes du Roussillon', 'Côtes du Roussillon Villages', 'Maury', 'Muscat de Rivesaltes', 'Rivesaltes'],
    'Savoie' => ['Roussette de Savoie', 'Savoie', 'Seyssel'],
    'Sud-Ouest' => ['Bergerac', 'Buzet', 'Cahors', 'Côtes de Gascogne', 'Fronton', 'Gaillac', 'Irouléguy', 'Jurançon', 'Madiran', 'Marcillac', 'Monbazillac', 'Pacherenc du Vic-Bilh', 'Pécharmant'],
    'Vallée du Rhône' => ['Beaumes de Venise', 'Châteauneuf-du-Pape', 'Clairette de Die', 'Condrieu', 'Cornas', 'Costières de Nîmes', 'Côte-Rôtie', 'Côtes du Rhône', 'Côtes du Rhône Villages', 'Crozes-Hermitage', 'Gigondas', 'Hermitage', 'Lirac', 'Luberon', 'Muscat de Beaumes-de-Venise', 'Rasteau', 'Saint-Joseph', 'Saint-Péray', 'Tavel', 'Vacqueyras', 'Ventoux', 'Vinsobres'],
];

/* ------------------------------------------------------------------ */
/* Lire la saisie                                                      */
/* ------------------------------------------------------------------ */

/** « 12,50 € » => 12.5 ; vide => null ; incompris ou hors limites => false. */
function prix_lire(mixed $s): float|null|false
{
    $s = str_replace([' ', "\u{a0}", "\u{202f}", '€', ','], ['', '', '', '', '.'], trim((string) $s));
    if ($s === '') {
        return null;
    }
    return preg_match('/^\d{1,6}(\.\d{1,2})?$/', $s) ? (float) $s : false;
}

/** Date « 2026-12-22 » valable et pas dans le futur ; vide => aujourd'hui ; sinon false. */
function jour_lire(mixed $s): string|false
{
    $s = trim((string) $s);
    if ($s === '') {
        return date('Y-m-d');
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s && $s >= '1950-01-01' && $s <= date('Y-m-d') ? $s : false;
}

/** « fraise, Pêche ,, » => « fraise, Pêche ». */
function virgules_ranger(string $s): string
{
    return implode(', ', array_unique(array_filter(array_map('trim', preg_split('/[,;\n]+/', $s)), fn($x) => $x !== '')));
}

function virgules_liste(string $s): array
{
    return $s === '' ? [] : explode(', ', $s);
}

/* ------------------------------------------------------------------ */
/* Lire la cave                                                        */
/* ------------------------------------------------------------------ */

function sql_stock(): string
{
    return '(SELECT COALESCE(SUM(IF(m.sens = \'entree\', 1, -1) * CAST(m.nombre AS SIGNED)), 0) FROM ' . table('vins_mouvements') . ' m WHERE m.vin_id = v.id)';
}

/** Les vins d'un foyer, avec leur stock et mon avis. $id : un seul vin. */
function cave_vins(int $foyerId, int $moiId, ?int $id = null): array
{
    $st = bdd()->prepare('SELECT v.*, ' . sql_stock() . ' AS stock, a.note, a.favori, a.commentaire,
            (SELECT p.fichier FROM ' . table('vins_photos') . ' p WHERE p.vin_id = v.id ORDER BY p.principale DESC, p.id LIMIT 1) AS photo
        FROM ' . table('vins') . ' v LEFT JOIN ' . table('vins_avis') . ' a ON a.vin_id = v.id AND a.utilisateur_id = ?
        WHERE v.foyer_id = ?' . ($id === null ? '' : ' AND v.id = ?') . ' ORDER BY v.id');
    $st->execute($id === null ? [$moiId, $foyerId] : [$moiId, $foyerId, $id]);
    $entier = fn($x) => $x === null ? null : (int) $x;
    return array_map(function ($v) use ($entier) {
        foreach (['id', 'foyer_id', 'stock', 'favori'] as $k) {
            $v[$k] = (int) $v[$k];
        }
        foreach (['millesime', 'boire_de', 'boire_a', 'note', ...array_keys(MM_GOUTS)] as $k) {
            $v[$k] = $entier($v[$k]);
        }
        foreach (['degre', 'prix_estime'] as $k) {
            $v[$k] = $v[$k] === null ? null : (float) $v[$k];
        }
        $v['contenance'] = (float) $v['contenance'];
        $v['commentaire'] = (string) $v['commentaire'];
        return $v;
    }, $st->fetchAll());
}

/** Toutes les entrées et sorties du foyer, de la plus récente à la plus ancienne, pour cave-stats.php. */
function cave_mouvements(int $foyerId): array
{
    $st = bdd()->prepare('SELECT m.vin_id, m.sens, m.nombre, m.jour, m.prix, m.raison, m.contact_id FROM ' . table('vins_mouvements') . ' m
        JOIN ' . table('vins') . ' v ON v.id = m.vin_id WHERE v.foyer_id = ? ORDER BY m.jour DESC, m.id DESC');
    $st->execute([$foyerId]);
    return array_map(fn($m) => ['vin' => (int) $m['vin_id'], 'sens' => $m['sens'], 'n' => (int) $m['nombre'], 'jour' => $m['jour'], 'prix' => $m['prix'] === null ? null : (float) $m['prix'],
        'raison' => $m['raison'], 'contact' => $m['contact_id'] === null ? null : (int) $m['contact_id']], $st->fetchAll());
}

/** Un vin de ma cave, ou null s'il n'existe pas ou appartient à un autre foyer. */
function vin_charger(int $id, array $moi): ?array
{
    return $id > 0 ? (cave_vins(foyer_de($moi['id']), $moi['id'], $id)[0] ?? null) : null;
}

/** Nom affiché : le domaine, sinon la cuvée. */
function vin_titre(array $v): string
{
    return $v['domaine'] !== '' ? $v['domaine'] : $v['cuvee'];
}

function vin_photos(int $id): array
{
    $st = bdd()->prepare('SELECT * FROM ' . table('vins_photos') . ' WHERE vin_id = ? ORDER BY principale DESC, id');
    $st->execute([$id]);
    return $st->fetchAll();
}

/** Entrées et sorties, de la plus récente à la plus ancienne. */
function vin_mouvements(int $id): array
{
    $st = bdd()->prepare('SELECT m.*, u.prenom, c.nom AS contact FROM ' . table('vins_mouvements') . ' m LEFT JOIN ' . table('utilisateurs') . ' u ON u.id = m.auteur_id
        LEFT JOIN ' . table('vins_contacts') . ' c ON c.id = m.contact_id
        WHERE m.vin_id = ? ORDER BY m.jour DESC, m.id DESC');
    $st->execute([$id]);
    return array_map(fn($m) => [
        'id' => (int) $m['id'], 'sens' => $m['sens'], 'nombre' => (int) $m['nombre'], 'jour' => $m['jour'],
        'prix' => $m['prix'] === null ? null : (float) $m['prix'], 'vendeur' => $m['contact'] ?? $m['vendeur'], 'contact' => $m['contact_id'] === null ? null : (int) $m['contact_id'],
        'raison' => MM_RAISONS[$m['raison']] ?? '', 'par' => (string) $m['prenom'],
    ], $st->fetchAll());
}

/** Avis des autres membres du foyer. */
function vin_avis_autres(array $v, int $moiId): array
{
    $st = bdd()->prepare('SELECT u.prenom, a.note, a.commentaire FROM ' . table('vins_avis') . ' a JOIN ' . table('utilisateurs') . ' u ON u.id = a.utilisateur_id
        JOIN ' . table('foyers_membres') . ' f ON f.utilisateur_id = u.id AND f.foyer_id = ?
        WHERE a.vin_id = ? AND a.utilisateur_id <> ? AND u.actif = 1 AND (a.note IS NOT NULL OR a.commentaire <> \'\') ORDER BY u.prenom');
    $st->execute([$v['foyer_id'], $v['id'], $moiId]);
    return $st->fetchAll();
}

/** Ce qui change sur la fiche après une action : stock, places, mouvements, avis. */
function vin_etat(array $v): array
{
    return ['id' => $v['id'], 'stock' => $v['stock'], 'note' => $v['note'], 'favori' => (bool) $v['favori'], 'mouvements' => vin_mouvements($v['id']),
        'places' => array_keys(cave_places($v['foyer_id'], $v['id']))];
}

/** Descriptif d'une région ou d'une appellation : ['texte' =>, 'source' =>]. */
function cave_texte(int $foyerId, string $genre, string $nom): array
{
    if ($nom !== '') {
        $st = bdd()->prepare('SELECT texte, source FROM ' . table('vins_textes') . ' WHERE foyer_id = ? AND genre = ? AND nom = ?');
        $st->execute([$foyerId, $genre, $nom]);
        if ($t = $st->fetch()) {
            return $t;
        }
        if ($genre === 'region') {
            foreach (MM_REGIONS as $region => $texte) {
                if (sans_accents($region) === sans_accents($nom)) {
                    return ['texte' => $texte, 'source' => ''];
                }
            }
        }
    }
    return ['texte' => '', 'source' => ''];
}

/** Le même vin (cuvée et millésime) déjà dans la cave, ou null. */
function vin_jumeau(int $foyerId, array $v): ?int
{
    $st = bdd()->prepare('SELECT id FROM ' . table('vins') . ' WHERE foyer_id = ? AND couleur = ? AND domaine = ? AND cuvee = ? AND appellation = ?
        AND millesime <=> ? AND contenance = ? LIMIT 1');
    $st->execute([$foyerId, $v['couleur'], $v['domaine'], $v['cuvee'], $v['appellation'], $v['millesime'], $v['contenance']]);
    return ((int) $st->fetchColumn()) ?: null;
}

/** Appellation => [région, pays] : celles de la liste, puis celles de la cave (qui l'emportent). */
function regions_connues(array $vins): array
{
    $r = [];
    foreach (MM_APPELLATIONS as $region => $liste) {
        foreach ($liste as $a) {
            $r[$a] = [$region, 'France'];
        }
    }
    foreach ($vins as $v) {
        if ($v['appellation'] !== '' && $v['region'] !== '') {
            $r[$v['appellation']] = [$v['region'], $v['pays']];
        }
    }
    return $r;
}

/** Le nom déjà connu qui ne diffère que par les accents ou les majuscules, sinon le nom tel quel. */
function nom_connu(string $nom, array $connus): string
{
    foreach ($nom === '' ? [] : $connus as $c) {
        if (sans_accents((string) $c) === sans_accents($nom)) {
            return (string) $c;
        }
    }
    return $nom;
}

/** « À garder », « À boire », « À boire vite », « Épuisé », ou '' si on ne sait pas (même règle que etat() dans cave-commun.js). */
function vin_quand(array $v): string
{
    $an = (int) date('Y');
    return match (true) {
        $v['stock'] <= 0 => 'Épuisé',
        $v['boire_de'] !== null && $an < $v['boire_de'] => 'À garder',
        $v['boire_a'] !== null && $an >= $v['boire_a'] - 1 => 'À boire vite',
        $v['boire_de'] !== null || $v['boire_a'] !== null => 'À boire',
        default => '',
    };
}

/* ------------------------------------------------------------------ */
/* Changer la cave                                                     */
/* ------------------------------------------------------------------ */

/** Nombre, jour, prix et vendeur d'une entrée ou d'une sortie ; prix et vendeur : pour une entrée seulement. */
function mouvement_lire(string $sens, array $d): array
{
    $nombre = filter_var($d['nombre'] ?? null, FILTER_VALIDATE_INT);
    if (!$nombre || $nombre < 1 || $nombre > 999) {
        throw new RuntimeException('Le nombre de bouteilles doit aller de 1 à 999.');
    }
    $jour = jour_lire($d['jour'] ?? '');
    if ($jour === false) {
        throw new RuntimeException('La date n\'est pas valable, ou elle est dans le futur.');
    }
    $prix = $sens === 'entree' ? prix_lire($d['prix'] ?? '') : null;
    if ($prix === false) {
        throw new RuntimeException('Le prix n\'est pas compris : écris par exemple 12,50.');
    }
    return [$nombre, $jour, $prix, $sens === 'entree' ? vendeur_lire((string) ($d['vendeur'] ?? '')) : ''];
}

/**
 * Note une entrée ou une sortie. Lève une RuntimeException avec un message lisible si c'est impossible.
 * Pour une entrée : prix, vendeur (son contact est créé s'il est nouveau). Pour une sortie : raison, et places (« A5-6 »…) des bouteilles prises.
 */
function vin_bouger(int $vinId, array $moi, string $sens, array $d): void
{
    [$nombre, $jour, $prix, $vendeur] = mouvement_lire($sens, $d);
    $raison = $sens === 'sortie' ? (string) ($d['raison'] ?? 'bue') : '';
    if ($sens === 'sortie' && !isset(MM_RAISONS[$raison])) {
        throw new RuntimeException('Raison de sortie inconnue.');
    }
    if ($sens === 'sortie') {
        $reste = vin_stock_verrouille($vinId) - $nombre;
        if ($reste < 0) {
            throw new RuntimeException('Il ne reste pas autant de bouteilles. Recharge la page.');
        }
        plan_sortir(foyer_de($moi['id']), $vinId, $nombre, $reste, is_array($d['places'] ?? null) ? $d['places'] : null);
    }
    $contact = $vendeur === '' ? null : contact_nomme(foyer_de($moi['id']), $vendeur);
    bdd()->prepare('INSERT INTO ' . table('vins_mouvements') . ' (vin_id, sens, nombre, jour, prix, vendeur, contact_id, raison, auteur_id, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$vinId, $sens, $nombre, $jour, $prix, $vendeur, $contact, $raison, $moi['id'], maintenant()]);
}

/** Stock d'un vin, en bloquant sa fiche jusqu'à la fin de la transaction : deux sorties en même temps se suivent. */
function vin_stock_verrouille(int $vinId): int
{
    bdd()->prepare('SELECT id FROM ' . table('vins') . ' WHERE id = ? FOR UPDATE')->execute([$vinId]);
    $st = bdd()->prepare('SELECT sens, nombre FROM ' . table('vins_mouvements') . ' WHERE vin_id = ? FOR UPDATE');
    $st->execute([$vinId]);
    return array_sum(array_map(fn($m) => $m['sens'] === 'entree' ? (int) $m['nombre'] : -(int) $m['nombre'], $st->fetchAll()));
}

/** Corrige un achat déjà noté : nombre, prix, vendeur (son contact est créé s'il est nouveau), date. À appeler dans une transaction. */
function vin_modifier_achat(int $vinId, int $mouvementId, int $foyerId, array $d): void
{
    [$nombre, $jour, $prix, $vendeur] = mouvement_lire('entree', $d);
    $stock = vin_stock_verrouille($vinId);
    $st = bdd()->prepare('SELECT nombre FROM ' . table('vins_mouvements') . ' WHERE id = ? AND vin_id = ? AND sens = \'entree\'');
    $st->execute([$mouvementId, $vinId]);
    $avant = $st->fetchColumn();
    if ($avant === false) {
        throw new RuntimeException('Cet achat n\'existe plus. Recharge la page.');
    }
    $enMoins = (int) $avant - $nombre;
    if ($enMoins > $stock) {
        throw new RuntimeException('Impossible : une partie de ces bouteilles est déjà sortie. Efface d\'abord les sorties.');
    }
    $contact = $vendeur === '' ? null : contact_nomme($foyerId, $vendeur);
    bdd()->prepare('UPDATE ' . table('vins_mouvements') . ' SET nombre = ?, jour = ?, prix = ?, vendeur = ?, contact_id = ? WHERE id = ?')
        ->execute([$nombre, $jour, $prix, $vendeur, $contact, $mouvementId]);
    if ($enMoins > 0) {
        plan_sortir($foyerId, $vinId, $enMoins, $stock - $enMoins, null);
    }
}

/** Efface une ligne de l'historique (erreur de saisie). */
function vin_annuler_mouvement(int $vinId, int $mouvementId, int $foyerId): void
{
    $stock = vin_stock_verrouille($vinId);
    $st = bdd()->prepare('SELECT sens, nombre FROM ' . table('vins_mouvements') . ' WHERE id = ? AND vin_id = ?');
    $st->execute([$mouvementId, $vinId]);
    $m = $st->fetch();
    if (!$m) {
        return; // déjà effacée
    }
    if ($m['sens'] === 'entree' && $stock < (int) $m['nombre']) {
        throw new RuntimeException('Impossible : une partie de ces bouteilles est déjà sortie. Efface d\'abord les sorties.');
    }
    bdd()->prepare('DELETE FROM ' . table('vins_mouvements') . ' WHERE id = ?')->execute([$mouvementId]);
    if ($m['sens'] === 'entree') { // ces bouteilles n'ont jamais existé : leurs places se libèrent
        plan_sortir($foyerId, $vinId, (int) $m['nombre'], $stock - (int) $m['nombre'], null);
    }
}

/** Enregistre ma note (null : effacée), mon favori ou mon commentaire ; ce qui n'est pas donné ne change pas. */
function vin_avis_enregistrer(int $vinId, int $moiId, array $champs): void
{
    $champs = array_intersect_key($champs, ['note' => 1, 'favori' => 1, 'commentaire' => 1]);
    if (!$champs) {
        return;
    }
    $champs['modifie_le'] = maintenant();
    $cols = array_keys($champs);
    bdd()->prepare('INSERT INTO ' . table('vins_avis') . ' (vin_id, utilisateur_id, ' . implode(', ', $cols) . ') VALUES (?, ?' . str_repeat(', ?', count($cols)) . ')
        ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn($c) => "$c = VALUES($c)", $cols)))
        ->execute([$vinId, $moiId, ...array_values($champs)]);
}

/**
 * Photos envoyées par le formulaire : suppressions, ajouts, choix de la principale.
 * $creees reçoit les fichiers créés. Renvoie [fichiers à effacer une fois tout enregistré, avertissements].
 */
function vin_photos_enregistrer(int $vinId, array &$creees): array
{
    $t = table('vins_photos');
    $existantes = array_column(vin_photos($vinId), 'fichier', 'id');
    $avertissements = $effacer = $nouvelles = [];
    foreach (array_map('intval', (array) ($_POST['photo_suppr'] ?? [])) as $pid) {
        if (isset($existantes[$pid])) {
            bdd()->prepare("DELETE FROM $t WHERE id = ?")->execute([$pid]);
            $effacer[] = $existantes[$pid];
            unset($existantes[$pid]);
        }
    }
    foreach ((array) ($_FILES['photos']['error'] ?? []) as $k => $err) {
        $nom = (string) $_FILES['photos']['name'][$k];
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if (count($existantes) + count($nouvelles) >= MM_MAX_PHOTOS_VIN) {
            $avertissements[] = 'Un vin garde ' . MM_MAX_PHOTOS_VIN . ' photos au plus : les suivantes n\'ont pas été ajoutées.';
            break;
        }
        if ($err !== UPLOAD_ERR_OK) {
            $avertissements[] = "« $nom » n'a pas pu être envoyée" . (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? ' (trop lourde).' : '.');
            continue;
        }
        try {
            [$f, $l, $h] = photo_convertir($_FILES['photos']['tmp_name'][$k]);
        } catch (RuntimeException $ex) {
            $avertissements[] = "« $nom » : " . $ex->getMessage();
            continue;
        }
        $creees[] = $f;
        bdd()->prepare("INSERT INTO $t (vin_id, fichier, largeur, hauteur, cree_le) VALUES (?, ?, ?, ?, ?)")->execute([$vinId, $f, $l, $h, maintenant()]);
        $nouvelles[$k] = (int) bdd()->lastInsertId();
    }
    // La principale : celle choisie (« n0 » pour une nouvelle), sinon la première
    $choix = (string) ($_POST['photo_principale'] ?? '');
    $pid = preg_match('/^n(\d+)$/', $choix, $m) ? ($nouvelles[(int) $m[1]] ?? null) : (isset($existantes[(int) $choix]) ? (int) $choix : null);
    $pid ??= array_key_first($existantes) ?? (array_values($nouvelles)[0] ?? null);
    bdd()->prepare("UPDATE $t SET principale = (id = ?) WHERE vin_id = ?")->execute([(int) $pid, $vinId]);
    return [$effacer, $avertissements];
}

/** Supprime une fiche, son historique et ses photos. */
function vin_supprimer(int $id): void
{
    $photos = vin_photos($id);
    bdd()->prepare('DELETE FROM ' . table('vins') . ' WHERE id = ?')->execute([$id]);
    foreach ($photos as $p) {
        photo_supprimer_fichiers($p['fichier']);
    }
}

/**
 * Quelqu'un rejoint un foyer : ses vins le suivent, avec leur historique. Les descriptifs déjà
 * écrits par le foyer sont gardés. À appeler dans la transaction de foyer_ajouter().
 */
function cave_demenager(int $de, int $vers): void
{
    bdd()->prepare('UPDATE ' . table('vins') . ' SET foyer_id = ? WHERE foyer_id = ?')->execute([$vers, $de]);
    plan_demenager($de, $vers);
    contacts_demenager($de, $vers);
    $t = table('vins_textes');
    bdd()->prepare("INSERT IGNORE INTO $t (foyer_id, genre, nom, texte, source) SELECT ?, s.genre, s.nom, s.texte, s.source FROM $t s WHERE s.foyer_id = ?")
        ->execute([$vers, $de]);
}

/* ------------------------------------------------------------------ */
/* Affichage                                                           */
/* ------------------------------------------------------------------ */

/** « 12,50 € », « 9 € ». */
function euros(float $n): string
{
    return str_replace(',00', '', number_format($n, 2, ',', ' ')) . ' €';
}

/** Bouteille dessinée, à la couleur du vin, avec son année sur l'étiquette (quand il n'y a pas de photo). */
function bouteille_svg(array $v): string
{
    $c = MM_COULEURS_VIN[$v['couleur']] ?? MM_COULEURS_VIN['rouge'];
    return '<svg class="bouteille" viewBox="0 0 60 180" aria-hidden="true"><path d="M23 6h14v44c0 14 15 18 15 38v92H8V88c0-20 15-24 15-38z" fill="' . $c['verre'] . '"/>'
        . '<rect x="21" y="4" width="18" height="26" rx="3" fill="' . $c['capsule'] . '"/><rect x="8" y="100" width="44" height="50" fill="#fffaf2"/>'
        . '<rect x="15" y="109" width="30" height="4" rx="2" fill="' . $c['capsule'] . '"/>'
        . '<text x="30" y="133" text-anchor="middle" font-size="14" font-weight="700" fill="#2a1d17">' . ($v['millesime'] ?: '') . '</text>'
        . '<path d="M14 90v82" stroke="#fff" stroke-opacity=".28" stroke-width="3" stroke-linecap="round"/></svg>';
}
