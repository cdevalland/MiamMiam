<?php
/*
 * Créer ou modifier une recette (recette-modifier.php?id=12 pour modifier).
 * Seul le titre est obligatoire.
 * Pour une nouvelle recette, on peut partir d'un lien : le formulaire arrive pré-rempli
 * (voir inc/import.php), ou d'un fichier (inc/import-fichier.php), et rien n'est enregistré avant d'avoir touché « Enregistrer ».
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/import.php';
require __DIR__ . '/inc/import-fichier.php';
require __DIR__ . '/inc/formulaire-photos.php';

$moi = exiger_connexion();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$recette = null;
if ($id) {
    $recette = recette_charger($id, $moi);
    if (!$recette) {
        http_response_code(404);
        page_erreur('Cette recette n\'existe pas, ou elle n\'est pas partagée avec toi.', 'Recette');
    }
    if (!peut_modifier($recette, $moi)) {
        http_response_code(403);
        page_erreur('Seul l\'auteur de cette recette (ou un administrateur) peut la modifier. Tu peux la copier dans tes recettes.', 'Recette');
    }
}

$groupes = groupes_libelles();
$erreurs = [];
$v = $recette ?? [
    'titre' => '', 'description' => '', 'source_url' => '', 'portions' => 4, 'portions_unite' => 'personnes',
    'prep_min' => null, 'cuisson_min' => null, 'repos_min' => null, 'ingredients' => '', 'etapes' => '', 'notes' => '',
    'privee' => 0, 'libelles' => [], 'photos' => [], 'liees_ids' => [],
];
$choisis = array_map(fn($l) => (int) $l['id'], $v['libelles']);
$textes = ['prep' => duree_txt($v['prep_min']), 'cuisson' => duree_txt($v['cuisson_min']), 'repos' => duree_txt($v['repos_min'])];
$nouveaux = [];
$photoSite = '';          // photo trouvée par l'import, téléchargée à l'enregistrement
$photoSiteGardee = true;
$lien = '';
$erreurImport = '';
$erreurFichier = '';
$siteRefuse = false;
$photoFichier = '';       // photo trouvée dans un fichier : le navigateur l'ajoute aux nouvelles photos
$infoImport = '';
$montrerImport = !$id && !est_post();

if (est_post() && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $erreurs[] = 'L\'envoi est trop lourd pour le serveur : envoie moins de photos à la fois.';
} elseif (est_post() && !$id && in_array($_POST['action'] ?? '', ['importer', 'importer-fichier'], true)) {
    $parFichier = $_POST['action'] === 'importer-fichier';
    $montrerImport = true;
    $lien = trim((string) ($_POST['lien'] ?? ''));
    if ($lien !== '' && !preg_match('#^[a-z][a-z0-9+.-]*://#i', $lien)) {
        $lien = 'https://' . $lien;
    }
    try {
        if (!csrf_ok()) {
            throw new RuntimeException('La page a expiré : merci de recommencer.');
        }
        $r = $parFichier ? recette_depuis_envoi() : recette_importer($lien);
        foreach (['titre', 'description', 'source_url', 'portions', 'portions_unite', 'prep_min', 'cuisson_min', 'ingredients', 'etapes', 'notes'] as $k) {
            $v[$k] = $r[$k];
        }
        $textes = ['prep' => duree_txt($v['prep_min']), 'cuisson' => duree_txt($v['cuisson_min']), 'repos' => ''];
        [$choisis, $nouveaux] = import_libelles($r, $groupes);
        $image = $r['image'] ?? '';
        $photoSite = $image === '' ? $r['photo'] : '';
        if ($image !== '') {
            $photoFichier = 'data:' . getimagesizefromstring($image)['mime'] . ';base64,' . base64_encode($image);
        }
        $montrerImport = false;
        $manque = array_keys(array_filter(['les ingrédients' => $v['ingredients'] === '', 'les étapes' => $v['etapes'] === '']));
        $infoImport = ($parFichier ? 'Recette lue dans ton fichier. ' : 'Recette lue sur ' . $r['site'] . '. ')
            . ($parFichier && !$r['fiche'] ? 'MiamMiam a rangé le texte tout seul et a pu se tromper : relis bien chaque partie, puis touche « Enregistrer ».'
                : 'Relis-la, corrige si besoin, puis touche « Enregistrer ».')
            . ($manque ? ' Attention, ' . ($parFichier ? 'MiamMiam n\'a pas trouvé ' : 'le site ne donne pas ') . implode(' ni ', $manque) . ' : à compléter à la main.' : '');
    } catch (RuntimeException $ex) {
        $siteRefuse = !$parFichier && $ex->getCode() === MM_IMPORT_REFUS;
        if ($parFichier) {
            $erreurFichier = $ex->getMessage();
        } else {
            $erreurImport = $ex->getMessage() . ($siteRefuse ? ' Il faut passer par un fichier : la marche à suivre est juste en dessous.'
                : ' Tu peux essayer un autre lien, ou remplir la recette à la main.');
        }
    }
} elseif (est_post()) {
    if (!csrf_ok()) {
        $erreurs[] = 'La page a expiré. Tes changements n\'ont pas été enregistrés : merci de recommencer.';
    }
    $p = fn(string $k) => trim((string) ($_POST[$k] ?? ''));

    $v['titre'] = $p('titre');
    $v['description'] = $p('description');
    $v['source_url'] = $p('source_url');
    $v['portions_unite'] = $p('portions_unite');
    $v['ingredients'] = $p('ingredients');
    $v['etapes'] = $p('etapes');
    $v['notes'] = $p('notes');
    $v['privee'] = !empty($_POST['privee']) ? 1 : 0;
    $portionsTxt = str_replace(',', '.', $p('portions'));
    $v['portions'] = $portionsTxt === '' ? null : (is_numeric($portionsTxt) ? (float) $portionsTxt : false);
    foreach (['prep', 'cuisson', 'repos'] as $k) {
        $textes[$k] = $p($k);
        $v[$k . '_min'] = duree_lire($textes[$k]);
    }
    $choisis = array_values(array_unique(array_map('intval', array_merge((array) ($_POST['libelles'] ?? []), array_values((array) ($_POST['un'] ?? []))))));
    $v['liees_ids'] = array_values(array_unique(array_map('intval', (array) ($_POST['liees'] ?? []))));
    $nouveaux = array_map(fn($t) => trim((string) $t), (array) ($_POST['nouveau'] ?? []));

    $photoSite = !$id ? $p('photo_site') : '';
    $photoSiteGardee = !empty($_POST['photo_site_garder']);

    if ($v['titre'] === '') {
        $erreurs[] = 'Le titre est obligatoire.';
    } elseif (mb_strlen($v['titre']) > 190) {
        $erreurs[] = 'Le titre est trop long (190 caractères au plus).';
    }
    if ($v['portions'] === false || ($v['portions'] !== null && ($v['portions'] <= 0 || $v['portions'] > 9999))) {
        $erreurs[] = '« Pour combien » doit être un nombre, par exemple 6.';
    }
    foreach (['prep' => 'préparation', 'cuisson' => 'cuisson', 'repos' => 'repos'] as $k => $nom) {
        if ($textes[$k] !== '' && $v[$k . '_min'] === null) {
            $erreurs[] = "Le temps de $nom n'est pas compris : écris par exemple « 20 min » ou « 1 h 30 ».";
        }
    }
    if ($v['source_url'] !== '' && !preg_match('#^https?://#i', $v['source_url'])) {
        $v['source_url'] = 'https://' . $v['source_url'];
    }
    if ($v['source_url'] !== '' && (!filter_var($v['source_url'], FILTER_VALIDATE_URL) || mb_strlen($v['source_url']) > 500)) {
        $erreurs[] = 'Le lien vers la recette d\'origine n\'a pas l\'air valable.';
    }

    if (!$erreurs) {
        $db = bdd();
        $db->beginTransaction();
        try {
            $champs = [$v['titre'], $v['description'] ?: null, $v['source_url'] ?: null, $v['portions'],
                $v['portions_unite'] !== '' ? mb_substr($v['portions_unite'], 0, 40) : null,
                $v['prep_min'], $v['cuisson_min'], $v['repos_min'],
                $v['ingredients'] ?: null, $v['etapes'] ?: null, $v['notes'] ?: null, $v['privee'], maintenant()];
            if ($id) {
                $db->prepare('UPDATE ' . table('recettes') . ' SET titre = ?, description = ?, source_url = ?, portions = ?, portions_unite = ?,
                    prep_min = ?, cuisson_min = ?, repos_min = ?, ingredients = ?, etapes = ?, notes = ?, privee = ?, modifie_le = ? WHERE id = ?')
                    ->execute([...$champs, $id]);
            } else {
                $db->prepare('INSERT INTO ' . table('recettes') . ' (titre, description, source_url, portions, portions_unite,
                    prep_min, cuisson_min, repos_min, ingredients, etapes, notes, privee, modifie_le, utilisateur_id, cree_le)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([...$champs, $moi['id'], maintenant()]);
                $id = (int) $db->lastInsertId();
            }

            // Libellés : ceux cochés + ceux tapés ; un seul par groupe « un seul choix »
            $groupeDe = [];
            foreach ($groupes as $g) {
                foreach ($g['libelles'] as $l) {
                    $groupeDe[$l['id']] = $g;
                }
            }
            $final = [];
            foreach ($groupes as $g) {
                $tape = $nouveaux[$g['id']] ?? '';
                $ids = [];
                if ($tape !== '') {
                    $morceaux = $g['un_seul'] ? [$tape] : explode(',', $tape);
                    foreach ($morceaux as $nom) {
                        if ($lid = libelle_obtenir($g['id'], $nom, $moi['id'])) {
                            $ids[] = $lid;
                        }
                    }
                }
                foreach ($choisis as $lid) {
                    if (isset($groupeDe[$lid]) && $groupeDe[$lid]['id'] === $g['id']) {
                        $ids[] = $lid;
                    }
                }
                $ids = array_values(array_unique($ids));
                if ($g['un_seul'] && $ids) {
                    $ids = [$ids[0]]; // ce qu'on vient de taper l'emporte
                }
                $final = array_merge($final, $ids);
            }
            $db->prepare('DELETE FROM ' . table('recettes_libelles') . ' WHERE recette_id = ?')->execute([$id]);
            $ins = $db->prepare('INSERT INTO ' . table('recettes_libelles') . ' (recette_id, libelle_id) VALUES (?, ?)');
            foreach ($final as $lid) {
                $ins->execute([$id, $lid]);
            }

            ingredients_ranger($id, $v['ingredients']);

            // Recettes liées (seulement parmi celles que je vois)
            $visibles = array_map(fn($x) => (int) $x['id'], recettes_visibles_courtes($moi));
            $db->prepare('DELETE FROM ' . table('liens') . ' WHERE recette_a = ? OR recette_b = ?')->execute([$id, $id]);
            $ins = $db->prepare('INSERT IGNORE INTO ' . table('liens') . ' (recette_a, recette_b) VALUES (?, ?)');
            foreach ($v['liees_ids'] as $autre) {
                if ($autre !== $id && in_array($autre, $visibles, true)) {
                    $ins->execute([min($id, $autre), max($id, $autre)]);
                }
            }

            // Photos : suppressions, nouvelles, photo principale
            $tP = table('photos');
            $st = $db->prepare("SELECT id, fichier, ordre FROM $tP WHERE recette_id = ?");
            $st->execute([$id]);
            $lignesPhotos = $st->fetchAll();
            $existantes = array_column($lignesPhotos, 'fichier', 'id');
            $ordres = array_map('intval', array_column($lignesPhotos, 'ordre', 'id'));
            foreach (array_map('intval', (array) ($_POST['photo_suppr'] ?? [])) as $pid) {
                if (isset($existantes[$pid])) {
                    $db->prepare("DELETE FROM $tP WHERE id = ?")->execute([$pid]);
                    photo_supprimer_fichiers($existantes[$pid]);
                    unset($existantes[$pid]);
                }
            }
            $avaitPlat = (bool) array_filter($ordres, fn($o) => $o < MM_ORDRE_PAGE);
            $platAjoute = null; // première photo du plat ajoutée maintenant
            $principale = (string) ($_POST['photo_principale'] ?? '');
            $avertissements = [];
            $nouvellesIds = [];
            if ($photoSite !== '' && $photoSiteGardee) {
                try {
                    [$f, $l, $h] = photo_importer($photoSite);
                    $db->prepare("INSERT INTO $tP (recette_id, fichier, largeur, hauteur, ordre, cree_le) VALUES (?, ?, ?, ?, ?, ?)")
                        ->execute([$id, $f, $l, $h, 50, maintenant()]);
                    $nouvellesIds['site'] = (int) $db->lastInsertId();
                } catch (RuntimeException $ex) {
                    $avertissements[] = 'La photo du site n\'a pas pu être reprise. ' . $ex->getMessage();
                }
            }
            $fichiers = $_FILES['photos'] ?? null;
            if ($fichiers && is_array($fichiers['name'])) {
                foreach ($fichiers['name'] as $k => $nomFichier) {
                    $err = (int) $fichiers['error'][$k];
                    if ($err === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    if (count($existantes) + count($nouvellesIds) >= MM_MAX_PHOTOS) {
                        $avertissements[] = 'Une recette garde ' . MM_MAX_PHOTOS . ' photos au plus : les suivantes n\'ont pas été ajoutées.';
                        break;
                    }
                    if ($err !== UPLOAD_ERR_OK) {
                        $avertissements[] = "« $nomFichier » n'a pas pu être envoyée" . (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? ' (trop lourde).' : '.');
                        continue;
                    }
                    try {
                        [$f, $l, $h] = photo_convertir($fichiers['tmp_name'][$k]);
                        // Une photo de page rognée reste une photo de page
                        $ordre = $ordres[(int) ($_POST['photo_remplace'][$k] ?? 0)] ?? 0;
                        $ordre = $ordre >= MM_ORDRE_PAGE ? $ordre : 100 + $k;
                        $db->prepare("INSERT INTO $tP (recette_id, fichier, largeur, hauteur, ordre, cree_le) VALUES (?, ?, ?, ?, ?, ?)")
                            ->execute([$id, $f, $l, $h, $ordre, maintenant()]);
                        $nouvellesIds[$k] = (int) $db->lastInsertId();
                        if ($ordre < MM_ORDRE_PAGE) {
                            $platAjoute ??= $nouvellesIds[$k];
                        }
                    } catch (RuntimeException $ex) {
                        $avertissements[] = "« $nomFichier » : " . $ex->getMessage();
                    }
                }
            }
            $pid = null;
            if (preg_match('/^n(\d+|site)$/', $principale, $m) && isset($nouvellesIds[$m[1]])) {
                $pid = $nouvellesIds[$m[1]];
            } elseif (isset($existantes[(int) $principale])) {
                $pid = (int) $principale;
            }
            // La photo de la page n'était principale qu'en attendant : la première photo du plat la remplace
            if ($platAjoute && !$avaitPlat && ($ordres[$pid] ?? 0) >= MM_ORDRE_PAGE) {
                $pid = $platAjoute;
            }
            $db->prepare("UPDATE $tP SET principale = 0 WHERE recette_id = ?")->execute([$id]);
            if ($pid) {
                $db->prepare("UPDATE $tP SET principale = 1 WHERE id = ?")->execute([$pid]);
            } else {
                $db->prepare("UPDATE $tP SET principale = 1 WHERE recette_id = ? ORDER BY ordre, id LIMIT 1")->execute([$id]);
            }

            $db->commit();
            $suite = 'recette.php?id=' . $id . '&enregistree';
            if ($avertissements) {
                $suite .= '&photos=' . rawurlencode(implode(' ', array_unique($avertissements)));
            }
            aller($suite);
        } catch (Throwable $ex) {
            $db->rollBack();
            $erreurs[] = 'L\'enregistrement a échoué : ' . $ex->getMessage();
        }
    }
}

$autres = array_filter(recettes_visibles_courtes($moi), fn($x) => (int) $x['id'] !== $id);
$titrePage = $id ? 'Modifier' : 'Nouvelle recette';

debut_page(['titre' => $titrePage, 'onglet' => $id ? 'Modifier « ' . $v['titre'] . ' »' : 'Nouvelle recette',
    'retour' => $id ? 'recette.php?id=' . $id : 'recettes.php', 'classe' => 'page-formulaire']);
?>
<main class="page page--formulaire">
  <h1 class="titre-page"><img src="assets/icones/couleur/crayon.svg" alt="" width="40" height="40">
    <?= $id ? 'Modifier la recette' : 'Nouvelle recette' ?></h1>
  <?php if ($recette && $recette['utilisateur_id'] !== $moi['id']): ?>
    <?= encadre('Tu modifies la recette de ' . $recette['auteur'] . ' en tant qu\'administrateur.', 'test') ?>
  <?php endif; ?>
  <?php foreach ($erreurs as $er): ?><?= encadre($er, 'erreur') ?><?php endforeach; ?>

  <?php if ($infoImport): ?><?= encadre($infoImport) ?><?php endif; ?>

  <?php if ($montrerImport): // les cadres ne s'ouvrent qu'à la demande, ou pour montrer une erreur ?>
    <div class="choix-import" id="choix-import">
      <span>Importer depuis :</span>
      <button type="button" class="mini" data-import="form-import" aria-controls="form-import" aria-expanded="<?= $erreurImport ? 'true' : 'false' ?>">
        <img src="assets/icones/couleur/lien.svg" alt="" width="22" height="22"> Un lien</button>
      <button type="button" class="mini" data-import="form-fichier" aria-controls="form-fichier" aria-expanded="<?= $erreurFichier ? 'true' : 'false' ?>">
        <img src="assets/icones/couleur/presse-papiers.svg" alt="" width="22" height="22"> Un fichier</button>
    </div>
    <form method="post" class="carte-blanche carte-blanche--gauche form-import" id="form-import"<?= $erreurImport ? '' : ' hidden' ?>>
      <?= champ_csrf() ?>
      <input type="hidden" name="action" value="importer">
      <h2><img src="assets/icones/couleur/lien.svg" alt="" width="26" height="26"> Depuis un lien</h2>
      <p class="petit">Copie l'adresse d'une recette trouvée sur un site, puis reviens ici : MiamMiam remplit le formulaire, tu n'as plus qu'à relire.</p>
      <?php if ($erreurImport): ?><?= encadre($erreurImport, 'erreur') ?><?php endif; ?>
      <details class="form-import__aide"<?= $siteRefuse ? ' open' : '' ?>>
        <summary>Un site refuse la lecture par lien ?</summary>
        <p class="petit">Il faut alors importer la recette depuis un fichier. D'abord, ouvre-la dans ton navigateur et enregistre la page :</p>
        <ul class="petit">
          <li><strong>Ordinateur</strong> : Ctrl + S (Cmd + S sur Mac).</li>
          <li><strong>Android</strong> (Chrome) : menu ⋮, puis la flèche de téléchargement. Ou ⋮ &gt; Partager &gt; Imprimer &gt; Enregistrer au format PDF.</li>
          <li><strong>iPhone</strong> (Safari) : Partager &gt; Options &gt; PDF, puis Enregistrer dans Fichiers.</li>
        </ul>
        <p class="petit">Ensuite, touche ce bouton pour basculer sur l'import depuis un fichier, et choisis la page enregistrée :</p>
        <button type="button" class="mini mini--jaune" data-import="form-fichier">Importer depuis un fichier</button>
      </details>
      <div class="form-import__ligne">
        <label class="champ"><span class="visuellement-cache">Lien de la recette</span>
          <input type="text" inputmode="url" name="lien" value="<?= e($lien) ?>" required autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="https://www.marmiton.org/…"></label>
        <button type="submit" class="gros-bouton">Importer</button>
      </div>
      <p class="encadre encadre--erreur form-import__alerte" id="import-alerte" role="alert" hidden></p>
    </form>

    <form method="post" enctype="multipart/form-data" class="carte-blanche carte-blanche--gauche form-import" id="form-fichier"<?= $erreurFichier ? '' : ' hidden' ?>>
      <?= champ_csrf() ?>
      <input type="hidden" name="action" value="importer-fichier">
      <h2><img src="assets/icones/couleur/presse-papiers.svg" alt="" width="26" height="26"> Depuis un fichier</h2>
      <p class="petit">Page web enregistrée, PDF, Word (.docx), LibreOffice, RTF ou texte : MiamMiam remplit le formulaire, tu n'as plus qu'à relire.</p>
      <?php if ($erreurFichier): ?><?= encadre($erreurFichier, 'erreur') ?><?php endif; ?>
      <?php /* Pas d'attribut « accept » : des téléphones grisent alors les pages enregistrées (.mhtml) */ ?>
      <label class="gros-bouton form-import__fichier"><span id="fichier-texte">Choisir un fichier</span>
        <input type="file" name="fichier" id="champ-fichier" required data-max="<?= MM_FICHIER_MAX ?>"></label>
      <noscript><button type="submit" class="gros-bouton">Importer</button></noscript>
      <p class="encadre encadre--erreur form-import__alerte" id="fichier-alerte" role="alert" hidden></p>
    </form>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="form-recette" id="form-recette" novalidate>
    <?= champ_csrf() ?>
    <input type="hidden" name="id" value="<?= $id ?: '' ?>">

    <section class="carte-blanche carte-blanche--gauche">
      <h2>L'essentiel</h2>
      <label class="champ"><span>Titre <em class="obligatoire">(obligatoire)</em></span>
        <input type="text" name="titre" value="<?= e($v['titre']) ?>" maxlength="190" required placeholder="Tarte aux pommes de Mamie"></label>
      <label class="champ"><span>Description courte <small>(affichée sur la tuile)</small></span>
        <textarea name="description" rows="2" class="court" placeholder="Fine, avec une pointe de cannelle."><?= e($v['description']) ?></textarea></label>

      <div class="champ">
        <span>Photos <small>(<?= MM_MAX_PHOTOS ?> au plus ; la photo « principale » s'affiche sur la tuile)</small></span>
        <div class="photos" id="photos">
          <?php foreach ($v['photos'] as $ph): ?>
            <div class="photo">
              <img src="<?= e(photo_url($ph['fichier'], true)) ?>" data-grande="<?= e(photo_url($ph['fichier'])) ?>" alt="" loading="lazy">
              <label class="photo__choix"><input type="radio" name="photo_principale" value="<?= (int) $ph['id'] ?>"<?= $ph['principale'] ? ' checked' : '' ?>> Principale</label>
              <?php if ((int) $ph['ordre'] >= MM_ORDRE_PAGE): ?><span class="photo__note">Photo de la page</span><?php endif; ?>
              <label class="photo__choix photo__choix--suppr"><input type="checkbox" name="photo_suppr[]" value="<?= (int) $ph['id'] ?>"> Supprimer</label>
            </div>
          <?php endforeach; ?>
          <?php if ($photoSite !== ''): ?>
            <div class="photo">
              <input type="hidden" name="photo_site" value="<?= e($photoSite) ?>">
              <img src="<?= e($photoSite) ?>" alt="Photo trouvée sur le site" referrerpolicy="no-referrer">
              <label class="photo__choix"><input type="radio" name="photo_principale" value="nsite" checked> Principale</label>
              <label class="photo__choix"><input type="checkbox" name="photo_site_garder" value="1"<?= $photoSiteGardee ? ' checked' : '' ?>> Reprendre</label>
            </div>
          <?php endif; ?>
          <?php if ($photoFichier !== ''): ?><input type="hidden" id="photo-du-fichier" value="<?= e($photoFichier) ?>"><?php endif; ?>
          <?php tuiles_ajout_photos(MM_MAX_PHOTOS); ?>
      </div>
    </section>

    <section class="carte-blanche carte-blanche--gauche">
      <h2>Quantités et temps</h2>
      <div class="rangee">
        <label class="champ champ--court"><span>Pour combien</span>
          <input type="text" inputmode="decimal" name="portions" value="<?= e(nombre_txt($v['portions'])) ?>" placeholder="6"></label>
        <label class="champ"><span>Unité</span>
          <input type="text" name="portions_unite" value="<?= e((string) $v['portions_unite']) ?>" maxlength="40" placeholder="personnes, biscuits, pots…" list="unites-portions"></label>
        <datalist id="unites-portions"><option value="personnes"><option value="parts"><option value="pièces"><option value="biscuits"><option value="pots"><option value="verres"></datalist>
      </div>
      <div class="rangee rangee--trois">
        <label class="champ"><span>Préparation</span>
          <input type="text" name="prep" value="<?= e($textes['prep']) ?>" placeholder="20 min"></label>
        <label class="champ"><span>Cuisson</span>
          <input type="text" name="cuisson" value="<?= e($textes['cuisson']) ?>" placeholder="35 min"></label>
        <label class="champ"><span>Repos</span>
          <input type="text" name="repos" value="<?= e($textes['repos']) ?>" placeholder="1 h"></label>
      </div>
      <p class="petit">Écris « 20 min », « 1 h 30 » ou simplement « 90 ». Le total est calculé tout seul.</p>
    </section>

    <section class="carte-blanche carte-blanche--gauche">
      <h2>Ingrédients</h2>
      <p class="petit">Un ingrédient par ligne. Une ligne entre crochets, comme <code>[Pâte]</code>, crée une sous-partie.
        MiamMiam repère tout seul la quantité et l'unité pour pouvoir les recalculer.</p>
      <label class="champ"><span class="visuellement-cache">Ingrédients</span>
        <textarea name="ingredients" rows="10" placeholder="[Pâte]&#10;250 g de farine&#10;125 g de beurre&#10;[Garniture]&#10;6 pommes"><?= e($v['ingredients']) ?></textarea></label>
    </section>

    <section class="carte-blanche carte-blanche--gauche">
      <h2>Étapes</h2>
      <p class="petit">Une étape par ligne, avec des sous-parties entre crochets si besoin. Quand une étape
        indique une durée (« cuire 35 min »), la fiche propose un minuteur.</p>
      <label class="champ"><span class="visuellement-cache">Étapes</span>
        <textarea name="etapes" rows="10" placeholder="Préchauffer le four à 200 °C.&#10;Étaler la pâte dans le moule.&#10;Cuire 35 min."><?= e($v['etapes']) ?></textarea></label>
    </section>

    <section class="carte-blanche carte-blanche--gauche">
      <h2>Notes et astuces</h2>
      <label class="champ"><span class="visuellement-cache">Notes et astuces</span>
        <textarea name="notes" rows="4" placeholder="Avec des boskoop, c'est encore meilleur."><?= e($v['notes']) ?></textarea></label>
    </section>

    <section class="carte-blanche carte-blanche--gauche">
      <h2>Libellés</h2>
      <div class="groupe-libelles groupe-libelles--auteur">
        <p class="groupe-libelles__titre"><img src="assets/icones/couleur/personne.svg" alt="" width="24" height="24"> Auteur
          <small>automatique</small></p>
        <span class="bulle-fixe"><?= e($recette['auteur'] ?? $moi['prenom']) ?></span>
      </div>
      <?php foreach ($groupes as $g): $nomChamp = $g['un_seul'] ? 'un[' . $g['id'] . ']' : 'libelles[]'; ?>
        <fieldset class="groupe-libelles" style="--fond: <?= e($g['fond']) ?>; --bord: <?= e($g['bord']) ?>">
          <legend class="groupe-libelles__titre"><img src="assets/icones/couleur/<?= e($g['icone']) ?>.svg" alt="" width="24" height="24">
            <?= e($g['nom']) ?> <small><?= $g['un_seul'] ? 'un seul choix' : 'plusieurs choix possibles' ?></small></legend>
          <div class="bulles">
            <?php if ($g['un_seul']): ?>
              <label class="bulle-choix"><input type="radio" name="<?= $nomChamp ?>" value="0"<?= array_intersect($choisis, array_column($g['libelles'], 'id')) ? '' : ' checked' ?>><span>Aucun</span></label>
            <?php endif; ?>
            <?php foreach ($g['libelles'] as $l): ?>
              <label class="bulle-choix"><input type="<?= $g['un_seul'] ? 'radio' : 'checkbox' ?>" name="<?= $nomChamp ?>" value="<?= $l['id'] ?>"<?= in_array($l['id'], $choisis, true) ? ' checked' : '' ?>><span><?= e($l['nom']) ?></span></label>
            <?php endforeach; ?>
          </div>
          <label class="champ champ--nouveau"><span class="visuellement-cache">Nouveau libellé dans <?= e($g['nom']) ?></span>
            <input type="text" name="nouveau[<?= $g['id'] ?>]" value="<?= e($nouveaux[$g['id']] ?? '') ?>" maxlength="<?= $g['un_seul'] ? 60 : 200 ?>"
                   placeholder="<?= $g['un_seul'] ? '+ Autre (le taper ici)' : '+ Nouveaux libellés, séparés par des virgules' ?>"></label>
          <?php if ($g['code'] === 'source'): ?>
            <label class="champ"><span>Lien vers la recette d'origine <small>(facultatif)</small></span>
              <input type="url" name="source_url" value="<?= e((string) $v['source_url']) ?>" placeholder="https://www.marmiton.org/…" maxlength="500"></label>
          <?php endif; ?>
        </fieldset>
      <?php endforeach; ?>
    </section>

    <section class="carte-blanche carte-blanche--gauche">
      <h2>Recettes liées</h2>
      <p class="petit">Par exemple, la quiche renvoie vers la pâte brisée. Le lien marche dans les deux sens.</p>
      <?php if (!$autres): ?>
        <p class="petit">Pas encore d'autre recette.</p>
      <?php else: ?>
        <label class="champ"><span class="visuellement-cache">Chercher une recette</span>
          <input type="text" id="cherche-liees" placeholder="Chercher une recette…" autocomplete="off"></label>
        <div class="liste-liees" id="liste-liees">
          <?php foreach ($autres as $a): ?>
            <label class="case-a-cocher liee" data-titre="<?= e(sans_accents($a['titre'] . ' ' . $a['auteur'])) ?>">
              <input type="checkbox" name="liees[]" value="<?= (int) $a['id'] ?>"<?= in_array((int) $a['id'], $v['liees_ids'], true) ? ' checked' : '' ?>>
              <?= e($a['titre']) ?> <small>de <?= e($a['auteur']) ?></small></label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="carte-blanche carte-blanche--gauche">
      <label class="interrupteur">
        <input type="checkbox" name="privee" value="1"<?= $v['privee'] ? ' checked' : '' ?>>
        <span class="interrupteur__piste" aria-hidden="true"></span>
        <span><strong>Recette privée</strong><br>
          <span class="petit">Personne d'autre ne la voit, même si tu partages tes recettes.</span></span>
      </label>
    </section>

    <div class="barre-enregistrer">
      <a class="mini" href="<?= $id ? 'recette.php?id=' . $id : 'recettes.php' ?>">Annuler</a>
      <button type="submit" class="gros-bouton">Enregistrer</button>
    </div>
  </form>
</main>
<?php fenetre_rogner(); ?>
<?php fin_page(['js' => ['js/recette-formulaire.js']]); ?>
