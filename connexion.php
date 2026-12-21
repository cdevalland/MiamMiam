<?php
/*
 * Connexion par lien magique ou code à 6 chiffres (voir inc/auth.php).
 */
require __DIR__ . '/inc/init.php';

$etape = 'mail';     // mail | code | lien
$erreur = '';
$mailTest = null;    // mail affiché à l'écran en mode test seulement
$lien = (string) ($_GET['jeton'] ?? $_POST['jeton'] ?? '');
$mailAttente = (string) ($_COOKIE['miammiam_attente'] ?? '');

if (version_schema_base() === 0) {
    page_erreur('Le site n\'est pas encore installé : ouvrir d\'abord la page installation.php.', 'Connexion');
}

if (est_post()) {
    $action = (string) ($_POST['action'] ?? '');
    if (!csrf_ok()) {
        $erreur = 'La page a expiré. Merci de recommencer.';
        $etape = $action === 'lien' ? 'lien' : 'mail';
    } elseif ($action === 'demande') {
        $mail = mail_propre((string) ($_POST['email'] ?? ''));
        if ($mail === '') {
            $erreur = 'Cette adresse mail n\'a pas l\'air complète.';
        } else {
            $mailTest = demander_connexion($mail);
            poser_cookie('miammiam_attente', $mail, 20 * 60);
            $mailAttente = $mail;
            $etape = 'code';
        }
    } elseif ($action === 'code') {
        $mail = (string) ($_POST['email'] ?? '');
        $id = verifier_code($mail, (string) ($_POST['code'] ?? ''));
        if ($id) {
            ouvrir_appareil($id);
            poser_cookie('miammiam_attente', '', -1);
            apres_connexion();
        }
        $erreur = 'Ce code ne marche pas : il est faux, a déjà servi ou a plus de 15 minutes.';
        $mailAttente = mail_propre($mail) ?: $mailAttente;
        $etape = 'code';
    } elseif ($action === 'lien') {
        $id = verifier_lien($lien);
        if ($id) {
            ouvrir_appareil($id);
            poser_cookie('miammiam_attente', '', -1);
            apres_connexion();
        }
        $erreur = 'Ce lien ne marche plus : il a déjà servi ou a plus de 15 minutes. Demande un nouveau mail.';
        $etape = 'mail';
    }
} elseif ($lien !== '') {
    // Le lien du mail : on demande un clic pour ne pas « consommer » le lien
    // si un antivirus de messagerie ouvre le lien tout seul.
    $etape = 'lien';
} elseif (isset($_GET['code'])) {
    $etape = 'code';
} elseif (utilisateur_connecte()) {
    apres_connexion();
}

debut_page(['titre' => 'Connexion', 'retour' => './']);
?>
<main class="page page--etroite">
  <div class="carte-blanche">
    <img class="carte-blanche__icone" src="assets/icones/couleur/<?= $etape === 'mail' ? 'cle' : 'enveloppe' ?>.svg" alt="" width="64" height="64">

    <?php if ($erreur): ?><?= encadre($erreur, 'erreur') ?><?php endif; ?>

    <?php if ($etape === 'lien'): ?>
      <h1>Bienvenue !</h1>
      <p>Touche le bouton pour te connecter sur cet appareil.</p>
      <form method="post" action="connexion.php" class="formulaire">
        <?= champ_csrf() ?>
        <input type="hidden" name="action" value="lien">
        <input type="hidden" name="jeton" value="<?= e($lien) ?>">
        <button type="submit" class="gros-bouton">Me connecter</button>
      </form>

    <?php elseif ($etape === 'code'): ?>
      <h1>Regarde tes mails</h1>
      <p>Si cette adresse est autorisée, un mail vient de partir. Il contient un lien et un code
        à 6 chiffres, valables 15 minutes.</p>
      <p class="petit">Tu peux cliquer sur le lien, ou taper le code ici. Sur iPhone, si tu utilises
        l'icône MiamMiam de l'écran d'accueil, tape plutôt le code.</p>
      <?php if (retour_attendu()): ?>
        <?= encadre('Tu es en train de relier Claude à MiamMiam : tape le code ici, dans cette fenêtre, plutôt que d\'ouvrir le lien du mail.') ?>
      <?php endif; ?>

      <?php if ($mailTest): ?>
        <div class="encadre encadre--test">
          <strong>Mode test : le mail n'est pas envoyé.</strong>
          <pre><?= e("À : {$mailTest['a']}\nSujet : {$mailTest['sujet']}\n\n{$mailTest['texte']}") ?></pre>
        </div>
      <?php endif; ?>

      <form method="post" action="connexion.php" class="formulaire">
        <?= champ_csrf() ?>
        <input type="hidden" name="action" value="code">
        <label class="champ">
          <span>Adresse mail</span>
          <input type="email" name="email" value="<?= e($mailAttente) ?>" required autocomplete="email">
        </label>
        <label class="champ">
          <span>Code à 6 chiffres</span>
          <input class="champ__code" type="text" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
                 autocomplete="one-time-code" required autofocus placeholder="123456">
        </label>
        <button type="submit" class="gros-bouton">Valider le code</button>
      </form>
      <p class="petit"><a class="lien" href="connexion.php">Rien reçu ? Redemander un mail</a></p>

    <?php else: ?>
      <h1>Connexion</h1>
      <p>Pas de mot de passe : tape ton adresse mail, et MiamMiam t'envoie un lien pour te connecter.</p>
      <form method="post" action="connexion.php" class="formulaire">
        <?= champ_csrf() ?>
        <input type="hidden" name="action" value="demande">
        <label class="champ">
          <span>Adresse mail</span>
          <input type="email" name="email" value="<?= e($mailAttente) ?>" required autocomplete="email" autofocus placeholder="prenom@exemple.fr">
        </label>
        <button type="submit" class="gros-bouton">Recevoir mon lien</button>
      </form>
      <p class="petit"><a class="lien" href="connexion.php?code">J'ai déjà reçu un code</a></p>
    <?php endif; ?>
  </div>
</main>
<?php fin_page(); ?>
