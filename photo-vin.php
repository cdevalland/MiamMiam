<?php
/*
 * Ajouter à un vin la photo de son étiquette. L'IA donne le lien de cette page après avoir
 * ajouté un vin (photo-vin.php?id=12) : on choisit la photo, elle part aussitôt.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$id = (int) ($_GET['id'] ?? 0);
if (!utilisateur_connecte() && $id > 0) {
    retenir_retour('photo-vin.php?id=' . $id);
}
$moi = exiger_connexion();
$vin = schema_a_jour() ? vin_charger($id, $moi) : null;
if (!$vin) {
    http_response_code(404);
    page_erreur('Ce vin n\'existe pas, ou il n\'est pas dans la cave de ton foyer.', 'Photo du vin');
}

$erreurs = [];
if (est_post() && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $erreurs[] = 'L\'envoi est trop lourd pour le serveur : envoie moins de photos à la fois.';
} elseif (est_post() && !csrf_ok()) {
    $erreurs[] = 'La page a expiré. Merci de choisir à nouveau la photo.';
} elseif (est_post()) {
    $creees = [];
    [, $erreurs] = vin_photos_enregistrer($id, $creees);
    if ($creees) {
        aller("vin.php?id=$id&photo" . ($erreurs ? '&photos=' . rawurlencode(implode(' ', array_unique($erreurs))) : ''));
    }
    $erreurs = $erreurs ?: ['Choisis d\'abord une photo.'];
}

debut_page(['titre' => 'Photo', 'onglet' => 'Photo du vin', 'retour' => 'vin.php?id=' . $id]);
?>
<main class="page page--etroite">
  <div class="carte-blanche">
    <img class="carte-blanche__icone" src="assets/icones/couleur/appareil-photo.svg" alt="" width="64" height="64">
    <?php foreach (array_unique($erreurs) as $er): ?><?= encadre($er, 'erreur') ?><?php endforeach; ?>
    <h1><?= e(vin_titre($vin)) ?></h1>
    <p><?= e(implode(' · ', array_filter([$vin['domaine'] !== '' ? $vin['cuvee'] : '', $vin['appellation'], (string) $vin['millesime']]))) ?></p>
    <form method="post" enctype="multipart/form-data" class="formulaire" id="form-page">
      <?= champ_csrf() ?>
      <label class="gros-bouton page-choix"><span>Choisir la photo</span>
        <input type="file" name="photos[]" accept="image/*" multiple id="page-galerie"></label>
      <label class="gros-bouton page-choix page-choix--clair" id="page-prendre" hidden><span>Prendre une photo</span>
        <input type="file" accept="image/*" capture="environment" id="page-appareil"></label>
      <noscript><button type="submit" class="gros-bouton">Envoyer</button></noscript>
      <p class="petit" id="page-etat" role="status">Choisis la photo de l'étiquette ou de la bouteille : elle part dès que tu l'as choisie.</p>
    </form>
  </div>
</main>
<?php fin_page(['js' => ['js/recette-formulaire.js', 'js/photo-page.js']]); ?>
