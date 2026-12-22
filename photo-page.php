<?php
/*
 * Ajouter à une recette la photo de la page d'où elle vient (livre, feuille manuscrite).
 * Claude donne le lien de cette page après avoir créé une recette (photo-page.php?id=12) :
 * on choisit la photo, elle part aussitôt. Elle devient la photo principale seulement
 * si la recette n'en a pas d'autre.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';

$id = (int) ($_GET['id'] ?? 0);
if (!utilisateur_connecte() && $id > 0) {
    retenir_retour('photo-page.php?id=' . $id);
}
$moi = exiger_connexion();
$recette = recette_charger($id, $moi);
if (!$recette) {
    http_response_code(404);
    page_erreur('Cette recette n\'existe pas, ou elle n\'est pas partagée avec toi.', 'Photo de la page');
}
if (!peut_modifier($recette, $moi)) {
    http_response_code(403);
    page_erreur('Seul l\'auteur de cette recette (ou un administrateur) peut y ajouter une photo.', 'Photo de la page');
}

$erreurs = [];
if (est_post() && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $erreurs[] = 'L\'envoi est trop lourd pour le serveur : envoie moins de photos à la fois.';
} elseif (est_post() && !csrf_ok()) {
    $erreurs[] = 'La page a expiré. Merci de choisir à nouveau la photo.';
} elseif (est_post()) {
    $tP = table('photos');
    $nb = count($recette['photos']);
    $ordre = max([MM_ORDRE_PAGE - 1, ...array_map(fn($p) => (int) $p['ordre'], $recette['photos'])]) + 1;
    $ajoutees = 0;
    foreach ((array) ($_FILES['photos']['error'] ?? []) as $k => $err) {
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($nb + $ajoutees >= MM_MAX_PHOTOS) {
            $erreurs[] = 'Une recette garde ' . MM_MAX_PHOTOS . ' photos au plus : supprimes-en une avec le bouton Modifier.';
            break;
        }
        if ($err !== UPLOAD_ERR_OK) {
            $erreurs[] = 'Une photo n\'a pas pu être envoyée' . (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? ' (trop lourde).' : '.');
            continue;
        }
        try {
            [$f, $l, $h] = photo_convertir($_FILES['photos']['tmp_name'][$k]);
            bdd()->prepare("INSERT INTO $tP (recette_id, fichier, largeur, hauteur, principale, ordre, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$id, $f, $l, $h, $nb + $ajoutees === 0 ? 1 : 0, $ordre + $ajoutees, maintenant()]);
            $ajoutees++;
        } catch (RuntimeException $ex) {
            if ($ex instanceof PDOException) {
                throw $ex;
            }
            $erreurs[] = $ex->getMessage();
        }
    }
    $erreurs = array_values(array_unique($erreurs));
    if ($ajoutees) {
        aller("recette.php?id=$id&page" . ($erreurs ? '&photos=' . rawurlencode(implode(' ', $erreurs)) : ''));
    }
    if (!$erreurs) {
        $erreurs[] = 'Choisis d\'abord une photo.';
    }
}

debut_page(['titre' => 'Photo', 'onglet' => 'Photo de la page', 'retour' => 'recette.php?id=' . $id]);
?>
<main class="page page--etroite">
  <div class="carte-blanche">
    <img class="carte-blanche__icone" src="assets/icones/couleur/appareil-photo.svg" alt="" width="64" height="64">
    <?php foreach ($erreurs as $er): ?><?= encadre($er, 'erreur') ?><?php endforeach; ?>
    <h1><?= e($recette['titre']) ?></h1>
    <p>Ajoute la photo de la page du livre ou de la feuille d'où vient cette recette.</p>
    <form method="post" enctype="multipart/form-data" class="formulaire" id="form-page">
      <?= champ_csrf() ?>
      <label class="gros-bouton page-choix"><span>Choisir la photo</span>
        <input type="file" name="photos[]" accept="image/*" multiple id="page-galerie"></label>
      <label class="gros-bouton page-choix page-choix--clair" id="page-prendre" hidden><span>Prendre une photo</span>
        <input type="file" accept="image/*" capture="environment" id="page-appareil"></label>
      <noscript><button type="submit" class="gros-bouton">Envoyer</button></noscript>
      <p class="petit" id="page-etat" role="status">La photo part dès que tu l'as choisie. Elle sera la photo principale
        tant que la recette n'a pas de photo du plat.</p>
    </form>
  </div>
</main>
<?php fin_page(['js' => ['js/recette-formulaire.js', 'js/photo-page.js']]); ?>
