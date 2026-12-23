<?php
/*
 * Contacts de la cave : vignerons, cavistes, magasins… chez qui le foyer achète son vin.
 *
 * Un contact se crée tout seul dès qu'un nom est écrit dans « Acheté chez ». L'achat garde aussi ce nom
 * (colonne vendeur) : il reste lisible si le contact est supprimé, et retrouve son contact s'il est recréé.
 * Deux noms qui ne diffèrent que par les accents ou les majuscules sont le même contact (index unique de la table).
 */

declare(strict_types=1);

// Type => nom, icône (assets/icones/couleur), fond. Un contact peut aussi n'avoir aucun type ('').
const MM_TYPES_CONTACT = [
    'vigneron'    => ['nom' => 'Vigneron',    'icone' => 'raisin',     'fond' => '#efe3f6'],
    'caviste'     => ['nom' => 'Caviste',     'icone' => 'verre-vin',  'fond' => '#f7dfe3'],
    'magasin'     => ['nom' => 'Magasin',     'icone' => 'magasin',    'fond' => '#e1eefb'],
    'salon'       => ['nom' => 'Salon',       'icone' => 'chapiteau',  'fond' => '#fff0c9'],
    'particulier' => ['nom' => 'Particulier', 'icone' => 'personne',   'fond' => '#e3f6ec'],
];
const MM_CONTACT_SANS_TYPE = ['nom' => '', 'icone' => 'etiquette', 'fond' => '#f6ece6'];

// Coordonnées : colonne => nom, longueur maximale, type du champ
const MM_CHAMPS_CONTACT = [
    'personne' => ['Personne à qui parler', 120, 'text'],
    'tel'      => ['Téléphone', 40, 'tel'],
    'mail'     => ['Mail', 190, 'email'],
    'site'     => ['Site', 250, 'text'],
    'ville'    => ['Code postal et ville', 80, 'text'],
    'adresse'  => ['Adresse', 250, 'text'],
];
const MM_MAX_NOTES_CONTACT = 4000;

/* ------------------------------------------------------------------ */
/* Lire                                                                */
/* ------------------------------------------------------------------ */

/** Les contacts d'un foyer, dernier achat en premier : fiche, 'nb' de bouteilles achetées, 'dernier' jour d'achat. */
function cave_contacts(int $foyerId): array
{
    $st = bdd()->prepare('SELECT c.*, COALESCE(SUM(m.nombre), 0) AS nb, MAX(m.jour) AS dernier FROM ' . table('vins_contacts') . ' c
        LEFT JOIN ' . table('vins_mouvements') . ' m ON m.contact_id = c.id AND m.sens = \'entree\'
        WHERE c.foyer_id = ? GROUP BY c.id ORDER BY dernier IS NULL, dernier DESC, c.nom');
    $st->execute([$foyerId]);
    return array_map(fn($c) => ['id' => (int) $c['id'], 'foyer_id' => (int) $c['foyer_id'], 'nb' => (int) $c['nb']] + $c, $st->fetchAll());
}

/** Un contact du foyer, ou null. */
function contact_charger(int $id, int $foyerId): ?array
{
    $st = bdd()->prepare('SELECT * FROM ' . table('vins_contacts') . ' WHERE id = ? AND foyer_id = ?');
    $st->execute([$id, $foyerId]);
    $c = $st->fetch();
    return $c ? ['id' => (int) $c['id'], 'foyer_id' => (int) $c['foyer_id']] + $c : null;
}

/** Les noms des contacts, du dernier achat au plus ancien (suggestions pendant la saisie). */
function cave_vendeurs(int $foyerId): array
{
    return array_column(cave_contacts($foyerId), 'nom');
}

/**
 * Achats d'un foyer chez ses contacts, du plus récent au plus ancien : vin, nombre, prix, jour, stock restant du vin.
 * 'ailleurs' : vrai si ce vin a aussi été acheté chez quelqu'un d'autre. $contactId : un seul contact.
 */
function contact_achats(int $foyerId, ?int $contactId = null): array
{
    $t = table('vins_mouvements');
    $st = bdd()->prepare('SELECT x.contact_id, x.nombre, x.prix, x.jour, v.id AS vin_id, v.domaine, v.cuvee, v.appellation, v.millesime, v.contenance, v.couleur, '
        . sql_stock() . " AS stock, EXISTS(SELECT 1 FROM $t a WHERE a.vin_id = v.id AND a.sens = 'entree' AND NOT (a.contact_id <=> x.contact_id)) AS ailleurs
        FROM $t x JOIN " . table('vins') . " v ON v.id = x.vin_id
        WHERE v.foyer_id = ? AND x.sens = 'entree' AND " . ($contactId === null ? 'x.contact_id IS NOT NULL' : 'x.contact_id = ?') . ' ORDER BY x.jour DESC, x.id DESC');
    $st->execute($contactId === null ? [$foyerId] : [$foyerId, $contactId]);
    return array_map(fn($a) => ['contact_id' => (int) $a['contact_id'], 'vin_id' => (int) $a['vin_id'], 'nombre' => (int) $a['nombre'], 'stock' => (int) $a['stock'],
        'prix' => $a['prix'] === null ? null : (float) $a['prix'], 'contenance' => (float) $a['contenance'], 'ailleurs' => (bool) $a['ailleurs']] + $a, $st->fetchAll());
}

/** Bouteilles, total dépensé et prix moyen d'une liste d'achats (total et moyenne : null si aucun prix n'est connu). */
function achats_bilan(array $achats): array
{
    $payes = array_filter($achats, fn($a) => $a['prix'] !== null);
    $nb = array_sum(array_column($payes, 'nombre'));
    $total = array_sum(array_map(fn($a) => $a['nombre'] * $a['prix'], $payes));
    return ['nb' => array_sum(array_column($achats, 'nombre')), 'total' => $payes ? $total : null, 'moyen' => $nb ? $total / $nb : null];
}

/** Type probable d'après le nom : « Salon des vignerons » => salon. '' si rien ne l'indique. */
function contact_type_probable(string $nom): string
{
    $n = sans_accents($nom);
    foreach ([
        'salon'    => 'salons?|foire',
        'magasin'  => 'magasin|supermarche|hypermarche|super u|hyper u|leclerc|carrefour|auchan|lidl|aldi|intermarche|casino|monoprix|franprix|cora|costco|grand frais',
        'vigneron' => 'domaine|chateau|clos|mas|vignobles?|vigneronn?e?s?|champagne|earl|gaec|scea',
        'caviste'  => 'caves?|cavistes?|cellier|vinotheque|nicolas|cavavin',
    ] as $type => $mots) {
        if (preg_match("/\b($mots)\b/", $n)) {
            return $type;
        }
    }
    return '';
}

/** Mots qui distinguent un vendeur d'un autre : « Caviste du Marché » et « Cave du marché » => « marche ». */
function contact_mots(string $nom): string
{
    $mots = preg_split('/[^a-z0-9]+/', sans_accents($nom), -1, PREG_SPLIT_NO_EMPTY);
    $utiles = array_diff($mots, ['le', 'la', 'les', 'l', 'un', 'une', 'du', 'de', 'des', 'd', 'a', 'au', 'aux', 'et', 'chez', 'en',
        'cave', 'caves', 'caviste', 'cavistes', 'vin', 'vins', 'domaine', 'chateau', 'maison', 'magasin', 'm', 'mme', 'monsieur', 'madame', 'sarl', 'earl', 'gaec', 'scea']);
    $utiles = $utiles ?: $mots;
    sort($utiles);
    return implode(' ', $utiles);
}

/** Deux contacts qui se ressemblent et que personne n'a dits différents, ou null. $contacts : cave_contacts(). */
function contacts_semblables(int $foyerId, array $contacts): ?array
{
    $st = bdd()->prepare('SELECT d.contact_a, d.contact_b FROM ' . table('vins_contacts_differents') . ' d JOIN ' . table('vins_contacts') . ' c ON c.id = d.contact_a WHERE c.foyer_id = ?');
    $st->execute([$foyerId]);
    $differents = [];
    foreach ($st->fetchAll() as $d) {
        $differents[$d['contact_a'] . '-' . $d['contact_b']] = true;
    }
    $mots = array_map(fn($c) => contact_mots($c['nom']), $contacts);
    foreach ($contacts as $i => $a) {
        foreach (array_slice($contacts, $i + 1, null, true) as $j => $b) {
            // Une faute de frappe est tolérée dans les noms assez longs
            $pareil = $mots[$i] !== '' && ($mots[$i] === $mots[$j] || (min(strlen($mots[$i]), strlen($mots[$j])) >= 6 && !preg_match('/\d/', $mots[$i] . $mots[$j]) && levenshtein($mots[$i], $mots[$j]) <= 1));
            if ($pareil && !isset($differents[min($a['id'], $b['id']) . '-' . max($a['id'], $b['id'])])) {
                return [$a, $b];
            }
        }
    }
    return null;
}

/** Nom écrit dans « Acheté chez », sans espaces en trop. */
function vendeur_lire(string $nom): string
{
    return mb_substr(trim(preg_replace('/\s+/u', ' ', $nom) ?? ''), 0, 120);
}

/** Adresse web complète d'un site : « domaine.fr » => « https://domaine.fr ». */
function site_url(string $site): string
{
    return $site === '' || preg_match('#^https?://#i', $site) ? $site : 'https://' . $site;
}

/* ------------------------------------------------------------------ */
/* Changer                                                             */
/* ------------------------------------------------------------------ */

/**
 * Le contact qui porte ce nom ; il est créé s'il n'existe pas. À appeler dans une transaction.
 * Un contact créé retrouve les achats qui portaient déjà ce nom.
 */
function contact_nomme(int $foyerId, string $nom): int
{
    $t = table('vins_contacts');
    $st = bdd()->prepare("SELECT id FROM $t WHERE foyer_id = ? AND nom = ?");
    $st->execute([$foyerId, $nom]);
    if ($id = (int) $st->fetchColumn()) {
        return $id;
    }
    $st = bdd()->prepare('SELECT 1 FROM ' . table('vins') . ' WHERE foyer_id = ? AND domaine = ? LIMIT 1');
    $st->execute([$foyerId, $nom]);
    $type = $st->fetchColumn() ? 'vigneron' : contact_type_probable($nom);
    // Deux membres écrivent le même nouveau nom en même temps : le second reçoit le contact du premier
    bdd()->prepare("INSERT INTO $t (foyer_id, nom, type, cree_le, modifie_le) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)")
        ->execute([$foyerId, $nom, $type, maintenant(), maintenant()]);
    $id = (int) bdd()->lastInsertId();
    contact_retrouver_achats($foyerId, $id, $nom);
    return $id;
}

/** Relie au contact les achats sans contact qui portent son nom. */
function contact_retrouver_achats(int $foyerId, int $id, string $nom): void
{
    bdd()->prepare('UPDATE ' . table('vins_mouvements') . ' m JOIN ' . table('vins') . ' v ON v.id = m.vin_id SET m.contact_id = ?
        WHERE v.foyer_id = ? AND m.sens = \'entree\' AND m.contact_id IS NULL AND m.vendeur = ?')->execute([$id, $foyerId, $nom]);
}

/** Lit des coordonnées ; seules celles qui sont données sont renvoyées. Lève une RuntimeException si l'une n'est pas valable. */
function contact_lire(array $d): array
{
    $r = [];
    foreach (MM_CHAMPS_CONTACT + ['nom' => ['Nom', 120], 'notes' => ['Notes', MM_MAX_NOTES_CONTACT]] as $k => [$libelle, $max]) {
        if (!isset($d[$k])) {
            continue;
        }
        if (!is_string($d[$k])) {
            throw new RuntimeException("« $libelle » doit être un texte.");
        }
        $r[$k] = $k === 'notes' ? trim(str_replace("\r\n", "\n", $d[$k])) : trim(preg_replace('/\s+/u', ' ', $d[$k]) ?? '');
        if (mb_strlen($r[$k]) > $max) {
            throw new RuntimeException("« $libelle » est trop long ($max caractères au plus).");
        }
    }
    if (isset($d['type'])) {
        if ($d['type'] !== '' && !(is_string($d['type']) && isset(MM_TYPES_CONTACT[$d['type']]))) {
            throw new RuntimeException('Type de contact inconnu.');
        }
        $r['type'] = $d['type'];
    }
    if (($r['mail'] ?? '') !== '' && !filter_var($r['mail'], FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE)) {
        throw new RuntimeException('Le mail n\'est pas compris : écris par exemple contact@domaine.fr.');
    }
    if (($r['tel'] ?? '') !== '' && !preg_match('/^[0-9+(). \/-]*\d[0-9+(). \/-]*$/', $r['tel'])) {
        throw new RuntimeException('Le téléphone ne doit contenir que des chiffres, par exemple 04 90 12 34 56.');
    }
    if (($r['site'] ?? '') !== '' && !preg_match('#^(https?://)?[^\s/:@?]+\.[^\s/:@?]+(:\d+)?([/?]\S*)?$#iu', $r['site'])) {
        throw new RuntimeException('Le site n\'est pas compris : écris par exemple domaine.fr.');
    }
    return $r;
}

/** Crée ou modifie un contact. $id : 0 pour un nouveau. Renvoie son numéro. À appeler dans une transaction. */
function contact_enregistrer(int $foyerId, int $id, array $d): int
{
    $t = table('vins_contacts');
    $cols = contact_lire($d);
    if (($cols['nom'] ?? '') === '') {
        throw new RuntimeException('Écris au moins le nom.');
    }
    if ($id && !contact_charger($id, $foyerId)) {
        throw new RuntimeException('Ce contact n\'existe plus. Recharge la page.');
    }
    $st = bdd()->prepare("SELECT id FROM $t WHERE foyer_id = ? AND nom = ? AND id <> ? FOR UPDATE");
    $st->execute([$foyerId, $cols['nom'], $id]);
    if ($st->fetchColumn()) {
        throw new RuntimeException('Un autre contact porte déjà ce nom.' . ($id ? ' Tu peux les réunir.' : ''));
    }
    $cols['modifie_le'] = maintenant();
    if ($id) {
        bdd()->prepare("UPDATE $t SET " . implode(', ', array_map(fn($c) => "$c = ?", array_keys($cols))) . ' WHERE id = ?')->execute([...array_values($cols), $id]);
        return $id;
    }
    $cols += ['foyer_id' => $foyerId, 'cree_le' => maintenant()];
    bdd()->prepare("INSERT INTO $t (" . implode(', ', array_keys($cols)) . ') VALUES (?' . str_repeat(', ?', count($cols) - 1) . ')')->execute(array_values($cols));
    $id = (int) bdd()->lastInsertId();
    contact_retrouver_achats($foyerId, $id, $cols['nom']);
    return $id;
}

/** Remplit les coordonnées encore vides, sans toucher aux autres. Renvoie les colonnes remplies. */
function contact_completer(int $foyerId, int $id, array $d): array
{
    $c = contact_charger($id, $foyerId);
    $cols = array_filter(contact_lire(array_diff_key($d, ['nom' => 1, 'notes' => 1])), fn($x, $k) => $x !== '' && $c[$k] === '', ARRAY_FILTER_USE_BOTH);
    if ($cols) {
        bdd()->prepare('UPDATE ' . table('vins_contacts') . ' SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($cols))) . ', modifie_le = ? WHERE id = ?')
            ->execute([...array_values($cols), maintenant(), $id]);
    }
    return array_keys($cols);
}

/** Supprime un contact. Les vins et leurs achats restent, avec son nom. À appeler dans une transaction. */
function contact_supprimer(int $foyerId, int $id): void
{
    $c = contact_charger($id, $foyerId);
    if ($c) {
        bdd()->prepare('UPDATE ' . table('vins_mouvements') . ' SET vendeur = ? WHERE contact_id = ?')->execute([$c['nom'], $id]);
        bdd()->prepare('DELETE FROM ' . table('vins_contacts') . ' WHERE id = ?')->execute([$id]);
    }
}

/**
 * Réunit deux contacts : $garde reçoit les achats de $autre et les coordonnées qui lui manquaient, puis $autre disparaît.
 * Une coordonnée différente chez l'autre est gardée dans les notes. À appeler dans une transaction.
 */
function contact_reunir(int $foyerId, int $garde, int $autre, ?string $nomAutre = null): void
{
    $t = table('vins_contacts');
    $st = bdd()->prepare("SELECT * FROM $t WHERE foyer_id = ? AND id IN (?, ?) ORDER BY id FOR UPDATE");
    $st->execute([$foyerId, $garde, $autre]);
    $deux = array_column($st->fetchAll(), null, 'id');
    if ($garde === $autre || count($deux) !== 2) {
        throw new RuntimeException('L\'un des deux contacts n\'existe plus. Recharge la page.');
    }
    [$g, $a] = [$deux[$garde], $deux[$autre]];
    $cols = $g['type'] === '' ? ['type' => $a['type']] : [];
    $notes = array_filter([$g['notes'], $a['notes'] === $g['notes'] ? '' : $a['notes']]);
    foreach (MM_CHAMPS_CONTACT as $k => [$libelle]) {
        if ($g[$k] === '') {
            $cols[$k] = $a[$k];
        } elseif ($a[$k] !== '' && sans_accents($a[$k]) !== sans_accents($g[$k])) {
            $notes[] = "$libelle (" . ($nomAutre ?? $a['nom']) . ") : {$a[$k]}";
        }
    }
    $cols['notes'] = implode("\n", $notes);
    if (mb_strlen($cols['notes']) > MM_MAX_NOTES_CONTACT) {
        throw new RuntimeException('Les notes des deux contacts sont trop longues pour être réunies : raccourcis-les d\'abord.');
    }
    $cols['modifie_le'] = maintenant();
    bdd()->prepare("UPDATE $t SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($cols))) . ' WHERE id = ?')->execute([...array_values($cols), $garde]);
    bdd()->prepare('UPDATE ' . table('vins_mouvements') . ' SET contact_id = ?, vendeur = ? WHERE contact_id = ?')->execute([$garde, $g['nom'], $autre]);
    bdd()->prepare("DELETE FROM $t WHERE id = ?")->execute([$autre]);
}

/** Note que deux contacts qui se ressemblent sont bien différents : on ne le demande plus. */
function contacts_differents(int $foyerId, int $a, int $b): void
{
    if ($a !== $b && contact_charger($a, $foyerId) && contact_charger($b, $foyerId)) {
        bdd()->prepare('INSERT IGNORE INTO ' . table('vins_contacts_differents') . ' (contact_a, contact_b) VALUES (?, ?)')->execute([min($a, $b), max($a, $b)]);
    }
}

/** Quelqu'un rejoint un foyer : ses contacts le suivent ; ceux qui portent un nom déjà connu sont réunis. Voir cave_demenager(). */
function contacts_demenager(int $de, int $vers): void
{
    $t = table('vins_contacts');
    foreach (cave_contacts($de) as $c) {
        $st = bdd()->prepare("SELECT id FROM $t WHERE foyer_id = ? AND nom = ?");
        $st->execute([$vers, $c['nom']]);
        $la = (int) $st->fetchColumn();
        if ($la) { // le temps de les réunir, il change de nom pour ne pas gêner l'index unique
            bdd()->prepare("UPDATE $t SET foyer_id = ?, nom = ? WHERE id = ?")->execute([$vers, 'à réunir ' . $c['id'], $c['id']]);
            contact_reunir($vers, $la, $c['id'], $c['nom']);
        } else {
            bdd()->prepare("UPDATE $t SET foyer_id = ? WHERE id = ?")->execute([$vers, $c['id']]);
        }
    }
}

/* ------------------------------------------------------------------ */
/* Affichage                                                           */
/* ------------------------------------------------------------------ */

/** Onglets de la cave : Vins, Plan, Contacts. $ici : la page ouverte. */
function onglets_cave(string $ici): string
{
    $r = '';
    foreach (['cave.php' => 'Vins', 'cave-plan.php' => 'Plan', 'contacts.php' => 'Contacts', 'cave-carte.php' => 'Carte', 'cave-stats.php' => 'Stats'] as $page => $nom) {
        $r .= '<a href="' . $page . '"' . ($page === $ici ? ' aria-current="page"' : '') . '>' . $nom . '</a>';
    }
    return '<nav class="onglets" aria-label="Cave">' . $r . '</nav>';
}

/** Pop-up « Modifier le contact » et « Réunir deux contacts », communs à la liste et à la fiche (assets/js/contacts.js). */
function fenetres_contact(): string
{
    ob_start(); ?>
<!-- Pop-up Contact -->
<div class="voile" id="contact" hidden>
  <form class="fenetre" role="dialog" aria-modal="true" aria-labelledby="contact-titre" id="form-contact">
    <div class="fenetre__tete"><h2 id="contact-titre"></h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="fenetre__corps fenetre__corps--options">
      <label class="champ"><span>Nom</span><input type="text" name="nom" maxlength="120" autocomplete="off" placeholder="Domaine, caviste, magasin…"></label>
      <div class="contact__type"><strong id="contact-type">C'est un…</strong><div class="bulles" id="types" role="group" aria-labelledby="contact-type"></div></div>
      <div class="rangee rangee--deux contact__champs">
        <?php foreach (MM_CHAMPS_CONTACT as $k => [$nom, $max, $type]): ?>
          <label class="champ<?= $k === 'adresse' ? ' contact__adresse' : '' ?>"><span><?= e($nom) ?></span><input type="<?= $type ?>" name="<?= $k ?>" maxlength="<?= $max ?>" autocomplete="off"></label>
        <?php endforeach; ?>
      </div>
      <label class="champ"><span>Notes</span><textarea class="court" name="notes" rows="3" maxlength="<?= MM_MAX_NOTES_CONTACT ?>" placeholder="Fermé le lundi, 5 % dès 12 bouteilles…"></textarea></label>
      <div class="contact__plus" id="contact-plus" hidden>
        <button type="button" class="mini" id="reunir-avec">Réunir avec un autre contact</button>
        <details class="plan-supprimer">
          <summary class="lien-bouton lien-bouton--rouge">Supprimer ce contact</summary>
          <p class="petit">Les vins et leurs achats sont gardés. Ses coordonnées et ses notes sont perdues.</p>
          <button type="button" class="mini mini--danger" id="contact-oter"><img src="assets/icones/couleur/poubelle.svg" alt="" width="20" height="20"> Oui, supprimer</button>
        </details>
      </div>
      <p class="encadre encadre--erreur" role="alert" data-erreur hidden></p>
    </div>
    <div class="fenetre__pied"><button type="submit" class="gros-bouton gros-bouton--large">Enregistrer</button></div>
  </form>
</div>

<!-- Pop-up Réunir deux contacts -->
<div class="voile" id="reunir" hidden>
  <form class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="reunir-titre" id="form-reunir">
    <div class="fenetre__tete"><h2 id="reunir-titre">Réunir deux contacts</h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="fenetre__corps fenetre__corps--options">
      <div id="reunir-choix"><p class="fenetre__rappel" id="reunir-question"></p><div class="bulles" id="reunir-autres"></div></div>
      <div id="reunir-noms"><strong>Quel nom garder ?</strong><div class="bulles" id="reunir-deux"></div>
        <p id="reunir-effet"></p>
        <p class="petit">Les coordonnées et les notes des deux sont gardées. On ne peut pas revenir en arrière.</p></div>
      <p class="encadre encadre--erreur" role="alert" data-erreur hidden></p>
    </div>
    <div class="fenetre__pied"><button type="submit" class="gros-bouton gros-bouton--large">Réunir</button></div>
  </form>
</div>
<?php
    return (string) ob_get_clean();
}
