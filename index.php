<?php
require __DIR__ . '/inc/init.php';

$utilisateur = utilisateur_connecte();

// Les gros boutons de l'accueil. Seul « Recettes » aura bientôt sa page.
$tuiles = [
    ['id' => 'recettes',      'titre' => 'Recettes',                 'icone' => 'recettes',      'detail' => 'Toutes les recettes de la famille', 'bientot' => false],
    ['id' => 'courses',       'titre' => 'Courses',                  'icone' => 'courses',       'detail' => 'La liste de courses',               'bientot' => true],
    ['id' => 'cave',          'titre' => 'Cave',                     'icone' => 'cave',          'detail' => 'Les bouteilles de vin',             'bientot' => true],
    ['id' => 'congelateur',   'titre' => 'Congélateur',              'icone' => 'congelateur',   'detail' => 'Ce qu\'il y a au frais',            'bientot' => true],
    ['id' => 'garde-manger',  'titre' => 'Garde-manger',             'icone' => 'garde-manger',  'detail' => 'Les réserves du placard',           'bientot' => true],
    ['id' => 'planification', 'titre' => 'Planification des repas', 'icone' => 'planification', 'detail' => 'Les menus de la semaine',           'bientot' => true],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>MiamMiam</title>
<meta name="description" content="Les recettes de cuisine de la famille, la cave, le congélateur et les courses.">
<meta name="theme-color" content="#e8452c">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" type="image/png" href="assets/icones/favicon.png">
<link rel="apple-touch-icon" href="assets/icones/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="MiamMiam">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="preload" href="assets/fonts/fredoka-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/css/miammiam.css?v=<?= MM_VERSION ?>">
</head>
<body>

<header class="entete">
  <div class="entete__dedans">
    <a class="marque" href="./">
      <img src="assets/icones/3d/cuisinier.webp" alt="" width="56" height="56">
      <span class="marque__texte">
        <span class="marque__nom">MiamMiam</span>
        <span class="marque__qui">
          <img src="assets/icones/couleur/personne.svg" alt="" width="18" height="18">
          <?php if ($utilisateur): ?>
            <?= e($utilisateur['nom'] ?? '') ?>
          <?php else: ?>
            Non connecté
          <?php endif; ?>
        </span>
      </span>
    </a>

    <div class="entete__actions">
      <button type="button" class="bouton-rond" data-bientot="Les réglages arrivent bientôt." aria-label="Réglages" title="Réglages">
        <img src="assets/icones/couleur/engrenage.svg" alt="" width="26" height="26">
      </button>
      <?php if ($utilisateur): ?>
        <form method="post" action="deconnexion.php">
          <input type="hidden" name="csrf" value="<?= e(jeton_csrf()) ?>">
          <button type="submit" class="bouton">
            <img src="assets/icones/couleur/porte.svg" alt="" width="24" height="24">
            <span class="bouton__texte">Déconnexion</span>
          </button>
        </form>
      <?php else: ?>
        <button type="button" class="bouton" data-bientot="La connexion par lien magique arrive bientôt.">
          <img src="assets/icones/couleur/cle.svg" alt="" width="24" height="24">
          <span class="bouton__texte">Connexion</span>
        </button>
      <?php endif; ?>
    </div>
  </div>
</header>

<main class="accueil">
  <h1 class="visuellement-cache">Accueil</h1>
  <nav class="tuiles" aria-label="Rubriques">
    <?php foreach ($tuiles as $t): ?>
      <button type="button" class="tuile tuile--<?= e($t['id']) ?>"
              data-bientot="<?= e($t['bientot'] ? $t['titre'] . ' : bientôt disponible.' : 'La page Recettes arrive à la prochaine étape.') ?>">
        <?php if ($t['bientot']): ?><span class="tuile__badge">Bientôt</span><?php endif; ?>
        <img class="tuile__icone" src="assets/icones/3d/<?= e($t['icone']) ?>.webp" alt="" width="256" height="256">
        <span class="tuile__titre"><?= e($t['titre']) ?></span>
        <span class="tuile__detail"><?= e($t['detail']) ?></span>
      </button>
    <?php endforeach; ?>
  </nav>
</main>

<div class="message" id="message" role="status" aria-live="polite"></div>

<script src="assets/js/miammiam.js?v=<?= MM_VERSION ?>" defer></script>
</body>
</html>
