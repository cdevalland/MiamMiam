<?php
/*
 * Haut et bas des pages : en-tête rouge (titre, personne connectée, réglages,
 * connexion/déconnexion), styles, scripts.
 */

declare(strict_types=1);

/**
 * Options :
 *  - titre    : titre affiché dans l'en-tête (par défaut « MiamMiam »)
 *  - onglet   : titre de l'onglet du navigateur
 *  - retour   : adresse du bouton ← (absent sur l'accueil)
 *  - classe   : classe ajoutée à <body>
 *  - css, js  : fichiers en plus (chemins dans assets/)
 */
function debut_page(array $o = []): void
{
    $u = utilisateur_connecte();
    $titre = $o['titre'] ?? 'MiamMiam';
    $onglet = $o['onglet'] ?? ($titre === 'MiamMiam' ? 'MiamMiam' : $titre . ' — MiamMiam');
    $v = MM_VERSION;
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($onglet) ?></title>
<meta name="description" content="Les recettes de cuisine de la famille, la cave, le congélateur et les courses.">
<meta name="theme-color" content="#e8452c">
<meta name="csrf" content="<?= e(jeton_csrf()) ?>">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" type="image/png" href="assets/icones/favicon.png">
<link rel="apple-touch-icon" href="assets/icones/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="MiamMiam">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="preload" href="assets/fonts/fredoka-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/css/miammiam.css?v=<?= $v ?>">
<?php foreach ($o['css'] ?? [] as $f): ?>
<link rel="stylesheet" href="assets/<?= e($f) ?>?v=<?= $v ?>">
<?php endforeach; ?>
</head>
<body class="<?= e($o['classe'] ?? '') ?>">

<header class="entete">
  <div class="entete__dedans">
    <?php if (!empty($o['retour'])): ?>
      <a class="bouton-rond" href="<?= e($o['retour']) ?>" aria-label="Retour" title="Retour">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2a1d17" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>
      </a>
    <?php endif; ?>
    <a class="marque" href="./">
      <img src="assets/icones/3d/cuisinier.webp" alt="" width="56" height="56">
      <span class="marque__texte">
        <span class="marque__nom"><?= e($titre) ?></span>
        <span class="marque__qui">
          <img src="assets/icones/couleur/personne.svg" alt="" width="18" height="18">
          <?= $u ? e($u['prenom']) : 'Non connecté' ?>
        </span>
      </span>
    </a>

    <div class="entete__actions">
      <?php if ($u): ?>
        <a class="bouton-rond" href="reglages.php" aria-label="Réglages" title="Réglages">
          <img src="assets/icones/couleur/engrenage.svg" alt="" width="26" height="26">
        </a>
        <form method="post" action="deconnexion.php">
          <?= champ_csrf() ?>
          <button type="submit" class="bouton">
            <img src="assets/icones/couleur/marche-arret.svg" alt="" width="24" height="24">
            <span class="bouton__texte">Déconnexion</span>
          </button>
        </form>
      <?php else: ?>
        <a class="bouton" href="connexion.php">
          <img src="assets/icones/couleur/cle.svg" alt="" width="24" height="24">
          <span class="bouton__texte">Connexion</span>
        </a>
      <?php endif; ?>
    </div>
  </div>
</header>
<?php
    // Prévenir l'administrateur quand la base attend une mise à jour
    if ($u && $u['role'] === 'admin' && !schema_a_jour() && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'installation.php'): ?>
<p class="bandeau">La base de données attend une mise à jour. <a href="installation.php">Ouvrir la page d'installation</a></p>
<?php endif;
}

function fin_page(array $o = []): void
{
    $v = MM_VERSION;
    ?>
<div class="message" id="message" role="status" aria-live="polite"></div>
<script src="assets/js/miammiam.js?v=<?= $v ?>" defer></script>
<?php foreach ($o['js'] ?? [] as $f): ?>
<script src="assets/<?= e($f) ?>?v=<?= $v ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/** Affiche une page d'erreur simple et s'arrête. */
function page_erreur(string $message, string $titre = 'Oups'): never
{
    debut_page(['titre' => $titre, 'retour' => './']);
    echo '<main class="page page--etroite"><div class="carte-blanche"><p>' . e($message) . '</p>'
        . '<p><a class="lien" href="./">Retour à l\'accueil</a></p></div></main>';
    fin_page();
    exit;
}

/** Petit encadré de message (succès ou erreur). */
function encadre(string $texte, string $genre = 'ok'): string
{
    return '<p class="encadre encadre--' . e($genre) . '" role="' . ($genre === 'erreur' ? 'alert' : 'status') . '">' . e($texte) . '</p>';
}
