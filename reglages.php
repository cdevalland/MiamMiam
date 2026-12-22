<?php
/*
 * Réglages personnels : prénom, partage de ses recettes, appareils connectés, connecteur IA.
 * Les administrateurs y trouvent aussi les liens vers Membres et Installation.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/oauth.php';

$moi = exiger_connexion();
$tU = table('utilisateurs');
$erreur = '';
$ok = '';

if (est_post()) {
    $action = (string) ($_POST['action'] ?? '');
    if (!csrf_ok()) {
        $erreur = 'La page a expiré. Merci de recommencer.';
    } elseif ($action === 'profil') {
        $prenom = trim((string) ($_POST['prenom'] ?? ''));
        $partage = !empty($_POST['partage']) ? 1 : 0;
        if ($prenom === '' || mb_strlen($prenom) > 60) {
            $erreur = 'Le prénom est obligatoire (60 caractères au plus).';
        } else {
            bdd()->prepare("UPDATE $tU SET prenom = ?, partage = ? WHERE id = ?")->execute([$prenom, $partage, $moi['id']]);
            aller('reglages.php?ok');
        }
    } elseif ($action === 'partout') {
        fermer_tous_appareils($moi['id']);
        poser_cookie('miammiam_appareil', '', -1);
        aller('./');
    } elseif ($action === 'couper-ia' && schema_a_jour()) {
        $code = (string) ($_POST['service'] ?? '');
        if (isset(services_ia()[$code])) {
            couper_service($moi['id'], $code);
            aller('reglages.php?coupe=' . $code);
        }
    }
}
if (isset($_GET['ok'])) {
    $ok = 'Réglages enregistrés.';
} elseif (isset(services_ia()[(string) ($_GET['coupe'] ?? '')])) {
    $ok = services_ia()[$_GET['coupe']]['nom'] . ' n\'a plus accès à MiamMiam.';
}

$st = bdd()->prepare('SELECT COUNT(*) FROM ' . table('appareils') . ' WHERE utilisateur_id = ? AND expire_le > NOW()');
$st->execute([$moi['id']]);
$nbAppareils = (int) $st->fetchColumn();
$relies = schema_a_jour() ? services_relies($moi['id']) : null; // null : base pas encore à jour

debut_page(['titre' => 'Réglages', 'retour' => './']);
?>
<main class="page page--etroite">
  <h1 class="titre-page"><img src="assets/icones/couleur/engrenage.svg" alt="" width="40" height="40"> Mes réglages</h1>

  <?php if ($erreur): ?><?= encadre($erreur, 'erreur') ?><?php endif; ?>
  <?php if ($ok): ?><?= encadre($ok) ?><?php endif; ?>

  <section class="carte-blanche carte-blanche--gauche">
    <form method="post" class="formulaire">
      <?= champ_csrf() ?>
      <input type="hidden" name="action" value="profil">
      <label class="champ"><span>Mon prénom</span>
        <input type="text" name="prenom" value="<?= e($moi['prenom']) ?>" required maxlength="60"></label>
      <p class="petit">Adresse de connexion : <?= e($moi['email']) ?></p>
      <label class="interrupteur">
        <input type="checkbox" name="partage" value="1"<?= $moi['partage'] ? ' checked' : '' ?>>
        <span class="interrupteur__piste" aria-hidden="true"></span>
        <span><strong>Partager mes recettes</strong><br>
          <span class="petit">Les autres membres peuvent les lire et les copier, sans les modifier.
            Une recette marquée « privée » reste cachée.</span></span>
      </label>
      <button type="submit" class="gros-bouton">Enregistrer</button>
    </form>
  </section>

  <section class="carte-blanche carte-blanche--gauche">
    <h2>Mes appareils</h2>
    <p>Tu es connecté sur <?= $nbAppareils ?> appareil<?= $nbAppareils > 1 ? 's' : '' ?>.
      Chaque connexion dure environ un an.</p>
    <form method="post">
      <?= champ_csrf() ?>
      <input type="hidden" name="action" value="partout">
      <button type="submit" class="mini mini--danger">Me déconnecter de tous mes appareils</button>
    </form>
  </section>

  <section class="carte-blanche carte-blanche--gauche" id="ia">
    <h2>Connecteur IA</h2>
    <p>Photographie une page de livre dans Claude ou Mistral, et demande-lui de créer la recette
      dans MiamMiam. Il faut ton propre compte chez l'un des deux.</p>
    <?php if ($relies === null): ?>
      <p class="petit">Disponible dès que la base de MiamMiam aura été mise à jour (page Installation).</p>
    <?php else: ?>
      <?php foreach ($relies as $code => $vu): $nom = services_ia()[$code]['nom']; ?>
        <?= encadre($nom . ' est relié à MiamMiam. Dernière utilisation : ' . date('d/m/Y à H:i', strtotime($vu)) . '.') ?>
        <form method="post" class="couper-ia">
          <?= champ_csrf() ?>
          <input type="hidden" name="action" value="couper-ia">
          <input type="hidden" name="service" value="<?= e($code) ?>">
          <button type="submit" class="mini mini--danger">Couper l'accès de <?= e($nom) ?></button>
        </form>
      <?php endforeach; ?>
      <p>Adresse du connecteur :
        <span class="a-copier"><code><?= e(url_connecteur()) ?></code>
          <button type="button" class="mini" data-copier="<?= e(url_connecteur()) ?>">Copier</button></span></p>
      <details class="mode-emploi"<?= $relies ? '' : ' open' ?>>
        <summary>Relier Claude</summary>
        <ol>
          <li>Ouvre <a class="lien" href="https://claude.ai/customize/connectors" target="_blank" rel="noopener">les connecteurs de Claude</a>
            dans un navigateur, sur ordinateur de préférence.</li>
          <li>Choisis « + », puis « Ajouter un connecteur personnalisé », et colle l'adresse.</li>
          <li>Valide, puis touche « Autoriser Claude » quand MiamMiam te le demande.</li>
        </ol>
        <p class="petit">Le connecteur marche ensuite aussi dans l'application Claude du téléphone. Dans une discussion,
          le bouton « + » permet de vérifier que MiamMiam est activé.</p>
      </details>
      <details class="mode-emploi">
        <summary>Relier Mistral</summary>
        <ol>
          <li>Dans Mistral, ajoute un connecteur personnalisé et colle l'adresse dans « Serveur ».</li>
          <li>Choisis la méthode d'authentification « OAuth2.1 », sans ouvrir les paramètres avancés.</li>
          <li>Valide, puis touche « Autoriser Mistral » quand MiamMiam te le demande.</li>
        </ol>
      </details>
      <p class="petit">Envoie ensuite une photo de la page et écris par exemple : « Crée cette recette dans MiamMiam,
        source IG Bas ». Tu reçois un lien pour garder la photo de la page dans la recette.</p>
    <?php endif; ?>
  </section>

  <?php if ($moi['role'] === 'admin'): ?>
    <section class="carte-blanche carte-blanche--gauche">
      <h2>Administration</h2>
      <p class="liens-admin">
        <a class="bouton bouton--carte" href="membres.php"><img src="assets/icones/couleur/membres.svg" alt="" width="24" height="24"> Membres</a>
        <a class="bouton bouton--carte" href="installation.php"><img src="assets/icones/couleur/cle-molette.svg" alt="" width="24" height="24"> Installation</a>
      </p>
    </section>
  <?php endif; ?>
</main>
<?php fin_page(); ?>
