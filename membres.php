<?php
/*
 * Page Membres (administrateurs seulement) : la liste des adresses autorisées.
 * Ajouter un membre, changer son rôle, le désactiver (il est déconnecté partout).
 */
require __DIR__ . '/inc/init.php';

$moi = exiger_admin();
$tU = table('utilisateurs');
$erreur = '';
$ok = isset($_GET['bienvenue']) ? 'Bienvenue ! Tu es administrateur. Ajoute ici les membres de la famille.' : '';
$mailTest = null;

if (est_post()) {
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if (!csrf_ok()) {
        $erreur = 'La page a expiré. Merci de recommencer.';
    } elseif ($action === 'ajouter') {
        $prenom = trim((string) ($_POST['prenom'] ?? ''));
        $mail = mail_propre((string) ($_POST['email'] ?? ''));
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'membre';
        $st = bdd()->prepare("SELECT COUNT(*) FROM $tU WHERE email = ?");
        $st->execute([$mail]);
        if ($prenom === '' || mb_strlen($prenom) > 60) {
            $erreur = 'Le prénom est obligatoire (60 caractères au plus).';
        } elseif ($mail === '') {
            $erreur = 'Cette adresse mail n\'a pas l\'air complète.';
        } elseif ((int) $st->fetchColumn() > 0) {
            $erreur = 'Cette adresse est déjà dans la liste.';
        } else {
            bdd()->prepare("INSERT INTO $tU (email, prenom, role, cree_le) VALUES (?, ?, ?, ?)")
                ->execute([$mail, $prenom, $role, maintenant()]);
            $ok = "$prenom peut maintenant se connecter avec $mail.";
            if (!empty($_POST['inviter'])) {
                $mailTest = envoyer_mail($mail, 'Bienvenue dans MiamMiam',
                    "Bonjour $prenom,\n\n{$moi['prenom']} t'a ouvert l'accès à MiamMiam, le livre de recettes de la famille.\n\n"
                    . "Pour te connecter, va sur " . url_site() . "connexion.php et tape cette adresse mail : $mail\n"
                    . "Tu recevras un lien de connexion. Pas de mot de passe à retenir !\n\nMiamMiam");
                $ok .= ' Un mail d\'invitation est parti.';
            }
        }
    } elseif ($id === $moi['id'] && in_array($action, ['desactiver', 'role'], true)) {
        $erreur = 'Tu ne peux pas te désactiver ni te retirer le rôle d\'administrateur toi-même.';
    } elseif ($action === 'desactiver') {
        bdd()->prepare("UPDATE $tU SET actif = 0 WHERE id = ?")->execute([$id]);
        fermer_tous_appareils($id);
        $ok = 'Membre désactivé et déconnecté de tous ses appareils.';
    } elseif ($action === 'activer') {
        bdd()->prepare("UPDATE $tU SET actif = 1 WHERE id = ?")->execute([$id]);
        $ok = 'Membre réactivé : il peut de nouveau se connecter.';
    } elseif ($action === 'role') {
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'membre';
        bdd()->prepare("UPDATE $tU SET role = ? WHERE id = ?")->execute([$role, $id]);
        $ok = $role === 'admin' ? 'Ce membre est maintenant administrateur.' : 'Ce membre n\'est plus administrateur.';
    } elseif ($action === 'prenom') {
        $prenom = trim((string) ($_POST['prenom'] ?? ''));
        if ($prenom === '' || mb_strlen($prenom) > 60) {
            $erreur = 'Le prénom est obligatoire (60 caractères au plus).';
        } else {
            bdd()->prepare("UPDATE $tU SET prenom = ? WHERE id = ?")->execute([$prenom, $id]);
            $ok = 'Prénom modifié.';
        }
    }
}

$membres = bdd()->query("SELECT id, email, prenom, role, actif, derniere_connexion FROM $tU ORDER BY actif DESC, prenom")->fetchAll();

debut_page(['titre' => 'Membres', 'retour' => 'reglages.php']);
?>
<main class="page">
  <h1 class="titre-page"><img src="assets/icones/couleur/membres.svg" alt="" width="40" height="40"> Membres de la famille</h1>
  <p class="intro">Seules les adresses de cette liste peuvent se connecter. Un membre désactivé est
    déconnecté tout de suite de tous ses appareils.</p>

  <?php if ($erreur): ?><?= encadre($erreur, 'erreur') ?><?php endif; ?>
  <?php if ($ok): ?><?= encadre($ok) ?><?php endif; ?>
  <?php if ($mailTest): ?>
    <div class="encadre encadre--test"><strong>Mode test : le mail n'est pas envoyé.</strong>
      <pre><?= e("À : {$mailTest['a']}\nSujet : {$mailTest['sujet']}\n\n{$mailTest['texte']}") ?></pre></div>
  <?php endif; ?>

  <ul class="membres">
    <?php foreach ($membres as $m): $estMoi = (int) $m['id'] === $moi['id']; ?>
      <li class="membre<?= $m['actif'] ? '' : ' membre--inactif' ?>">
        <div class="membre__qui">
          <form method="post" class="membre__prenom">
            <?= champ_csrf() ?>
            <input type="hidden" name="action" value="prenom">
            <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
            <label class="visuellement-cache" for="prenom-<?= (int) $m['id'] ?>">Prénom</label>
            <input id="prenom-<?= (int) $m['id'] ?>" type="text" name="prenom" value="<?= e($m['prenom']) ?>" maxlength="60" required>
            <button type="submit" class="mini">OK</button>
          </form>
          <span class="membre__mail"><?= e($m['email']) ?></span>
          <span class="membre__etiquettes">
            <span class="etiquette etiquette--<?= $m['role'] === 'admin' ? 'admin' : 'membre' ?>"><?= $m['role'] === 'admin' ? 'Administrateur' : 'Membre' ?></span>
            <?php if (!$m['actif']): ?><span class="etiquette">Désactivé</span><?php endif; ?>
            <?php if ($estMoi): ?><span class="etiquette">C'est toi</span><?php endif; ?>
            <span class="petit"><?= $m['derniere_connexion'] ? 'Connecté le ' . e(date('d/m/Y', strtotime($m['derniere_connexion']))) : 'Jamais connecté' ?></span>
          </span>
        </div>
        <?php if (!$estMoi): ?>
          <div class="membre__actions">
            <?php if ($m['actif']): ?>
              <form method="post">
                <?= champ_csrf() ?>
                <input type="hidden" name="action" value="role">
                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                <input type="hidden" name="role" value="<?= $m['role'] === 'admin' ? 'membre' : 'admin' ?>">
                <button type="submit" class="mini"><?= $m['role'] === 'admin' ? 'Retirer admin' : 'Nommer admin' ?></button>
              </form>
            <?php endif; ?>
            <form method="post">
              <?= champ_csrf() ?>
              <input type="hidden" name="action" value="<?= $m['actif'] ? 'desactiver' : 'activer' ?>">
              <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
              <button type="submit" class="mini<?= $m['actif'] ? ' mini--danger' : '' ?>"><?= $m['actif'] ? 'Désactiver' : 'Réactiver' ?></button>
            </form>
          </div>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>

  <section class="carte-blanche carte-blanche--gauche">
    <h2>Ajouter un membre</h2>
    <form method="post" class="formulaire formulaire--grille">
      <?= champ_csrf() ?>
      <input type="hidden" name="action" value="ajouter">
      <label class="champ"><span>Prénom</span><input type="text" name="prenom" required maxlength="60"></label>
      <label class="champ"><span>Adresse mail</span><input type="email" name="email" required></label>
      <fieldset class="champ champ--choix">
        <legend>Rôle</legend>
        <label><input type="radio" name="role" value="membre" checked> Membre</label>
        <label><input type="radio" name="role" value="admin"> Administrateur</label>
      </fieldset>
      <label class="case-a-cocher"><input type="checkbox" name="inviter" value="1" checked> Lui envoyer un mail d'invitation</label>
      <button type="submit" class="gros-bouton">Ajouter</button>
    </form>
  </section>
</main>
<?php fin_page(); ?>
