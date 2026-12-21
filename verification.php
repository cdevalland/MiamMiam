<?php
/*
 * Page de vérification de l'installation : config.php présent, connexion MySQL.
 * N'affiche jamais d'identifiant ni de mot de passe.
 */
require __DIR__ . '/inc/init.php';
require_once __DIR__ . '/inc/bdd.php';
require_once __DIR__ . '/inc/recettes.php';
require_once __DIR__ . '/inc/import.php';

$tests = [];

$config_ok = is_file(__DIR__ . '/config.php');
$tests[] = ['Fichier config.php présent sur le serveur', $config_ok,
    $config_ok ? '' : 'Copier config.sample.php en config.php, le remplir, puis l\'envoyer avec FileZilla.'];

$rempli = $config_ok && ($mm_config['db']['mot_de_passe'] ?? 'A_REMPLIR') !== 'A_REMPLIR';
if ($config_ok) {
    $tests[] = ['Mot de passe MySQL renseigné', $rempli, $rempli ? '' : 'Le mot de passe est encore « A_REMPLIR ».'];
}

if ($rempli) {
    try {
        $version = (string) bdd()->query('SELECT VERSION()')->fetchColumn();
        $tests[] = ['Connexion à la base MySQL', true, 'MySQL ' . $version];
    } catch (Throwable $ex) {
        $code = $ex instanceof PDOException ? (int) ($ex->errorInfo[1] ?? $ex->getCode()) : 0;
        $aide = [
            1045 => 'Utilisateur ou mot de passe refusé.',
            1044 => 'Cet utilisateur n\'a pas accès à cette base.',
            1049 => 'Nom de base inconnu.',
            2002 => 'Serveur MySQL injoignable : vérifier le nom du serveur.',
            2005 => 'Nom de serveur MySQL inconnu.',
        ][$code] ?? 'Erreur inattendue.';
        $tests[] = ['Connexion à la base MySQL', false, $aide . ($code ? " (code $code)" : '')];
    }
}

$tests[] = ['Version de PHP', version_compare(PHP_VERSION, '8.1', '>='), 'PHP ' . PHP_VERSION . ' (8.1 minimum)'];
$tests[] = ['Extension PDO MySQL', extension_loaded('pdo_mysql'), ''];
$tests[] = ['Extensions pour l\'import de recettes (curl, dom, gd)', extension_loaded('curl') && extension_loaded('dom') && extension_loaded('gd'), ''];

// Le serveur a-t-il le droit d'aller lire d'autres sites ? (seulement pour une personne connectée)
if (utilisateur_connecte()) {
    try {
        telecharger('https://schema.org/Recipe', 2 * 1024 * 1024);
        $tests[] = ['Lecture d\'un autre site (import depuis un lien)', true, ''];
    } catch (RuntimeException $ex) {
        $tests[] = ['Lecture d\'un autre site (import depuis un lien)', false,
            $ex->getMessage() . ' Si cela dure, demander au support OVH d\'ouvrir les connexions sortantes (ports 80 et 443).'];
    }
} else {
    $tests[] = ['Lecture d\'un autre site : non testée', true, 'Connecte-toi, puis recharge cette page pour lancer ce test.'];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Vérification — MiamMiam</title>
<link rel="icon" type="image/png" href="assets/icones/favicon.png">
<link rel="stylesheet" href="assets/css/miammiam.css?v=<?= MM_VERSION ?>">
<style>
  .verif { max-width: 640px; margin: 0 auto; padding: 28px 20px; }
  .verif ul { list-style: none; padding: 0; display: grid; gap: 12px; }
  .verif li { background: var(--carte); border-radius: 18px; padding: 14px 18px; box-shadow: 0 4px 0 var(--trait); }
  .verif b { display: block; }
  .verif small { color: var(--doux); }
</style>
</head>
<body>
<main class="verif">
  <h1>Vérification de l'installation</h1>
  <ul>
    <?php foreach ($tests as [$titre, $ok, $detail]): ?>
      <li><b><?= $ok ? '✅' : '❌' ?> <?= e($titre) ?></b><?php if ($detail !== ''): ?><small><?= e($detail) ?></small><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
  <p><a href="./">← Retour à l'accueil</a></p>
</main>
</body>
</html>
