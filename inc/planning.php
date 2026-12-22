<?php
/*
 * Planification des repas : un seul planning par foyer, que tous ses membres lisent et modifient.
 *
 * Un « repas » occupe une case (un jour et un moment) et contient un ou plusieurs « plats » :
 * une recette, ou un simple texte (« Restes », « Resto »).
 *
 * Même principe que les courses : le navigateur envoie des changements et reçoit l'état complet.
 * Chaque changement peut être rejoué sans dégât.
 */

declare(strict_types=1);

const MM_MOMENTS = ['matin', 'midi', 'gouter', 'soir'];
const MM_MAX_PLATS = 12;            // par repas
const MM_PLANNING_JOURS = 400;      // on planifie et on affiche jusqu'à 400 jours avant ou après aujourd'hui

/** Réglages du planning d'un foyer : moments affichés, nombre de personnes habituel. */
function planning_reglages(?string $json): array
{
    $r = json_decode((string) $json, true) ?: [];
    $moments = array_values(array_intersect(MM_MOMENTS, is_array($r['moments'] ?? null) ? $r['moments'] : []));
    return ['moments' => $moments ?: ['midi', 'soir'], 'pers' => min(99, max(1, (int) ($r['pers'] ?? 4)))];
}

/** Un jour « 2026-12-22 » valable et pas trop loin d'aujourd'hui. */
function planning_jour_ok(mixed $j): bool
{
    if (!is_string($j) || !preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $j, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return false;
    }
    return $j >= date('Y-m-d', strtotime('-' . MM_PLANNING_JOURS . ' days')) && $j <= date('Y-m-d', strtotime('+' . MM_PLANNING_JOURS . ' days'));
}

/** Tout ce qu'il faut pour afficher le planning. « version » change dès que quelque chose change. */
function planning_etat(array $moi): array
{
    $f = foyer_de($moi['id']);
    $st = bdd()->prepare('SELECT planning FROM ' . table('foyers') . ' WHERE id = ?');
    $st->execute([$f]);
    $reglages = planning_reglages($st->fetchColumn() ?: null);

    $entre = 'p.foyer_id = ? AND p.jour BETWEEN ? AND ?';
    $bornes = [$f, date('Y-m-d', strtotime('-' . MM_PLANNING_JOURS . ' days')), date('Y-m-d', strtotime('+' . MM_PLANNING_JOURS . ' days'))];
    $st = bdd()->prepare('SELECT p.uid, p.jour, p.moment, p.pers, p.note FROM ' . table('planning_repas') . " p WHERE $entre ORDER BY p.jour, p.uid");
    $st->execute($bornes);
    $repas = [];
    foreach ($st->fetchAll() as $x) {
        $repas[$x['uid']] = ['id' => $x['uid'], 'j' => $x['jour'], 'm' => $x['moment'], 'p' => (int) $x['pers'], 'n' => $x['note'], 'plats' => []];
    }

    $membres = foyer_membres($f);
    $duFoyer = array_column($membres, 'prenom', 'id');
    $st = bdd()->prepare('SELECT l.uid, l.repas_uid, l.recette_id, l.texte, l.envoye, r.titre, r.utilisateur_id, r.privee, a.prenom, a.partage,
            (SELECT f.fichier FROM ' . table('photos') . ' f WHERE f.recette_id = r.id ORDER BY f.principale DESC, f.ordre, f.id LIMIT 1) AS photo,
            (SELECT t.icone FROM ' . table('recettes_libelles') . ' rl JOIN ' . table('libelles') . ' t ON t.id = rl.libelle_id
               JOIN ' . table('groupes') . " g ON g.id = t.groupe_id AND g.code = 'type' WHERE rl.recette_id = r.id LIMIT 1) AS icone
        FROM " . table('planning_plats') . ' l JOIN ' . table('planning_repas') . ' p ON p.uid = l.repas_uid
        LEFT JOIN ' . table('recettes') . ' r ON r.id = l.recette_id LEFT JOIN ' . table('utilisateurs') . " a ON a.id = r.utilisateur_id
        WHERE $entre ORDER BY l.ordre, l.uid");
    $st->execute($bornes);
    $recettes = [];
    foreach ($st->fetchAll() as $x) {
        $rid = $x['recette_id'] === null ? null : (int) $x['recette_id'];
        if ($rid !== null) {
            // Une recette privée se lit si son auteur est du foyer (voir sql_au_planning)
            $reservee = $x['privee'] || !$x['partage'];
            if ($reservee && !isset($duFoyer[(int) $x['utilisateur_id']])) {
                $rid = null;
            } else {
                $recettes[$rid] = planning_vignette($x['titre'], $x['prenom'], $x['photo'], $x['icone'])
                    + ['privee' => (bool) $reservee];
            }
        }
        if (isset($repas[$x['repas_uid']])) {
            $repas[$x['repas_uid']]['plats'][] = ['id' => $x['uid'], 'r' => $rid, 't' => $rid === null ? $x['texte'] : $x['titre'], 'e' => (bool) $x['envoye']];
        }
    }

    $etat = [
        'foyer'    => array_map(fn($m) => ['prenom' => $m['prenom'], 'moi' => $m['id'] === $moi['id']], $membres),
        'reglages' => $reglages,
        'repas'    => array_values(array_filter($repas, fn($r) => $r['plats'])),
        'recettes' => (object) $recettes,
    ];
    return $etat + ['version' => md5(json_encode($etat)), 'quand' => (int) (microtime(true) * 1000)];
}

function planning_vignette(string $titre, string $auteur, ?string $photo, ?string $icone): array
{
    $type = ['icone' => $icone];
    return ['t' => $titre, 'a' => $auteur, 'photo' => (bool) $photo, 'img' => $photo ? photo_url($photo, true) : icone_plat($type), 'fond' => fond_plat($type)];
}

/** Les recettes qu'on peut mettre au planning, avec ce qu'il faut pour chercher et proposer des idées. */
function planning_recettes(array $moi): array
{
    $f = foyer_de($moi['id']);
    $types = [];
    foreach (groupes_libelles() as $g) {
        if ($g['code'] === 'type') {
            $types = array_column($g['libelles'], null, 'id');
        }
    }
    // Moyenne des notes du foyer, et dernière fois que quelqu'un du foyer a fait la recette
    $duFoyer = ' JOIN ' . table('foyers_membres') . ' m ON m.utilisateur_id = x.utilisateur_id AND m.foyer_id = ? GROUP BY x.recette_id';
    $st = bdd()->prepare('SELECT x.recette_id, AVG(x.note) FROM ' . table('notes') . ' x' . $duFoyer);
    $st->execute([$f]);
    $notes = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    $st = bdd()->prepare('SELECT x.recette_id, MAX(x.le) FROM ' . table('cuisinees') . ' x' . $duFoyer);
    $st->execute([$f]);
    $faites = $st->fetchAll(PDO::FETCH_KEY_PAIR);

    $res = [];
    foreach (recettes_liste($moi) as $r) {
        $type = null;
        foreach ($r['libelles'] as $l) {
            $type = $types[$l] ?? $type;
        }
        $note = $r['note'] ?? (isset($notes[$r['id']]) ? (float) $notes[$r['id']] : null);
        $res[] = ['id' => $r['id'], 'type' => $type['id'] ?? null, 'icone' => $type['icone'] ?? '', 'ingr' => implode(' ', $r['ingr']),
            'note' => $note === null ? null : (int) round($note), 'faite' => $faites[$r['id']] ?? null]
            + planning_vignette($r['titre'], $r['auteur'], $r['photo'], $type['icone'] ?? null);
    }
    return ['recettes' => $res, 'types' => array_values(array_map(
        fn($t) => ['id' => $t['id'], 'nom' => $t['nom'], 'img' => icone_plat($t)],
        array_filter($types, fn($t) => in_array($t['id'], array_column($res, 'type'), true))
    ))];
}

/* ------------------------------------------------------------------ */
/* Changements                                                         */
/* ------------------------------------------------------------------ */

/** Applique des changements dans l'ordre ; ceux qui ne sont pas valables ou visent un autre foyer sont ignorés. */
function planning_appliquer(array $changements, array $moi): void
{
    $f = foyer_de($moi['id']);
    en_transaction(function () use ($changements, $moi, $f): void {
        // Un seul changement à la fois par foyer : deux personnes ne peuvent pas remplir la même case en double
        bdd()->prepare('SELECT id FROM ' . table('foyers') . ' WHERE id = ? FOR UPDATE')->execute([$f]);
        foreach ($changements as $c) {
            if (is_array($c)) {
                planning_changement($c, $moi, $f);
            }
        }
    });
}

function planning_changement(array $c, array $moi, int $f): void
{
    $tR = table('planning_repas');
    $tP = table('planning_plats');
    $texte = fn(string $k, int $max): string => is_scalar($c[$k] ?? null) ? mb_substr(trim((string) $c[$k]), 0, $max) : '';
    $pers = fn(mixed $p): int => min(99, max(1, (int) $p));
    $ids = array_values(array_filter(is_array($c['ids'] ?? null) ? $c['ids'] : [], 'uid_ok'));
    $marques = implode(',', array_fill(0, count($ids), '?'));
    $id = uid_ok($c['id'] ?? null) ? $c['id'] : '';
    $case = planning_jour_ok($c['j'] ?? null) && in_array($c['m'] ?? '', MM_MOMENTS, true);
    $occupant = function (string $jour, string $moment) use ($tR, $f): string {
        $st = bdd()->prepare("SELECT uid FROM $tR WHERE foyer_id = ? AND jour = ? AND moment = ? LIMIT 1");
        $st->execute([$f, $jour, $moment]);
        return (string) $st->fetchColumn();
    };

    switch ($c['quoi'] ?? '') {
        case 'plat-ajouter': // id (plat), rid (repas à créer si la case est vide), j, m, p, n, r (recette) ou t (texte), e
            $rid = (int) ($c['r'] ?? 0) ?: null;
            $t = $texte('t', 190);
            if ($rid !== null) {
                $titre = planning_titre_permis($rid, $moi, $f);
                if ($titre === null) {
                    $rid = null; // recette supprimée, ou qu'on n'a pas le droit de lire : il reste son nom
                } else {
                    $t = mb_substr($titre, 0, 190);
                }
            }
            if (!$id || !$case || $t === '' || !uid_ok($c['rid'] ?? null)) {
                return;
            }
            $deja = bdd()->prepare("SELECT COUNT(*) FROM $tP WHERE uid = ?");
            $deja->execute([$id]);
            if ((int) $deja->fetchColumn()) {
                return; // changement déjà reçu
            }
            $repas = $occupant($c['j'], $c['m']);
            if ($repas === '') {
                $repas = $c['rid'];
                // Le numéro peut déjà servir ailleurs (repas déplacé entre-temps) : on en prend alors un autre
                $pris = bdd()->prepare("SELECT COUNT(*) FROM $tR WHERE uid = ?");
                $pris->execute([$repas]);
                if ((int) $pris->fetchColumn()) {
                    $repas = uid_nouveau();
                }
                bdd()->prepare("INSERT INTO $tR (uid, foyer_id, jour, moment, pers, note) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$repas, $f, $c['j'], $c['m'], $pers($c['p'] ?? 4), $texte('n', 200)]);
            }
            $st = bdd()->prepare("SELECT COUNT(*) AS nb, COALESCE(MAX(ordre), 0) AS dernier FROM $tP WHERE repas_uid = ?");
            $st->execute([$repas]);
            $x = $st->fetch();
            if ((int) $x['nb'] < MM_MAX_PLATS) {
                bdd()->prepare("INSERT INTO $tP (uid, repas_uid, ordre, recette_id, texte, envoye, auteur_id) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$id, $repas, (int) $x['dernier'] + 1, $rid, $t, empty($c['e']) ? 0 : 1, $moi['id']]);
            }
            return;

        case 'plats-enlever': // ids ; une case sans plat redevient libre
            if ($ids) {
                bdd()->prepare("DELETE l FROM $tP l JOIN $tR p ON p.uid = l.repas_uid WHERE l.uid IN ($marques) AND p.foyer_id = ?")->execute([...$ids, $f]);
                bdd()->prepare("DELETE FROM $tR WHERE foyer_id = ? AND NOT EXISTS (SELECT 1 FROM $tP l WHERE l.repas_uid = $tR.uid)")->execute([$f]);
            }
            return;

        case 'repas': // id, p et/ou n
            if (isset($c['p'])) {
                bdd()->prepare("UPDATE $tR SET pers = ? WHERE uid = ? AND foyer_id = ?")->execute([$pers($c['p']), $id, $f]);
            }
            if (isset($c['n'])) {
                bdd()->prepare("UPDATE $tR SET note = ? WHERE uid = ? AND foyer_id = ?")->execute([$texte('n', 200), $id, $f]);
            }
            return;

        case 'deplacer': // id, j, m ; si la case est prise, les deux repas sont échangés
            $st = bdd()->prepare("SELECT jour, moment FROM $tR WHERE uid = ? AND foyer_id = ?");
            $st->execute([$id, $f]);
            $depart = $st->fetch();
            if (!$depart || !$case || ($depart['jour'] === $c['j'] && $depart['moment'] === $c['m'])) {
                return;
            }
            $autre = $occupant($c['j'], $c['m']);
            $poser = bdd()->prepare("UPDATE $tR SET jour = ?, moment = ? WHERE uid = ?");
            $poser->execute([$c['j'], $c['m'], $id]);
            if ($autre !== '') {
                $poser->execute([$depart['jour'], $depart['moment'], $autre]);
            }
            return;

        case 'envoye': // ids (plats), e : ingrédients dans les courses ou non
            if ($ids) {
                bdd()->prepare("UPDATE $tP l JOIN $tR p ON p.uid = l.repas_uid SET l.envoye = ? WHERE l.uid IN ($marques) AND p.foyer_id = ?")
                    ->execute([empty($c['e']) ? 0 : 1, ...$ids, $f]);
            }
            return;

        case 'reglages': // moments et/ou pers
            $st = bdd()->prepare('SELECT planning FROM ' . table('foyers') . ' WHERE id = ?');
            $st->execute([$f]);
            $r = planning_reglages(json_encode(array_intersect_key($c, ['moments' => 1, 'pers' => 1]) + planning_reglages($st->fetchColumn() ?: null)));
            bdd()->prepare('UPDATE ' . table('foyers') . ' SET planning = ? WHERE id = ?')->execute([json_encode($r), $f]);
            return;
    }
}

/** Titre d'une recette que ce membre peut mettre au planning : visible par lui, ou déjà au planning du foyer. Null sinon. */
function planning_titre_permis(int $recetteId, array $moi, int $foyerId): ?string
{
    $st = bdd()->prepare('SELECT r.titre FROM ' . table('recettes') . ' r JOIN ' . table('utilisateurs') . ' a ON a.id = r.utilisateur_id
        WHERE r.id = ? AND (' . sql_visible($moi) . ' OR ' . sql_au_planning($moi) . ')');
    $st->execute([$recetteId]);
    $t = $st->fetchColumn();
    return $t === false ? null : (string) $t;
}

/**
 * Quelqu'un rejoint un foyer : ses repas prévus le suivent. Case déjà prise : ses plats s'y ajoutent.
 * Ses recettes réservées (privées ou non partagées) n'y gardent que leur nom : c'est à lui de choisir
 * de les ouvrir au foyer, en les remettant au planning. À appeler dans la transaction de foyer_ajouter().
 */
function planning_demenager(int $de, int $vers): void
{
    $tR = table('planning_repas');
    $tP = table('planning_plats');
    bdd()->prepare("UPDATE $tP l JOIN $tR p ON p.uid = l.repas_uid JOIN " . table('recettes') . ' r ON r.id = l.recette_id
        JOIN ' . table('utilisateurs') . ' a ON a.id = r.utilisateur_id SET l.recette_id = NULL
        WHERE p.foyer_id = ? AND (r.privee = 1 OR a.partage = 0)')->execute([$de]);
    bdd()->prepare("UPDATE $tP l JOIN $tR p ON p.uid = l.repas_uid JOIN $tR q ON q.foyer_id = ? AND q.jour = p.jour AND q.moment = p.moment
        SET l.repas_uid = q.uid, l.ordre = l.ordre + 100 WHERE p.foyer_id = ?")->execute([$vers, $de]);
    bdd()->prepare("DELETE p FROM $tR p LEFT JOIN $tP l ON l.repas_uid = p.uid WHERE p.foyer_id = ? AND l.uid IS NULL")->execute([$de]);
    bdd()->prepare("UPDATE $tR SET foyer_id = ? WHERE foyer_id = ?")->execute([$vers, $de]);
}
