<?php
/*
 * Sauvegarde et restauration de la base et des photos (administrateurs seulement).
 * sauvegarde.php?derniere donne la date de la dernière sauvegarde : la page s'en sert
 * pour s'actualiser quand le téléchargement est fini.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/restauration.php';

$moi = exiger_admin();
$erreur = '';

if (isset($_GET['derniere'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    exit(json_encode(['le' => derniere_sauvegarde()['le'] ?? '']));
}
if (est_post()) {
    if (csrf_ok() && isset($_POST['action'])) {
        restauration_action((string) $_POST['action'], $moi);
    }
    if (csrf_ok()) {
        envoyer_sauvegarde(($_POST['quoi'] ?? '') !== 'base');
    }
    $erreur = 'La page a expiré. Merci de recommencer.';
}

// Fichier envoyé puis abandonné : il contient toute la base, on ne le garde pas
if (is_file(MM_ZIP_RECU) && filemtime(MM_ZIP_RECU) < time() - 86400) {
    restauration_oublier();
}
$derniere = derniere_sauvegarde();
$avantLe = base_avant_le();
$photos = sauvegarde_photos();
$mo = array_sum(array_map('filesize', $photos)) / 1048576;

debut_page(['titre' => 'Sauvegarde', 'retour' => 'reglages.php']);
?>
<main class="page page--etroite">
  <h1 class="titre-page"><img src="assets/icones/couleur/cadenas.svg" alt="" width="40" height="40"> Sauvegarde</h1>

  <?php if ($erreur): ?><?= encadre($erreur, 'erreur') ?><?php endif; ?>
  <?php if (isset($_GET['restauree'])): ?><?= encadre('La base a été remplacée. Les autres appareils doivent se reconnecter par mail.') ?><?php endif; ?>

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
  </section>

  <section class="carte-blanche carte-blanche--gauche" id="restaurer">
    <h2>Restaurer une sauvegarde</h2>
    <p>Choisis un fichier <strong>miammiam-….zip</strong>. Rien ne change tout de suite : tu verras d'abord ce qu'il contient.</p>
    <p><label class="bouton bouton--carte restaurer__choix"><input type="file" id="restaurer-fichier" class="visuellement-cache" accept=".zip,application/zip"> Choisir un fichier</label></p>
    <p id="restaurer-etat" role="status" hidden></p>
    <div id="restaurer-resume" hidden>
      <h3>Sauvegarde du <span id="restaurer-le"></span></h3>
      <table class="restaurer__table">
        <thead><tr><td></td><th scope="col">Maintenant</th><th scope="col">Sauvegarde</th></tr></thead>
        <tbody id="restaurer-contenu"></tbody>
      </table>
      <p id="restaurer-photos"></p>
      <p class="encadre encadre--test"><strong>Toute la base sera remplacée</strong>, pour toute la famille : ce qui a été ajouté ou modifié depuis cette sauvegarde disparaîtra.
        Chacun devra se reconnecter par mail et relier de nouveau Claude ou Mistral.</p>
      <p class="liens-admin">
        <button type="button" class="pilule pilule--rouge" id="restaurer-oui">Remplacer la base</button>
        <button type="button" class="pilule" id="restaurer-non">Ne rien changer</button>
      </p>
    </div>
    <?php if ($avantLe): ?>
      <details>
        <summary class="mini">Revenir à la base d'avant la restauration</summary>
        <div class="encadre encadre--test restaurer__retour">
          <p>La base du <?= e($avantLe) ?>, mise de côté juste avant la dernière restauration, remplacera la base actuelle.</p>
          <button type="button" class="pilule pilule--rouge" id="restaurer-annuler">Revenir à cette base</button>
        </div>
      </details>
    <?php endif; ?>
    <p class="petit">Si le site ne marche plus du tout, suis la partie « Sauvegarde et restauration » du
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
<?php fin_page(['js' => ['js/restauration.js']]); ?>
