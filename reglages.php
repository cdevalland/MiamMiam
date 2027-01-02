<?php
/*
 * Réglages personnels : prénom, partage de ses recettes, foyer, appareils connectés, connecteur IA.
 * Les administrateurs y trouvent aussi les liens vers Membres, Installation et Sauvegarde.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/oauth.php';
require __DIR__ . '/inc/courses.php';
require __DIR__ . '/inc/exemples-ia.php';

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
    } elseif ($action === 'foyer-ajouter' && schema_a_jour()) {
        if (foyer_ajouter($moi, (int) ($_POST['id'] ?? 0))) {
            aller('reglages.php?foyer=ajoute#foyer');
        }
        $erreur = 'Cette personne vient de rejoindre un autre foyer.';
    } elseif ($action === 'foyer-quitter' && schema_a_jour()) {
        foyer_quitter($moi);
        aller('reglages.php?foyer=quitte#foyer');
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

$foyer = $horsFoyer = null; // null : base pas encore à jour
if (schema_a_jour()) {
    $monFoyer = foyer_de($moi['id']);
    $foyer = foyer_membres($monFoyer);
    $horsFoyer = foyer_autres($monFoyer);
}
$okFoyer = ['ajoute' => 'Ton foyer est à jour.', 'quitte' => 'Tu as quitté le foyer.'][(string) ($_GET['foyer'] ?? '')] ?? '';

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

  <?php if ($foyer !== null): $seul = count($foyer) < 2; ?>
  <section class="carte-blanche carte-blanche--gauche foyer" id="foyer">
    <h2><img src="assets/icones/couleur/foyer.svg" alt="" width="44" height="44"> Mon foyer</h2>
    <?php if ($okFoyer): ?><?= encadre($okFoyer) ?><?php endif; ?>
    <p>Les membres du foyer lisent et modifient les mêmes <a class="lien" href="courses.php">listes de courses</a>, le même <a class="lien" href="planification.php">planning des repas</a>, la même <a class="lien" href="cave.php">cave</a>, avec son plan et ses contacts, le même <a class="lien" href="congelateur.php">congélateur</a> et le même <a class="lien" href="garde-manger.php">garde-manger</a>.</p>
    <?php if (!$seul): ?>
      <h3>Dans mon foyer</h3>
      <div class="bulles">
        <?php foreach ($foyer as $m): ?>
          <span class="bulle bulle--liste bulle--verte"><img src="assets/icones/couleur/personne.svg" alt="" width="24" height="24"><?= e($m['prenom']) ?><?= $m['id'] === $moi['id'] ? ' (moi)' : '' ?></span>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($horsFoyer): ?>
      <h3>Ajouter quelqu'un</h3>
      <div class="bulles">
        <?php foreach ($horsFoyer as $m): ?>
          <?php if ($m['pris']): ?>
            <span class="bulle bulle--liste foyer__pris"><img src="assets/icones/couleur/personne.svg" alt="" width="24" height="24"><?= e($m['prenom']) ?> · a déjà un foyer</span>
          <?php else: ?>
            <details name="foyer" class="foyer__ajout">
              <summary class="bulle bulle--liste"><img src="assets/icones/couleur/personne.svg" alt="" width="24" height="24"><?= e($m['prenom']) ?></summary>
              <form method="post" action="reglages.php#foyer" class="encadre encadre--test">
                <?= champ_csrf() ?>
                <input type="hidden" name="action" value="foyer-ajouter">
                <input type="hidden" name="id" value="<?= $m['id'] ?>">
                <p><?= e($m['prenom']) ?> pourra lire et modifier les listes, le planning, la cave, le congélateur et le garde-manger du foyer. Les articles de ses propres listes, ses repas prévus, ses vins, ses contacts, ses congélateurs et son garde-manger les rejoindront.</p>
                <button type="submit" class="pilule pilule--rouge">Ajouter <?= e($m['prenom']) ?></button>
              </form>
            </details>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    <?php elseif ($seul): ?>
      <p class="petit">Personne d'autre à ajouter pour l'instant.</p>
    <?php endif; ?>
    <?php if (!$seul): ?>
      <details class="foyer__quitter">
        <summary class="mini mini--danger">Quitter ce foyer</summary>
        <form method="post" action="reglages.php#foyer" class="encadre encadre--test">
          <?= champ_csrf() ?>
          <input type="hidden" name="action" value="foyer-quitter">
          <p>Les listes, le planning, la cave, le congélateur et le garde-manger restent au foyer. Tu repartiras avec une liste, un planning, une cave, un congélateur et un garde-manger vides.</p>
          <button type="submit" class="pilule pilule--rouge">Quitter le foyer</button>
        </form>
      </details>
    <?php endif; ?>
  </section>
  <?php endif; ?>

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
      dans MiamMiam. L'étiquette d'une bouteille ou une facture de vin ? Il l'ajoute à la <a class="lien" href="cave.php">cave</a>.
      Il peut aussi lire ta <a class="lien" href="courses.php">liste de courses</a>. Il faut ton propre compte chez l'un des deux.</p>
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
      <details class="mode-emploi">
        <summary>Quelques exemples d'utilisation</summary>
        <p class="petit">Dans Claude ou Mistral, envoie la photo s'il y en a une, puis écris une de ces phrases, à adapter à ta façon.</p>
        <?php foreach (exemples_ia() as $titre => $partie): ?>
          <h3><?= e($titre) ?></h3>
          <?php if ($partie['aide'] !== ''): ?><p class="petit"><?= e($partie['aide']) ?></p><?php endif; ?>
          <ul class="exemples-ia">
            <?php foreach ($partie['exemples'] as [$envoi, $phrase, $suite]): ?>
              <li>
                <div>
                  <?php if ($envoi !== ''): ?><small><?= e($envoi) ?></small><?php endif; ?>
                  <p>«&nbsp;<?= e($phrase) ?>&nbsp;»</p>
                  <?php if ($suite !== ''): ?><p class="petit"><?= e($suite) ?></p><?php endif; ?>
                </div>
                <button type="button" class="mini" data-copier="<?= e($phrase) ?>" data-copie="Phrase copiée" aria-label="Copier la phrase : <?= e($phrase) ?>">Copier</button>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endforeach; ?>
      </details>
    <?php endif; ?>
  </section>

  <?php if ($moi['role'] === 'admin'): ?>
    <section class="carte-blanche carte-blanche--gauche">
      <h2>Administration</h2>
      <p class="liens-admin">
        <a class="bouton bouton--carte" href="membres.php"><img src="assets/icones/couleur/membres.svg" alt="" width="24" height="24"> Membres</a>
        <a class="bouton bouton--carte" href="installation.php"><img src="assets/icones/couleur/cle-molette.svg" alt="" width="24" height="24"> Installation</a>
        <a class="bouton bouton--carte" href="sauvegarde.php"><img src="assets/icones/couleur/cadenas.svg" alt="" width="24" height="24"> Sauvegarde</a>
      </p>
    </section>
  <?php endif; ?>
</main>
<?php fin_page(); ?>
