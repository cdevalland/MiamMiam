<?php
/*
 * Réserves du foyer : le congélateur. Le garde-manger, sans tiroirs ni quantités, a sa propre table (inc/garde-manger.php).
 *
 * Un appareil (A, B…) a des tiroirs numérotés, avec un nom facultatif. « A2 » : appareil A, tiroir 2.
 * Une ligne = un produit rangé un jour donné. Le même plat congelé deux fois fait deux lignes, chacune avec sa date.
 * Un produit épuisé ou supprimé garde sa ligne quelque temps, avec une quantité de 0, pour le bouton « Annuler ».
 */

declare(strict_types=1);

const MM_MAX_APPAREILS = 20;
const MM_MAX_TIROIRS = 12;
const MM_MAX_PRODUITS = 1000;       // en stock, par foyer
const MM_MAX_QUANTITE = 99999;
const MM_MAX_DUREE = 24;            // mois
const MM_RESERVES_PRESSE = 14;      // « à manger en premier » : jours restants
const MM_RESERVES_HABITUES = 200;   // produits déjà rangés, proposés pendant la saisie

// Dans l'ordre d'affichage. « mois » : durée proposée tant que le foyer n'a pas choisi la sienne.
const MM_TYPES_CONGELES = [
    'plat'    => ['nom' => 'Plats maison', 'mois' => 3,  'unite' => 'portions', 'icone' => 'couleur/cuisson.svg'],
    'soupe'   => ['nom' => 'Soupe',        'mois' => 3,  'unite' => 'portions', 'icone' => '3d/plat-soupe.webp'],
    'legumes' => ['nom' => 'Légumes',      'mois' => 12, 'unite' => 'g',        'icone' => 'couleur/rayon-legumes.svg'],
    'viande'  => ['nom' => 'Viande',       'mois' => 4,  'unite' => 'pièces',   'icone' => 'couleur/rayon-viande.svg'],
    'poisson' => ['nom' => 'Poisson',      'mois' => 3,  'unite' => 'pièces',   'icone' => 'couleur/rayon-poisson.svg'],
    'dessert' => ['nom' => 'Desserts',     'mois' => 3,  'unite' => 'portions', 'icone' => 'couleur/liste-gateau.svg'],
    'autre'   => ['nom' => 'Autre',        'mois' => 3,  'unite' => 'pièces',   'icone' => 'couleur/rayon-surgele.svg'],
    'pain'    => ['nom' => 'Pain',         'mois' => 1,  'unite' => 'pièces',   'icone' => 'couleur/rayon-pain.svg'],
];
// Unité => son singulier
const MM_UNITES_CONGELES = ['portions' => 'portion', 'pièces' => 'pièce', 'tranches' => 'tranche', 'g' => 'g'];

/* ------------------------------------------------------------------ */
/* Lire                                                                */
/* ------------------------------------------------------------------ */

/** Appareils d'un foyer, par lettre : ['A' => ['id', 'l', 'nom', 'tiroirs' => [nom, …]], …]. */
function reserves_lieux(int $foyerId, string $genre = 'congelateur'): array
{
    $st = bdd()->prepare('SELECT id, lettre, nom, tiroirs FROM ' . table('reserves_lieux') . ' WHERE foyer_id = ? AND genre = ? ORDER BY lettre');
    $st->execute([$foyerId, $genre]);
    $r = [];
    foreach ($st->fetchAll() as $l) {
        $r[$l['lettre']] = ['id' => (int) $l['id'], 'l' => $l['lettre'], 'nom' => $l['nom'], 'tiroirs' => json_decode($l['tiroirs'], true) ?: ['']];
    }
    return $r;
}

/** Durées proposées, en mois : celles du foyer, sinon celles de départ. */
function congelateur_durees(int $foyerId): array
{
    $st = bdd()->prepare('SELECT congelateur FROM ' . table('foyers') . ' WHERE id = ?');
    $st->execute([$foyerId]);
    return durees_lire(json_decode((string) $st->fetchColumn(), true));
}

/** Des durées complètes et sans intrus. */
function durees_lire(mixed $x): array
{
    $r = [];
    foreach (MM_TYPES_CONGELES as $code => $t) {
        $n = is_array($x) ? ($x[$code] ?? null) : null;
        $r[$code] = is_int($n) ? max(1, min(MM_MAX_DUREE, $n)) : $t['mois'];
    }
    return $r;
}

/** Tout ce que la page affiche. */
function congelateur_etat(array $moi): array
{
    $f = foyer_de($moi['id']);
    $st = bdd()->prepare('SELECT p.*, l.lettre FROM ' . table('reserves_produits') . ' p JOIN ' . table('reserves_lieux') . " l ON l.id = p.lieu_id
        WHERE l.foyer_id = ? AND l.genre = 'congelateur' AND p.quantite > 0 ORDER BY p.avant_le, p.id");
    $st->execute([$f]);
    $produits = array_map(fn($p) => [
        'id' => (int) $p['id'], 'n' => $p['nom'], 't' => isset(MM_TYPES_CONGELES[$p['type']]) ? $p['type'] : 'autre',
        'q' => (int) $p['quantite'], 'u' => $p['unite'], 'l' => $p['lettre'], 'k' => (int) $p['tiroir'],
        'le' => $p['range_le'], 'av' => $p['avant_le'], 'note' => $p['note'],
        'photo' => $p['photo'] ? photo_url($p['photo']) : null, 'vignette' => $p['photo'] ? photo_url($p['photo'], true) : null,
    ], $st->fetchAll());

    $st = bdd()->prepare('SELECT nom, type, unite FROM ' . table('reserves_habitues') . " WHERE foyer_id = ? AND genre = 'congelateur' ORDER BY fois DESC, vu_le DESC, nom LIMIT " . MM_RESERVES_HABITUES);
    $st->execute([$f]);
    return [
        'lieux'    => array_values(array_map(fn($l) => ['l' => $l['l'], 'nom' => $l['nom'], 'tiroirs' => $l['tiroirs']], reserves_lieux($f))),
        'produits' => $produits,
        'durees'   => congelateur_durees($f),
        'habitues' => array_map(fn($h) => ['n' => $h['nom'], 't' => $h['type'], 'u' => $h['unite']], $st->fetchAll()),
    ];
}

/* ------------------------------------------------------------------ */
/* Changer (à appeler dans une transaction)                            */
/* ------------------------------------------------------------------ */

/** Un produit du foyer, verrouillé ; $epuise : accepter aussi un produit dont il ne reste rien. */
function produit_verrouille(int $foyerId, int $id, bool $epuise = false): array
{
    $st = bdd()->prepare('SELECT p.*, l.tiroirs FROM ' . table('reserves_produits') . ' p JOIN ' . table('reserves_lieux') . ' l ON l.id = p.lieu_id
        WHERE p.id = ? AND l.foyer_id = ? FOR UPDATE');
    $st->execute([$id, $foyerId]);
    $p = $st->fetch();
    if (!$p || (!$epuise && !(int) $p['quantite'])) {
        throw new RuntimeException('Ce produit n\'est plus au congélateur.');
    }
    return $p;
}

/** Un jour « 2026-12-23 » qui existe, à moins de 10 ans d'aujourd'hui. */
function reserves_jour_ok(mixed $j): bool
{
    return is_string($j) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $j, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
        && abs((int) $m[1] - (int) date('Y')) <= 10;
}

/** Crée ($id = 0) ou modifie un produit. $photo : nouvelle photo, déjà convertie. Renvoie la photo à effacer, s'il y en a une. */
function produit_enregistrer(int $foyerId, array $moi, int $id, array $d, ?string $photo): ?string
{
    plan_verrouiller($foyerId);
    $avant = $id ? produit_verrouille($foyerId, $id) : null;
    $nom = trim(preg_replace('/\s+/u', ' ', (string) ($d['nom'] ?? '')) ?? '');
    $type = (string) ($d['type'] ?? '');
    // Quantité absente : pas touchée dans le formulaire, donc on garde celle de la base (quelqu'un a pu se servir entre-temps)
    $quantite = filter_var($d['quantite'] ?? $avant['quantite'] ?? null, FILTER_VALIDATE_INT);
    $unite = (string) ($d['unite'] ?? $avant['unite'] ?? '');
    $lieu = reserves_lieux($foyerId)[(string) ($d['lieu'] ?? '')] ?? null;
    $tiroir = (int) ($d['tiroir'] ?? 0);
    $note = trim((string) ($d['note'] ?? ''));
    if ($nom === '' || mb_strlen($nom) > 120) {
        throw new RuntimeException($nom === '' ? 'Écris ce que c\'est.' : 'Le nom est trop long (120 caractères au plus).');
    }
    if (!isset(MM_TYPES_CONGELES[$type]) || !isset(MM_UNITES_CONGELES[$unite])) {
        throw new RuntimeException('Choisis le type et l\'unité.');
    }
    if ($quantite === false || $quantite < 1 || $quantite > MM_MAX_QUANTITE) {
        throw new RuntimeException('Écris une quantité entre 1 et ' . MM_MAX_QUANTITE . '.');
    }
    if (!$lieu || $tiroir < 1 || $tiroir > count($lieu['tiroirs'])) {
        throw new RuntimeException('Ce tiroir n\'existe plus. Choisis-en un autre.');
    }
    if (!reserves_jour_ok($d['le'] ?? null) || !reserves_jour_ok($d['avant'] ?? null)) {
        throw new RuntimeException('Vérifie les deux dates.');
    }
    if ($d['avant'] < $d['le']) {
        throw new RuntimeException('« À manger avant le » doit être après le jour de congélation.');
    }
    if (mb_strlen($note) > 500) {
        throw new RuntimeException('La note est trop longue (500 caractères au plus).');
    }
    $cols = ['lieu_id' => $lieu['id'], 'tiroir' => $tiroir, 'nom' => $nom, 'type' => $type, 'quantite' => $quantite, 'unite' => $unite,
        'range_le' => $d['le'], 'avant_le' => $d['avant'], 'note' => $note, 'modifie_le' => maintenant()];
    if ($photo !== null || !empty($d['sans_photo'])) {
        $cols['photo'] = $photo;
    }
    $t = table('reserves_produits');
    if ($avant) {
        bdd()->prepare("UPDATE $t SET " . implode(', ', array_map(fn($c) => "$c = ?", array_keys($cols))) . ' WHERE id = ?')->execute([...array_values($cols), $id]);
        return array_key_exists('photo', $cols) ? $avant['photo'] : null;
    }
    $st = bdd()->prepare("SELECT COUNT(*) FROM $t p JOIN " . table('reserves_lieux') . ' l ON l.id = p.lieu_id WHERE l.foyer_id = ? AND p.quantite > 0');
    $st->execute([$foyerId]);
    if ((int) $st->fetchColumn() >= MM_MAX_PRODUITS) {
        throw new RuntimeException('Le congélateur est plein : ' . MM_MAX_PRODUITS . ' produits au plus.');
    }
    $cols += ['auteur_id' => $moi['id'], 'cree_le' => maintenant()];
    bdd()->prepare("INSERT INTO $t (" . implode(', ', array_keys($cols)) . ') VALUES (?' . str_repeat(', ?', count($cols) - 1) . ')')->execute(array_values($cols));
    // Il sera proposé la prochaine fois
    bdd()->prepare('INSERT INTO ' . table('reserves_habitues') . " (foyer_id, genre, nom, type, unite, fois, vu_le) VALUES (?, 'congelateur', ?, ?, ?, 1, ?)
        ON DUPLICATE KEY UPDATE nom = VALUES(nom), type = VALUES(type), unite = VALUES(unite), fois = fois + 1, vu_le = VALUES(vu_le)")
        ->execute([$foyerId, $nom, $type, $unite, maintenant()]);
    return null;
}

/** Sort $nombre d'un produit ; null : tout ce qui reste. Renvoie le nombre sorti, pour pouvoir annuler. */
function produit_sortir(int $foyerId, int $id, ?int $nombre): int
{
    $reste = (int) produit_verrouille($foyerId, $id)['quantite'];
    $nombre ??= $reste;
    if ($nombre < 1 || $nombre > $reste) {
        throw new RuntimeException($nombre < 1 ? 'Écris combien tu en sors.' : "Il n'en reste plus que $reste.");
    }
    bdd()->prepare('UPDATE ' . table('reserves_produits') . ' SET quantite = quantite - ?, modifie_le = ? WHERE id = ?')->execute([$nombre, maintenant(), $id]);
    return $nombre;
}

/** Annule une sortie ou une suppression : remet $nombre à sa place. */
function produit_remettre(int $foyerId, int $id, int $nombre): void
{
    $p = produit_verrouille($foyerId, $id, true);
    if ($nombre < 1 || (int) $p['quantite'] + $nombre > MM_MAX_QUANTITE) {
        throw new RuntimeException('Quantité non valable.');
    }
    // Son tiroir a pu disparaître entre-temps
    $tiroir = min((int) $p['tiroir'], count(json_decode($p['tiroirs'], true) ?: ['']));
    bdd()->prepare('UPDATE ' . table('reserves_produits') . ' SET quantite = quantite + ?, tiroir = ?, modifie_le = ? WHERE id = ?')
        ->execute([$nombre, $tiroir, maintenant(), $id]);
}

/** Efface les produits épuisés depuis plus d'un jour. Renvoie leurs photos, à effacer après la transaction. */
function reserves_nettoyer(int $foyerId): array
{
    $st = bdd()->prepare('SELECT p.id, p.photo FROM ' . table('reserves_produits') . ' p JOIN ' . table('reserves_lieux') . ' l ON l.id = p.lieu_id
        WHERE l.foyer_id = ? AND p.quantite = 0 AND p.modifie_le < ? FOR UPDATE');
    $st->execute([$foyerId, maintenant(-86400)]);
    $vieux = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($vieux) {
        bdd()->prepare('DELETE FROM ' . table('reserves_produits') . ' WHERE id IN (?' . str_repeat(', ?', count($vieux) - 1) . ')')->execute(array_keys($vieux));
    }
    return array_values(array_filter($vieux));
}

/** Crée ($lettre vide) ou modifie un congélateur. */
function appareil_enregistrer(int $foyerId, string $lettre, string $nom, mixed $tiroirs): void
{
    plan_verrouiller($foyerId);
    $lieux = reserves_lieux($foyerId);
    if (!is_array($tiroirs) || !$tiroirs || count($tiroirs) > MM_MAX_TIROIRS || array_filter($tiroirs, fn($t) => !is_string($t))) {
        throw new RuntimeException('Un congélateur a de 1 à ' . MM_MAX_TIROIRS . ' tiroirs.');
    }
    $json = json_encode(array_map(fn($t) => mb_substr(trim($t), 0, 40), array_values($tiroirs)), JSON_UNESCAPED_UNICODE);
    $nom = mb_substr(trim($nom), 0, 60);
    if ($nom === '') {
        throw new RuntimeException('Donne un nom au congélateur, par exemple « Cuisine ».');
    }
    $t = table('reserves_lieux');
    if ($lettre === '') {
        if (count($lieux) >= MM_MAX_APPAREILS) {
            throw new RuntimeException('Un foyer garde ' . MM_MAX_APPAREILS . ' congélateurs au plus.');
        }
        bdd()->prepare("INSERT INTO $t (foyer_id, genre, lettre, nom, tiroirs, cree_le) VALUES (?, 'congelateur', ?, ?, ?, ?)")
            ->execute([$foyerId, lettre_libre($lieux), $nom, $json, maintenant()]);
        return;
    }
    $lieu = $lieux[$lettre] ?? throw new RuntimeException('Ce congélateur n\'existe plus.');
    $st = bdd()->prepare('SELECT MAX(tiroir) FROM ' . table('reserves_produits') . ' WHERE lieu_id = ? AND quantite > 0');
    $st->execute([$lieu['id']]);
    if ((int) $st->fetchColumn() > count($tiroirs)) {
        throw new RuntimeException('Un tiroir à enlever n\'est pas vide : déplace d\'abord ce qu\'il contient.');
    }
    bdd()->prepare("UPDATE $t SET nom = ?, tiroirs = ? WHERE id = ?")->execute([$nom, $json, $lieu['id']]);
}

/** Supprime un congélateur vide. Renvoie les photos des derniers produits sortis, à effacer après la transaction. */
function appareil_supprimer(int $foyerId, string $lettre): array
{
    plan_verrouiller($foyerId);
    $lieu = reserves_lieux($foyerId)[$lettre] ?? throw new RuntimeException('Ce congélateur n\'existe plus.');
    $st = bdd()->prepare('SELECT quantite, photo FROM ' . table('reserves_produits') . ' WHERE lieu_id = ? FOR UPDATE');
    $st->execute([$lieu['id']]);
    $produits = $st->fetchAll();
    if (array_filter($produits, fn($p) => (int) $p['quantite'] > 0)) {
        throw new RuntimeException('Ce congélateur n\'est pas vide : sors ou déplace d\'abord ce qu\'il contient.');
    }
    bdd()->prepare('DELETE FROM ' . table('reserves_lieux') . ' WHERE id = ?')->execute([$lieu['id']]);
    return array_values(array_filter(array_column($produits, 'photo')));
}

/** Quelqu'un rejoint un foyer : ses congélateurs le suivent, avec une nouvelle lettre si la leur est prise. */
function reserves_demenager(int $de, int $vers): void
{
    $la = reserves_lieux($vers);
    foreach (reserves_lieux($de) as $lettre => $l) {
        $lettre = isset($la[$lettre]) ? lettre_libre($la) : $lettre;
        bdd()->prepare('UPDATE ' . table('reserves_lieux') . ' SET foyer_id = ?, lettre = ? WHERE id = ?')->execute([$vers, $lettre, $l['id']]);
        $la[$lettre] = $l;
        if (count($la) >= 26) {
            break; // plus de lettre libre
        }
    }
    $t = table('reserves_habitues');
    bdd()->prepare("INSERT INTO $t (foyer_id, genre, nom, type, unite, fois, vu_le) SELECT ?, s.genre, s.nom, s.type, s.unite, s.fois, s.vu_le FROM $t s WHERE s.foyer_id = ?
        ON DUPLICATE KEY UPDATE fois = $t.fois + VALUES(fois)")->execute([$vers, $de]);
}
