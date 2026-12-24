<?php
/*
 * Sauvegarde de la base et des photos (administrateurs seulement).
 * sauvegarde.php?derniere donne la date de la dernière sauvegarde : la page s'en sert
 * pour s'actualiser quand le téléchargement est fini.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/sauvegarde.php';

exiger_admin();
$erreur = '';

if (isset($_GET['derniere'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    exit(json_encode(['le' => derniere_sauvegarde()['le'] ?? '']));
}
if (est_post()) {
    if (csrf_ok()) {
        envoyer_sauvegarde(($_POST['quoi'] ?? '') !== 'base');
    }
    $erreur = 'La page a expiré. Merci de recommencer.';
}

$derniere = derniere_sauvegarde();
$photos = sauvegarde_photos();
$mo = array_sum(array_map('filesize', $photos)) / 1048576;

debut_page(['titre' => 'Sauvegarde', 'retour' => 'reglages.php']);
?>
<main class="page page--etroite">
  <h1 class="titre-page"><img src="assets/icones/couleur/cadenas.svg" alt="" width="40" height="40"> Sauvegarde</h1>

  <?php if ($erreur): ?><?= encadre($erreur, 'erreur') ?><?php endif; ?>

  <section class="carte-blanche carte-blanche--gauche">
    <?php if (!$derniere): ?>
      <p class="encadre encadre--test">Aucune sauvegarde n'a encore été faite.</p>
    <?php else: ?>
      <p class="encadre encadre--<?= sauvegarde_a_faire($derniere) ? 'test' : 'ok' ?>">Dernière sauvegarde : le <?= e(date('d/m/Y à H:i', strtotime($derniere['le']))) ?>, <?= $derniere['photos'] ? 'avec les photos' : 'sans les photos' ?>.</p>
    <?php endif; ?>
    <p>La base (recettes, cave, courses, congélateur, garde-manger, planning, membres) et les photos n'existent que sur le serveur.
      Télécharge-les de temps en temps, de préférence sur un ordinateur. Un rappel s'affiche sur l'accueil au bout de 3 mois.</p>
    <form method="post" class="formulaire" id="sauvegarde" data-derniere="<?= e($derniere['le'] ?? '') ?>">
      <?= champ_csrf() ?>
      <button type="submit" name="quoi" value="tout" class="gros-bouton">Télécharger la base et les photos</button>
      <p class="petit"><?= count($photos) ? 'Environ ' . max(1, (int) ceil($mo)) . ' Mo.' : 'Aucune photo pour l\'instant.' ?></p>
      <button type="submit" name="quoi" value="base" class="mini">Télécharger la base sans les photos</button>
    </form>
  </section>

  <section class="carte-blanche carte-blanche--gauche">
    <h2>Bon à savoir</h2>
    <p>Range le fichier à deux endroits, par exemple sur ton ordinateur et sur une clé USB. Il contient les adresses mail des membres : ne le partage pas.</p>
    <p>Pour remettre une sauvegarde en place, suis la partie « Sauvegarde et restauration » du
      <a class="lien" href="https://github.com/cdevalland/MiamMiam/blob/main/installation.md#sauvegarde-et-restauration" target="_blank" rel="noopener">guide d'installation</a>.</p>
  </section>
</main>
<script>
// Le téléchargement ne recharge pas la page : on attend qu'il soit fini pour afficher la nouvelle date.
document.getElementById('sauvegarde').addEventListener('submit', (ev) => {
  const avant = ev.target.dataset.derniere;
  const fin = Date.now() + 20 * 60 * 1000;
  const minuterie = setInterval(async () => {
    if (Date.now() > fin) return clearInterval(minuterie);
    try {
      const { le } = await (await fetch('sauvegarde.php?derniere')).json();
      if (le !== avant) location.replace('sauvegarde.php');
    } catch (e) { /* réseau coupé un instant : on réessaie */ }
  }, 3000);
});
</script>
<?php fin_page(); ?>
