<?php
/*
 * Ajouter ou modifier un vin de la cave.
 *   vin-modifier.php          : nouveau vin, avec ses premières bouteilles
 *   vin-modifier.php?id=12    : modifier la fiche
 *   vin-modifier.php?copie=12 : le même vin, dans un autre millésime
 * Seuls la couleur et le domaine (ou la cuvée) sont obligatoires.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';
require __DIR__ . '/inc/formulaire-photos.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('La base de données attend une mise à jour (page Installation, par l\'administrateur).', 'Vin');
}
$monFoyer = foyer_de($moi['id']);
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$copie = $id ? 0 : (int) ($_GET['copie'] ?? $_POST['copie'] ?? 0);
$modele = $id || $copie ? vin_charger($id ?: $copie, $moi) : null;
if (($id || $copie) && !$modele) {
    http_response_code(404);
    page_erreur('Ce vin n\'existe pas, ou il n\'est pas dans la cave de ton foyer.', 'Vin');
}

// Champs de texte et leur longueur maximale
$textes = ['domaine' => 120, 'cuvee' => 120, 'appellation' => 100, 'region' => 60, 'pays' => 60, 'cepages' => 250, 'aromes' => 400, 'plats' => 400, 'estime_source' => 500];
$noms = ['domaine' => 'domaine', 'cuvee' => 'cuvée', 'appellation' => 'appellation', 'region' => 'région', 'pays' => 'pays', 'cepages' => 'cépages',
    'aromes' => 'arômes', 'plats' => 'plats', 'estime_source' => 'source du prix'];

$v = $modele ?? array_fill_keys(array_keys($textes), '') + ['couleur' => '', 'millesime' => null, 'degre' => null, 'contenance' => 75.0,
    'boire_de' => null, 'boire_a' => null, 'prix_estime' => null];
if (!$modele) {
    $v['pays'] = 'France';
}
if ($copie) {
    // Ce qui dépend de l'année ne se recopie pas
    $v = ['millesime' => null, 'boire_de' => null, 'boire_a' => null, 'prix_estime' => null, 'estime_source' => '', 'degre' => null] + $v;
}
$virgule = fn(?float $n) => $n === null ? '' : str_replace('.', ',', (string) $n);
// Nombres tels qu'ils sont tapés
$saisie = [
    'millesime' => (string) $v['millesime'], 'degre' => $virgule($v['degre']), 'contenance' => $virgule($v['contenance']),
    'boire_de' => (string) $v['boire_de'], 'boire_a' => (string) $v['boire_a'], 'prix_estime' => $virgule($v['prix_estime']),
    'nombre' => '1', 'prix' => '', 'vendeur' => '', 'jour' => date('Y-m-d'),
];
// Suggestions : appellations et régions connues, plus celles de la cave
$regionDe = [];
foreach (MM_APPELLATIONS as $region => $liste) {
    foreach ($liste as $a) {
        $regionDe[$a] = [$region, 'France'];
    }
}
$dejaVus = ['domaine' => [], 'region' => array_keys(MM_APPELLATIONS), 'cepages' => []];
foreach (cave_vins($monFoyer, $moi['id']) as $x) {
    if ($x['appellation'] !== '' && $x['region'] !== '') {
        $regionDe[$x['appellation']] = [$x['region'], $x['pays']];
    }
    foreach (['domaine', 'region', 'cepages'] as $k) {
        $dejaVus[$k][] = $x[$k];
    }
}
$erreurs = [];
$jumeau = null;

if (est_post() && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $erreurs[] = 'L\'envoi est trop lourd pour le serveur : envoie moins de photos à la fois.';
} elseif (est_post()) {
    if (!csrf_ok()) {
        $erreurs[] = 'La page a expiré. Tes changements n\'ont pas été enregistrés : merci de recommencer.';
    }
    $p = fn(string $k) => trim((string) ($_POST[$k] ?? ''));
    foreach ($textes as $k => $max) {
        $v[$k] = in_array($k, ['cepages', 'aromes', 'plats'], true) ? virgules_ranger($p($k)) : $p($k);
        if (mb_strlen($v[$k]) > $max) {
            $erreurs[] = 'Le champ « ' . $noms[$k] . " » est trop long ($max caractères au plus).";
        }
    }
    // « saint-emilion » devient « Saint-Émilion » : une seule bulle dans le filtre, un seul descriptif
    $v['appellation'] = nom_connu($v['appellation'], array_keys($regionDe));
    $v['region'] = nom_connu($v['region'], $dejaVus['region']);
    foreach (array_keys($saisie) as $k) {
        $saisie[$k] = $p($k);
    }
    $v['couleur'] = $p('couleur');
    if (!isset(MM_COULEURS_VIN[$v['couleur']])) {
        $erreurs[] = 'Choisis la couleur du vin.';
    }
    if ($v['domaine'] === '' && $v['cuvee'] === '') {
        $erreurs[] = 'Écris le domaine, ou au moins la cuvée.';
    }

    $annee = function (string $k, string $nom, int $max) use (&$erreurs, $saisie): ?int {
        if ($saisie[$k] === '') {
            return null;
        }
        if (!preg_match('/^\d{4}$/', $saisie[$k]) || $saisie[$k] < 1850 || $saisie[$k] > $max) {
            $erreurs[] = "$nom : écris une année sur 4 chiffres, par exemple 2020.";
            return null;
        }
        return (int) $saisie[$k];
    };
    $an = (int) date('Y');
    $v['millesime'] = $annee('millesime', 'Millésime', $an);
    $v['boire_de'] = $annee('boire_de', 'À boire à partir de', $an + 100);
    $v['boire_a'] = $annee('boire_a', 'À boire jusqu\'en', $an + 100);
    if ($v['boire_de'] && $v['boire_a'] && $v['boire_de'] > $v['boire_a']) {
        $erreurs[] = 'Quand le boire : la première année est après la dernière.';
    }
    $decimal = function (string $k, string $nom, float $min, float $max, string $exemple) use (&$erreurs, $saisie): ?float {
        $t = str_replace(',', '.', preg_replace('/\s*(%|cl)?\s*$/iu', '', $saisie[$k]));
        if ($t === '') {
            return null;
        }
        if (!preg_match('/^\d+(\.\d)?$/', $t) || $t < $min || $t > $max) {
            $erreurs[] = "$nom : écris par exemple $exemple.";
            return null;
        }
        return (float) $t;
    };
    $v['degre'] = $decimal('degre', 'Degré', 1, 60, '13,5');
    $v['contenance'] = $decimal('contenance', 'Contenance', 5, 3000, '75 (en centilitres)') ?? 75.0;

    $prixEstime = prix_lire($saisie['prix_estime']);
    if ($prixEstime === false) {
        $erreurs[] = 'Prix estimé : écris par exemple 12,50.';
    }
    $v['estime_le'] = $prixEstime === null || $prixEstime === false ? null
        : ($id && $prixEstime === $modele['prix_estime'] && $v['estime_source'] === $modele['estime_source'] ? $modele['estime_le'] : date('Y-m-d'));
    $v['prix_estime'] = $prixEstime === false ? null : $prixEstime;

    // Déjà dans la cave ? On prévient une fois ; enregistrer de nouveau crée quand même la fiche.
    if (!$erreurs && !$id && empty($_POST['doublon_ok']) && ($jumeau = vin_jumeau($monFoyer, $v))) {
        $erreurs[] = 'Ce vin est déjà dans la cave, avec le même millésime.';
    }

    if (!$erreurs) {
        $nouvellesPhotos = []; // fichiers créés, à effacer si l'enregistrement échoue
        $aEffacer = [];
        $avertissements = [];
        try {
            $nouvelId = en_transaction(function () use ($id, $copie, $modele, $v, $saisie, $moi, $monFoyer, $textes, &$nouvellesPhotos, &$aEffacer, &$avertissements): int {
                $cols = array_intersect_key($v, $textes + array_flip(['couleur', 'millesime', 'degre', 'contenance', 'boire_de', 'boire_a', 'prix_estime', 'estime_le']));
                $cols['modifie_le'] = maintenant();
                if ($copie) {
                    // Le goût du millésime copié sert de point de départ
                    $cols += array_intersect_key($modele, MM_GOUTS);
                    $cols['gout_source'] = array_filter(array_intersect_key($modele, MM_GOUTS), fn($x) => $x !== null)
                        ? 'Repris du millésime ' . ($modele['millesime'] ?: 'précédent') . '.' : '';
                }
                if ($id) {
                    bdd()->prepare('UPDATE ' . table('vins') . ' SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($cols))) . ' WHERE id = ? AND foyer_id = ?')
                        ->execute([...array_values($cols), $id, $monFoyer]);
                } else {
                    $cols += ['foyer_id' => $monFoyer, 'auteur_id' => $moi['id'], 'cree_le' => maintenant()];
                    bdd()->prepare('INSERT INTO ' . table('vins') . ' (' . implode(', ', array_keys($cols)) . ') VALUES (?' . str_repeat(', ?', count($cols) - 1) . ')')
                        ->execute(array_values($cols));
                    $id = (int) bdd()->lastInsertId();
                    if ($saisie['nombre'] !== '' && $saisie['nombre'] !== '0') {
                        vin_bouger($id, $moi, 'entree', $saisie);
                    }
                }
                [$aEffacer, $avertissements] = vin_photos_enregistrer($id, $nouvellesPhotos);
                return $id;
            });
            array_map('photo_supprimer_fichiers', $aEffacer);
            aller('vin.php?id=' . $nouvelId . '&enregistre' . ($avertissements ? '&photos=' . rawurlencode(implode(' ', array_unique($avertissements))) : ''));
        } catch (Throwable $ex) {
            array_map('photo_supprimer_fichiers', $nouvellesPhotos);
            $erreurs[] = $ex instanceof RuntimeException && !$ex instanceof PDOException ? $ex->getMessage() : 'L\'enregistrement a échoué : ' . $ex->getMessage();
        }
    }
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

// Liste proposée pendant la saisie, dans l'ordre alphabétique
ksort($regionDe, SORT_LOCALE_STRING);
$photos = $id ? vin_photos($id) : [];
$suggestions = function (string $idListe, array $valeurs): string {
    return '<datalist id="' . $idListe . '">' . implode('', array_map(fn($x) => '<option value="' . e((string) $x) . '">', array_unique(array_filter($valeurs)))) . '</datalist>';
};
$titrePage = $id ? 'Modifier le vin' : ($copie ? 'Autre millésime' : 'Nouveau vin');
$retour = $id || $copie ? 'vin.php?id=' . ($id ?: $copie) : 'cave.php';

debut_page(['titre' => $id ? 'Modifier' : $titrePage, 'onglet' => $titrePage, 'retour' => $retour, 'classe' => 'page-formulaire']);
?>
<main class="page page--formulaire">
  <h1 class="titre-page"><img src="assets/icones/3d/cave.webp" alt="" width="40" height="40"> <?= e($titrePage) ?></h1>
  <?php foreach ($erreurs as $er): ?><?= encadre($er, 'erreur') ?><?php endforeach; ?>
  <?php if ($jumeau): ?>
    <p class="encadre encadre--test">Pour ajouter des bouteilles, <a class="lien" href="vin.php?id=<?= $jumeau ?>">ouvre sa fiche</a>. Pour créer quand même une deuxième fiche, touche de nouveau « Enregistrer » (remets les photos si tu en avais choisi).</p>
  <?php endif; ?>
  <?php if ($copie && !est_post()): ?><?= encadre('La fiche est recopiée. Écris la nouvelle année, puis enregistre.') ?><?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="form-recette" id="form-vin" novalidate action="vin-modifier.php">
    <?= champ_csrf() ?>
    <input type="hidden" name="id" value="<?= $id ?: '' ?>">
    <input type="hidden" name="copie" value="<?= $copie ?: '' ?>">
    <?php if ($jumeau): ?><input type="hidden" name="doublon_ok" value="1"><?php endif; ?>

    <section class="carte-blanche carte-blanche--gauche">
      <h2>Le vin</h2>
      <fieldset class="champ">
        <legend>Couleur <em class="obligatoire">(obligatoire)</em></legend>
        <div class="bulles">
          <?php foreach (MM_COULEURS_VIN as $code => $c): ?>
            <label class="bulle-choix" style="--fond: <?= $c['fond'] ?>; --bord: <?= $c['capsule'] ?>"><input type="radio" name="couleur" value="<?= $code ?>"<?= $v['couleur'] === $code ? ' checked' : '' ?>><span><i class="pastille-vin" style="background: <?= $c['pastille'] ?>"></i><?= $c['nom'] ?></span></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <label class="champ"><span>Domaine ou château <em class="obligatoire">(ou au moins la cuvée)</em></span>
        <input type="text" name="domaine" value="<?= e($v['domaine']) ?>" maxlength="120" list="liste-domaines" autocomplete="off" placeholder="Domaine les Fouques"></label>
      <label class="champ"><span>Cuvée <small>(facultatif)</small></span>
        <input type="text" name="cuvee" value="<?= e($v['cuvee']) ?>" maxlength="120" autocomplete="off" placeholder="Vieilles vignes"></label>
      <div class="rangee rangee--deux">
        <label class="champ"><span>Appellation</span>
          <input type="text" name="appellation" value="<?= e($v['appellation']) ?>" maxlength="100" list="liste-appellations" autocomplete="off" placeholder="Côtes de Provence"></label>
        <label class="champ"><span>Millésime <small>(vide si aucun)</small></span>
          <input type="text" inputmode="numeric" name="millesime" value="<?= e($saisie['millesime']) ?>" maxlength="4" autocomplete="off" placeholder="<?= date('Y') - 3 ?>"<?= $copie ? ' autofocus' : '' ?>></label>
        <label class="champ"><span>Région</span>
          <input type="text" name="region" value="<?= e($v['region']) ?>" maxlength="60" list="liste-regions" autocomplete="off" placeholder="Provence"></label>
        <label class="champ"><span>Pays</span>
          <input type="text" name="pays" value="<?= e($v['pays']) ?>" maxlength="60" list="liste-pays" autocomplete="off"></label>
      </div>
      <?= $suggestions('liste-domaines', $dejaVus['domaine']) ?>
      <?= $suggestions('liste-appellations', array_keys($regionDe)) ?>
      <?= $suggestions('liste-regions', $dejaVus['region']) ?>
      <?= $suggestions('liste-pays', ['France', 'Italie', 'Espagne', 'Portugal', 'Allemagne', 'Autriche', 'Suisse', 'Grèce', 'Argentine', 'Chili', 'États-Unis', 'Afrique du Sud', 'Australie', 'Nouvelle-Zélande', 'Liban', 'Maroc']) ?>

      <div class="champ">
        <span>Photos <small>(étiquette ou bouteille, <?= MM_MAX_PHOTOS_VIN ?> au plus)</small></span>
        <div class="photos" id="photos">
          <?php foreach ($photos as $ph): ?>
            <div class="photo">
              <img src="<?= e(photo_url($ph['fichier'], true)) ?>" data-grande="<?= e(photo_url($ph['fichier'])) ?>" alt="" loading="lazy">
              <label class="photo__choix"><input type="radio" name="photo_principale" value="<?= (int) $ph['id'] ?>"<?= $ph['principale'] ? ' checked' : '' ?>> Principale</label>
              <label class="photo__choix photo__choix--suppr"><input type="checkbox" name="photo_suppr[]" value="<?= (int) $ph['id'] ?>"> Supprimer</label>
            </div>
          <?php endforeach; ?>
          <?php tuiles_ajout_photos(MM_MAX_PHOTOS_VIN); ?>
      </div>
    </section>

    <?php if (!$id): ?>
      <section class="carte-blanche carte-blanche--gauche">
        <h2>Les bouteilles</h2>
        <div class="rangee rangee--deux">
          <label class="champ"><span>Combien ?</span>
            <input type="number" inputmode="numeric" name="nombre" value="<?= e($saisie['nombre']) ?>" min="0" max="999"></label>
          <label class="champ"><span>Prix d'une bouteille (€)</span>
            <input type="text" inputmode="decimal" name="prix" value="<?= e($saisie['prix']) ?>" autocomplete="off" placeholder="12,50"></label>
          <label class="champ"><span>Acheté chez</span>
            <input type="text" name="vendeur" value="<?= e($saisie['vendeur']) ?>" maxlength="120" list="liste-vendeurs" autocomplete="off" placeholder="Vigneron, caviste, magasin…"></label>
          <label class="champ"><span>Date d'achat</span>
            <input type="date" name="jour" value="<?= e($saisie['jour']) ?>" max="<?= date('Y-m-d') ?>"></label>
        </div>
        <?= $suggestions('liste-vendeurs', cave_vendeurs($monFoyer)) ?>
        <p class="petit">Un cadeau ? Laisse le prix vide.</p>
      </section>
    <?php endif; ?>

    <section class="carte-blanche carte-blanche--gauche">
      <h2>Plus de détails <small class="petit">(facultatif)</small></h2>
      <label class="champ"><span>Cépages <small>(séparés par des virgules)</small></span>
        <input type="text" name="cepages" value="<?= e($v['cepages']) ?>" maxlength="250" list="liste-cepages" autocomplete="off" placeholder="grenache, cinsault, syrah"></label>
      <?= $suggestions('liste-cepages', $dejaVus['cepages']) ?>
      <div class="rangee rangee--deux">
        <label class="champ"><span>Contenance (cl)</span>
          <input type="text" inputmode="decimal" name="contenance" value="<?= e($saisie['contenance']) ?>" maxlength="7" list="liste-formats" autocomplete="off"></label>
        <label class="champ"><span>Degré (% vol.)</span>
          <input type="text" inputmode="decimal" name="degre" value="<?= e($saisie['degre']) ?>" maxlength="6" autocomplete="off" placeholder="13,5"></label>
      </div>
      <?= $suggestions('liste-formats', ['37,5', '50', '62', '75', '150', '300']) ?>
      <div class="rangee rangee--deux" id="garde">
        <label class="champ"><span>À boire à partir de</span>
          <input type="text" inputmode="numeric" name="boire_de" value="<?= e($saisie['boire_de']) ?>" maxlength="4" autocomplete="off" placeholder="<?= date('Y') ?>"></label>
        <label class="champ"><span>jusqu'en</span>
          <input type="text" inputmode="numeric" name="boire_a" value="<?= e($saisie['boire_a']) ?>" maxlength="4" autocomplete="off" placeholder="<?= date('Y') + 5 ?>"></label>
      </div>
      <label class="champ"><span>Arômes <small>(séparés par des virgules)</small></span>
        <input type="text" name="aromes" value="<?= e($v['aromes']) ?>" maxlength="400" autocomplete="off" placeholder="fraise, pêche, agrumes"></label>
      <label class="champ" id="accords"><span>Avec quoi le servir <small>(séparé par des virgules)</small></span>
        <input type="text" name="plats" value="<?= e($v['plats']) ?>" maxlength="400" autocomplete="off" placeholder="salade niçoise, grillades"></label>
      <div class="rangee rangee--deux">
        <label class="champ"><span>Prix estimé aujourd'hui (€)</span>
          <input type="text" inputmode="decimal" name="prix_estime" value="<?= e($saisie['prix_estime']) ?>" autocomplete="off" placeholder="18"></label>
        <label class="champ"><span>Où l'as-tu trouvé ?</span>
          <input type="text" name="estime_source" value="<?= e($v['estime_source']) ?>" maxlength="500" autocomplete="off" placeholder="lien ou nom du site"></label>
      </div>
      <p class="petit">Les curseurs de goût et le texte sur la région se règlent directement sur la fiche.</p>
    </section>

    <div class="barre-enregistrer">
      <a class="mini" href="<?= e($retour) ?>">Annuler</a>
      <button type="submit" class="gros-bouton">Enregistrer</button>
    </div>
  </form>
</main>
<?php fenetre_rogner(); ?>
<script id="regions-connues" type="application/json"><?= json_encode($regionDe, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/recette-formulaire.js', 'js/vin-formulaire.js']]); ?>
