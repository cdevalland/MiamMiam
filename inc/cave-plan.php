<?php
/*
 * Plan de la cave : où est rangée chaque bouteille.
 *
 * Un emplacement (A, B…) réunit des casiers posés côte à côte. Les colonnes se comptent à la suite, de gauche
 * à droite ; les rangées se comptent depuis le haut de chaque casier. « A5-6 » : emplacement A, rangée 5, colonne 6.
 * Ranger est facultatif : une bouteille sans place est « à ranger ». Un vin n'a jamais plus de places que de bouteilles.
 */

declare(strict_types=1);

const MM_MAX_LIEUX = 20;
const MM_MAX_CASIERS = 12;
const MM_MAX_COTE = 30; // rangées ou colonnes d'un casier
const MM_CASIERS_DEPART = [[5, 14], [6, 14], [6, 14]]; // proposés pour le premier emplacement : [colonnes, rangées]

/* ------------------------------------------------------------------ */
/* Lire le plan                                                        */
/* ------------------------------------------------------------------ */

/** Emplacements d'un foyer, par lettre : ['A' => ['id', 'l', 'nom', 'casiers' => [[colonnes, rangées], …]], …]. */
function cave_lieux(int $foyerId): array
{
    $st = bdd()->prepare('SELECT id, lettre, nom, casiers FROM ' . table('vins_lieux') . ' WHERE foyer_id = ? ORDER BY lettre');
    $st->execute([$foyerId]);
    $r = [];
    foreach ($st->fetchAll() as $l) {
        $r[$l['lettre']] = ['id' => (int) $l['id'], 'l' => $l['lettre'], 'nom' => $l['nom'], 'casiers' => json_decode($l['casiers'], true) ?: [[1, 1]]];
    }
    return $r;
}

/** Bouteilles rangées d'un foyer : ['A5-6' => numéro du vin, …], dans l'ordre du plan. $vinId : un seul vin. */
function cave_places(int $foyerId, ?int $vinId = null): array
{
    $st = bdd()->prepare('SELECT l.lettre, p.rangee, p.colonne, p.vin_id FROM ' . table('vins_places') . ' p JOIN ' . table('vins_lieux') . ' l ON l.id = p.lieu_id
        WHERE l.foyer_id = ?' . ($vinId === null ? '' : ' AND p.vin_id = ?') . ' ORDER BY l.lettre, p.rangee, p.colonne');
    $st->execute($vinId === null ? [$foyerId] : [$foyerId, $vinId]);
    $r = [];
    foreach ($st->fetchAll() as $p) {
        $r[$p['lettre'] . $p['rangee'] . '-' . $p['colonne']] = (int) $p['vin_id'];
    }
    return $r;
}

/** « A5-6 », « a 5,6 » ou « A-5-6 » => ['A', 5, 6] ; sinon null. */
function place_lire(mixed $s): ?array
{
    return is_string($s) && preg_match('/^\s*([a-z])[\s-]*(\d{1,3})\s*[-,.\/ ]\s*(\d{1,3})\s*$/i', $s, $m) ? [strtoupper($m[1]), (int) $m[2], (int) $m[3]] : null;
}

/** Nombre de rangées à cette colonne ; 0 si la colonne n'existe pas. */
function lieu_hauteur(array $casiers, int $colonne): int
{
    foreach ($casiers as [$cols, $rangs]) {
        if ($colonne <= $cols) {
            return $colonne > 0 ? $rangs : 0;
        }
        $colonne -= $cols;
    }
    return 0;
}

/** Tout ce que la page Plan affiche. */
function plan_etat(array $moi): array
{
    $foyer = foyer_de($moi['id']);
    return [
        'lieux'  => array_values(array_map(fn($l) => array_diff_key($l, ['id' => 1]), cave_lieux($foyer))),
        'places' => (object) cave_places($foyer),
        'vins'   => array_values(array_map(fn($v) => [
            'id' => $v['id'], 'titre' => vin_titre($v), 'cuvee' => $v['domaine'] !== '' ? $v['cuvee'] : '', 'app' => $v['appellation'], 'c' => $v['couleur'],
            'm' => $v['millesime'], 'stock' => $v['stock'], 'quand' => vin_quand($v),
            'mots' => implode(' ', [$v['region'], $v['pays'], $v['cepages'], $v['aromes'], $v['plats']]),
        ], array_filter(cave_vins($foyer, $moi['id']), fn($v) => $v['stock'] > 0))),
    ];
}

/* ------------------------------------------------------------------ */
/* Changer le plan (à appeler dans une transaction)                     */
/* ------------------------------------------------------------------ */

/** Un seul changement du plan à la fois par foyer. */
function plan_verrouiller(int $foyerId): void
{
    bdd()->prepare('SELECT id FROM ' . table('foyers') . ' WHERE id = ? FOR UPDATE')->execute([$foyerId]);
}

/** Retrouve une place dans les emplacements du foyer : [id de l'emplacement, rangée, colonne]. */
function place_trouver(array $lieux, mixed $s): array
{
    $p = place_lire($s);
    if (!$p) {
        throw new RuntimeException('Place non comprise : écris par exemple A5-6 (emplacement A, rangée 5, colonne 6).');
    }
    [$lettre, $rangee, $colonne] = $p;
    if (!isset($lieux[$lettre]) || $rangee < 1 || $rangee > lieu_hauteur($lieux[$lettre]['casiers'], $colonne)) {
        throw new RuntimeException("La place $lettre$rangee-$colonne n'existe pas sur le plan.");
    }
    return [$lieux[$lettre]['id'], $rangee, $colonne];
}

/** Range des bouteilles pas encore rangées d'un vin, une par place. */
function plan_poser(int $foyerId, int $vinId, array $places): void
{
    plan_verrouiller($foyerId);
    $stock = vin_stock_verrouille($vinId);
    $lieux = cave_lieux($foyerId);
    $prises = cave_places($foyerId);
    $places = array_values(array_unique(array_map(fn($p) => ($x = place_lire($p)) ? $x[0] . $x[1] . '-' . $x[2] : (is_string($p) ? $p : ''), $places)));
    $libres = $stock - count(array_keys($prises, $vinId, true));
    if (!$places || count($places) > $libres) {
        throw new RuntimeException($libres > 0 ? "Il reste $libres bouteille" . ($libres > 1 ? 's' : '') . ' à ranger pour ce vin.' : 'Toutes les bouteilles de ce vin sont déjà rangées.');
    }
    $ins = bdd()->prepare('INSERT INTO ' . table('vins_places') . ' (lieu_id, rangee, colonne, vin_id) VALUES (?, ?, ?, ?)');
    foreach ($places as $p) {
        $ou = place_trouver($lieux, $p);
        if (isset($prises[$p])) {
            throw new RuntimeException("La place $p est déjà prise.");
        }
        $ins->execute([...$ou, $vinId]);
    }
}

/** Les places libres en partant de celle-ci : la suite de la rangée, puis les rangées du dessous. */
function places_a_la_suite(int $foyerId, string $debut, int $nombre): array
{
    $lieux = cave_lieux($foyerId);
    place_trouver($lieux, $debut);
    [$lettre, $rangee, $colonne] = place_lire($debut);
    $casiers = $lieux[$lettre]['casiers'];
    $prises = cave_places($foyerId);
    if (isset($prises[$debut])) {
        throw new RuntimeException("La place $debut est déjà prise.");
    }
    $r = [];
    for (; $rangee <= max(array_column($casiers, 1)); $rangee++, $colonne = 1) {
        for (; $colonne <= array_sum(array_column($casiers, 0)); $colonne++) {
            if (count($r) === $nombre) {
                return $r;
            }
            if ($rangee <= lieu_hauteur($casiers, $colonne) && !isset($prises["$lettre$rangee-$colonne"])) {
                $r[] = "$lettre$rangee-$colonne";
            }
        }
    }
    if (count($r) < $nombre) {
        throw new RuntimeException('Il n\'y a que ' . count($r) . " places libres à partir de $debut.");
    }
    return $r;
}

/** Ôte du plan des bouteilles d'un vin : elles redeviennent « à ranger ». */
function plan_retirer(int $foyerId, int $vinId, array $places): void
{
    $lieux = cave_lieux($foyerId);
    $del = bdd()->prepare('DELETE FROM ' . table('vins_places') . ' WHERE lieu_id = ? AND rangee = ? AND colonne = ? AND vin_id = ?');
    foreach ($places as $p) {
        $del->execute([...place_trouver($lieux, $p), $vinId]);
        if (!$del->rowCount()) {
            throw new RuntimeException('Cette bouteille n\'est plus en ' . (is_string($p) ? $p : '') . '. Recharge la page.');
        }
    }
}

/** Déplace une bouteille. Si la place d'arrivée est prise, les deux bouteilles s'échangent. */
function plan_deplacer(int $foyerId, mixed $de, mixed $vers, int $vinId): void
{
    plan_verrouiller($foyerId);
    $lieux = cave_lieux($foyerId);
    $a = place_trouver($lieux, $de);
    $b = place_trouver($lieux, $vers);
    if ($a === $b) {
        return;
    }
    $lire = function (array $p): int {
        $st = bdd()->prepare('SELECT vin_id FROM ' . table('vins_places') . ' WHERE lieu_id = ? AND rangee = ? AND colonne = ?');
        $st->execute($p);
        return (int) $st->fetchColumn();
    };
    // Les fiches d'abord, comme pour une sortie de bouteille : personne ne s'attend mutuellement
    $ids = array_filter([$lire($a), $lire($b)]);
    sort($ids);
    foreach (array_unique($ids) as $id) {
        vin_stock_verrouille($id);
    }
    $st = bdd()->prepare('SELECT lieu_id, rangee, colonne, vin_id FROM ' . table('vins_places') . ' WHERE (lieu_id = ? AND rangee = ? AND colonne = ?) OR (lieu_id = ? AND rangee = ? AND colonne = ?) FOR UPDATE');
    $st->execute([...$a, ...$b]);
    $qui = [];
    foreach ($st->fetchAll() as $p) {
        $qui[implode('-', [(int) $p['lieu_id'], (int) $p['rangee'], (int) $p['colonne']])] = (int) $p['vin_id'];
    }
    $source = $qui[implode('-', $a)] ?? 0;
    $autre = $qui[implode('-', $b)] ?? 0;
    if ($source !== $vinId) {
        throw new RuntimeException('Cette bouteille a changé de place entre-temps. Regarde le plan à nouveau.');
    }
    $maj = bdd()->prepare('REPLACE INTO ' . table('vins_places') . ' (lieu_id, rangee, colonne, vin_id) VALUES (?, ?, ?, ?)');
    $maj->execute([...$b, $source]);
    if ($autre) {
        $maj->execute([...$a, $autre]);
    } else {
        bdd()->prepare('DELETE FROM ' . table('vins_places') . ' WHERE lieu_id = ? AND rangee = ? AND colonne = ?')->execute($a);
    }
}

/**
 * Libère les places des bouteilles qui sortent. $places : celles choisies, ou null si on ne sait pas lesquelles
 * (on libère alors les dernières du plan, seulement s'il le faut). $reste : bouteilles restantes après la sortie.
 */
function plan_sortir(int $foyerId, int $vinId, int $nombre, int $reste, ?array $places): void
{
    if ($places !== null) {
        if (count($places) > $nombre) {
            throw new RuntimeException('Il y a plus de places choisies que de bouteilles à sortir.');
        }
        plan_retirer($foyerId, $vinId, $places);
    }
    $la = array_keys(cave_places($foyerId, $vinId));
    if (count($la) <= $reste) {
        return;
    }
    if ($places !== null) {
        throw new RuntimeException('Indique quelle bouteille tu sors : ' . implode(', ', $la) . '.');
    }
    plan_retirer($foyerId, $vinId, array_slice($la, $reste));
}

/** Lit les casiers envoyés par la page : [[colonnes, rangées, casier d'avant ou null], …]. */
function casiers_lire(mixed $x): array
{
    if (!is_array($x) || !array_is_list($x) || !$x || count($x) > MM_MAX_CASIERS) {
        throw new RuntimeException('Un emplacement compte de 1 à ' . MM_MAX_CASIERS . ' casiers.');
    }
    return array_map(function ($k) {
        $c = filter_var($k[0] ?? null, FILTER_VALIDATE_INT);
        $r = filter_var($k[1] ?? null, FILTER_VALIDATE_INT);
        if (!$c || !$r || $c < 1 || $r < 1 || $c > MM_MAX_COTE || $r > MM_MAX_COTE) {
            throw new RuntimeException('Un casier compte de 1 à ' . MM_MAX_COTE . ' colonnes et rangées.');
        }
        return [$c, $r, is_int($k[2] ?? null) ? $k[2] : null];
    }, $x);
}

/** Crée un emplacement, avec la première lettre libre. Renvoie sa lettre. */
function lieu_creer(int $foyerId, string $nom, array $casiers): string
{
    plan_verrouiller($foyerId);
    $lieux = cave_lieux($foyerId);
    if (count($lieux) >= MM_MAX_LIEUX) {
        throw new RuntimeException('Un foyer garde ' . MM_MAX_LIEUX . ' emplacements au plus.');
    }
    $lettre = lettre_libre($lieux);
    bdd()->prepare('INSERT INTO ' . table('vins_lieux') . ' (foyer_id, lettre, nom, casiers, cree_le) VALUES (?, ?, ?, ?, ?)')
        ->execute([$foyerId, $lettre, $nom, json_encode(array_map(fn($k) => [$k[0], $k[1]], $casiers)), maintenant()]);
    return $lettre;
}

function lettre_libre(array $lieux): string
{
    return array_values(array_diff(range('A', 'Z'), array_keys($lieux)))[0];
}

/**
 * Change un emplacement. Les bouteilles suivent leur casier, même si ses colonnes changent de numéro.
 * $avant : les casiers que la page affichait. Renvoie le nombre de bouteilles qui n'ont plus de place.
 */
function lieu_modifier(int $foyerId, string $lettre, string $nom, array $casiers, mixed $avant): int
{
    plan_verrouiller($foyerId);
    $lieu = cave_lieux($foyerId)[$lettre] ?? null;
    if (!$lieu || $avant !== $lieu['casiers']) {
        throw new RuntimeException('Cet emplacement a changé entre-temps. Regarde le plan à nouveau.');
    }
    $tP = table('vins_places');
    // Les fiches d'abord, puis les places (même ordre que partout)
    bdd()->prepare('SELECT id FROM ' . table('vins') . " WHERE id IN (SELECT vin_id FROM $tP WHERE lieu_id = ?) ORDER BY id FOR UPDATE")->execute([$lieu['id']]);
    $st = bdd()->prepare("SELECT rangee, colonne, vin_id FROM $tP WHERE lieu_id = ? FOR UPDATE");
    $st->execute([$lieu['id']]);
    $bouteilles = $st->fetchAll();
    bdd()->prepare("DELETE FROM $tP WHERE lieu_id = ?")->execute([$lieu['id']]);

    $debuts = []; // casier d'avant => [première colonne - 1, colonnes, rangées] aujourd'hui
    $d = 0;
    foreach ($casiers as [$c, $r, $origine]) {
        if ($origine !== null) {
            $debuts[$origine] ??= [$d, $c, $r];
        }
        $d += $c;
    }
    $ins = bdd()->prepare("INSERT INTO $tP (lieu_id, rangee, colonne, vin_id) VALUES (?, ?, ?, ?)");
    $perdues = 0;
    foreach ($bouteilles as $b) {
        $col = (int) $b['colonne'];
        $k = 0;
        while (isset($lieu['casiers'][$k]) && $col > $lieu['casiers'][$k][0]) {
            $col -= $lieu['casiers'][$k++][0];
        }
        $n = $debuts[$k] ?? null;
        if ($n && $col <= $n[1] && (int) $b['rangee'] <= $n[2]) {
            $ins->execute([$lieu['id'], (int) $b['rangee'], $n[0] + $col, (int) $b['vin_id']]);
        } else {
            $perdues++;
        }
    }
    bdd()->prepare('UPDATE ' . table('vins_lieux') . ' SET nom = ?, casiers = ? WHERE id = ?')
        ->execute([$nom, json_encode(array_map(fn($k) => [$k[0], $k[1]], $casiers)), $lieu['id']]);
    return $perdues;
}

/** Supprime un emplacement : ses bouteilles restent dans la cave, « à ranger ». */
function lieu_supprimer(int $foyerId, string $lettre): void
{
    plan_verrouiller($foyerId);
    bdd()->prepare('DELETE FROM ' . table('vins_lieux') . ' WHERE foyer_id = ? AND lettre = ?')->execute([$foyerId, $lettre]);
}

/** Les emplacements de quelqu'un qui rejoint un foyer le suivent ; leur lettre change si elle est déjà prise. */
function plan_demenager(int $de, int $vers): void
{
    $la = cave_lieux($vers);
    foreach (cave_lieux($de) as $lettre => $l) {
        if (count($la) >= MM_MAX_LIEUX) {
            lieu_supprimer($de, $lettre);
            continue;
        }
        $lettre = isset($la[$lettre]) ? lettre_libre($la) : $lettre;
        bdd()->prepare('UPDATE ' . table('vins_lieux') . ' SET foyer_id = ?, lettre = ? WHERE id = ?')->execute([$vers, $lettre, $l['id']]);
        $la[$lettre] = $l;
    }
}
