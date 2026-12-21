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

// Le serveur a-t-il le droit d'aller lire d'autres sites ? Ce test peut être long : la page
// s'affiche d'abord, puis le demande à part (verification.php?site=…), si on est connecté.
$sites = ['marmiton' => 'https://www.marmiton.org/', 'schema' => 'https://schema.org/'];
$connecte = utilisateur_connecte() !== null;
if (isset($_GET['site'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $adresse = $sites[(string) $_GET['site']] ?? null;
    if (!$connecte || !$adresse) {
        http_response_code(403);
        exit('{}');
    }
    $debut = microtime(true);
    $s = fn(float $t) => number_format($t, 1, ',', '') . ' s';
    try {
        $r = telecharger($adresse, MM_IMPORT_MAX_PAGE);
        $t = $r['temps'];
        $rep = ['ok' => true, 'detail' => 'Lu en ' . $s(microtime(true) - $debut) . ' : recherche du nom ' . $s($t['nom'])
            . ', connexion ' . $s($t['connexion']) . ', attente de la réponse ' . $s($t['attente'])
            . ', réception ' . $s($t['reception']) . ' (' . round(strlen($r['corps']) / 1024) . ' Ko)'];
    } catch (RuntimeException $ex) {
        $rep = ['ok' => false, 'detail' => $ex->getMessage() . ' (après ' . $s(microtime(true) - $debut) . ')'];
    }
    echo json_encode($rep, JSON_UNESCAPED_UNICODE);
    exit;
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
    <?php foreach ($sites as $code => $adresse): $hote = parse_url($adresse, PHP_URL_HOST); ?>
      <li<?= $connecte ? ' data-site="' . e($code) . '"' : '' ?>><b><span><?= $connecte ? '⏳' : '➖' ?></span> Lecture d'un autre site : <?= e($hote) ?></b>
        <small><?= $connecte ? 'Test en cours…' : 'Connecte-toi, puis recharge cette page pour lancer ce test.' ?></small></li>
    <?php endforeach; ?>
  </ul>
  <p><a href="./">← Retour à l'accueil</a></p>
</main>
<script>
document.querySelectorAll('[data-site]').forEach(async (li) => {
  let r;
  try {
    r = await (await fetch('verification.php?site=' + li.dataset.site)).json();
  } catch (e) {
    r = { ok: false, detail: 'Le serveur n\'a pas répondu à ce test.' };
  }
  li.querySelector('span').textContent = r.ok ? '✅' : '❌';
  li.querySelector('small').textContent = r.detail || 'Test refusé : recharge la page.';
});
</script>
</body>
</html>
