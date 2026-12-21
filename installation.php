<?php
/*
 * Page d'installation : crée et met à jour les tables mm_… de la base,
 * puis crée le premier administrateur.
 *
 * Accès : libre tant qu'aucun administrateur n'existe (première installation),
 * ensuite réservé aux administrateurs connectés.
 * Pour créer le premier administrateur, il faut taper le mot de passe de la base
 * MySQL (celui de config.php) : cela prouve qu'on est bien le propriétaire du site.
 */
require __DIR__ . '/inc/init.php';

if (empty($mm_config['db'])) {
    page_erreur('config.php est absent du serveur. Voir la page verification.php et le fichier installation.md.', 'Installation');
}
try {
    bdd();
} catch (Throwable $ex) {
    page_erreur('Connexion à la base impossible. Ouvrir verification.php pour voir ce qui ne va pas.', 'Installation');
}

function nb_admins(): int
{
    try {
        return (int) bdd()->query('SELECT COUNT(*) FROM ' . table('utilisateurs') . " WHERE role = 'admin' AND actif = 1")->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}

$premiere = nb_admins() === 0;
if (!$premiere) {
    exiger_admin();
}

$messages = [];
$erreur = '';

if (est_post()) {
    if (!csrf_ok()) {
        $erreur = 'La page a expiré. Merci de recommencer.';
    } elseif (($_POST['action'] ?? '') === 'maj') {
        try {
            $faites = appliquer_schema();
            $messages = $faites ?: ['La base était déjà à jour.'];
        } catch (Throwable $ex) {
            $erreur = 'Une étape a échoué : ' . $ex->getMessage();
        }
    } elseif (($_POST['action'] ?? '') === 'admin' && $premiere && schema_a_jour()) {
        $prenom = trim((string) ($_POST['prenom'] ?? ''));
        $mail = mail_propre((string) ($_POST['email'] ?? ''));
        $mdp = (string) ($_POST['mdp'] ?? '');
        if ($prenom === '' || mb_strlen($prenom) > 60) {
            $erreur = 'Le prénom est obligatoire (60 caractères au plus).';
        } elseif ($mail === '') {
            $erreur = 'Cette adresse mail n\'a pas l\'air complète.';
        } elseif (!hash_equals((string) $mm_config['db']['mot_de_passe'], $mdp)) {
            sleep(2); // freine les essais au hasard
            $erreur = 'Ce n\'est pas le mot de passe de la base indiqué dans config.php.';
        } else {
            $st = bdd()->prepare('SELECT id FROM ' . table('utilisateurs') . ' WHERE email = ?');
            $st->execute([$mail]);
            $id = $st->fetchColumn();
            if ($id) {
                bdd()->prepare('UPDATE ' . table('utilisateurs') . " SET role = 'admin', actif = 1, prenom = ? WHERE id = ?")->execute([$prenom, $id]);
            } else {
                bdd()->prepare('INSERT INTO ' . table('utilisateurs') . " (email, prenom, role, cree_le) VALUES (?, ?, 'admin', ?)")
                    ->execute([$mail, $prenom, maintenant()]);
                $id = bdd()->lastInsertId();
            }
            ouvrir_appareil((int) $id);
            aller('membres.php?bienvenue');
        }
    }
}

$base = version_schema_base();
$etapes = etapes_schema();
$premiere = nb_admins() === 0;

debut_page(['titre' => 'Installation', 'retour' => './']);
?>
<main class="page page--etroite">
  <div class="carte-blanche">
    <img class="carte-blanche__icone" src="assets/icones/couleur/cle-molette.svg" alt="" width="64" height="64">
    <h1>Installation</h1>

    <?php if ($erreur): ?><?= encadre($erreur, 'erreur') ?><?php endif; ?>
    <?php foreach ($messages as $m): ?><?= encadre($m) ?><?php endforeach; ?>

    <h2>1. Tables de la base</h2>
    <ul class="liste-etat">
      <?php foreach ($etapes as $num => $et): ?>
        <li><?= $num <= $base ? '✅' : '⏳' ?> Étape <?= $num ?> : <?= e($et['titre']) ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($base < version_schema_code()): ?>
      <form method="post" class="formulaire">
        <?= champ_csrf() ?>
        <input type="hidden" name="action" value="maj">
        <button type="submit" class="gros-bouton">Créer / mettre à jour les tables</button>
      </form>
    <?php else: ?>
      <p class="petit">La base est à jour (étape <?= $base ?>).</p>
    <?php endif; ?>

    <h2>2. Premier administrateur</h2>
    <?php if (!$premiere): ?>
      <p class="petit">✅ Un administrateur existe déjà. Les membres se gèrent depuis la page
        <a class="lien" href="membres.php">Membres</a>.</p>
    <?php elseif ($base < version_schema_code()): ?>
      <p class="petit">Créer d'abord les tables (étape 1).</p>
    <?php else: ?>
      <p>Tu seras connecté tout de suite sur cet appareil. Pour prouver que tu es le propriétaire
        du site, tape le mot de passe de la base MySQL, celui que tu as mis dans <code>config.php</code>.</p>
      <form method="post" class="formulaire">
        <?= champ_csrf() ?>
        <input type="hidden" name="action" value="admin">
        <label class="champ"><span>Prénom</span>
          <input type="text" name="prenom" required maxlength="60" autocomplete="given-name" value="<?= e($_POST['prenom'] ?? '') ?>"></label>
        <label class="champ"><span>Adresse mail</span>
          <input type="email" name="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>"></label>
        <label class="champ"><span>Mot de passe de la base MySQL</span>
          <input type="password" name="mdp" required autocomplete="off"></label>
        <button type="submit" class="gros-bouton">Créer l'administrateur</button>
      </form>
    <?php endif; ?>
  </div>
</main>
<?php fin_page(); ?>
