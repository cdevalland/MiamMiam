<?php
/*
 * « Autoriser Claude à utiliser MiamMiam ? » Claude envoie la personne sur cette page
 * quand elle ajoute le connecteur (voir inc/oauth.php).
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/oauth.php';

// Cette page ne doit jamais être affichée à l'intérieur d'un autre site
header('X-Frame-Options: DENY');
header("Content-Security-Policy: frame-ancestors 'none'");
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$source = est_post() ? $_POST : $_GET;
$p = fn(string $k): string => is_string($source[$k] ?? null) ? $source[$k] : '';

$clientId = $p('client_id');
$redirection = $p('redirect_uri');
if (!client_accepte($clientId) || !in_array($redirection, MM_RETOURS_CLAUDE, true)) {
    // Adresse de retour inconnue : on ne renvoie surtout pas la personne là-bas
    http_response_code(400);
    page_erreur('Cette demande de connexion ne vient pas de Claude, ou elle est incomplète. Pour relier Claude à MiamMiam, suis les étapes de la page Réglages.', 'Connecteur Claude');
}

/** Renvoie la personne chez Claude, avec un code ou une erreur. */
$retourClaude = function (array $params) use ($redirection, $p): never {
    if ($p('state') !== '') {
        $params['state'] = $p('state');
    }
    aller($redirection . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
};

if ($p('response_type') !== 'code') {
    $retourClaude(['error' => 'unsupported_response_type']);
}
if ($p('code_challenge_method') !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/', $p('code_challenge'))) {
    $retourClaude(['error' => 'invalid_request', 'error_description' => 'PKCE S256 required']);
}
if (!ressource_acceptee($p('resource'))) {
    $retourClaude(['error' => 'invalid_target']);
}

$moi = utilisateur_connecte();
if (!$moi) {
    if (est_post()) {
        page_erreur('Ta connexion à MiamMiam s\'est fermée entre-temps. Recommence depuis Claude.', 'Connecteur Claude');
    }
    retenir_retour('autoriser.php?' . ($_SERVER['QUERY_STRING'] ?? ''));
    aller('connexion.php');
}
if (!schema_a_jour()) {
    page_erreur('MiamMiam attend une mise à jour de sa base : un administrateur doit d\'abord ouvrir la page Installation.', 'Connecteur Claude');
}

$erreur = '';
if (est_post()) {
    if (!csrf_ok()) {
        $erreur = 'La page a expiré. Merci de toucher à nouveau le bouton.';
    } elseif ($p('choix') === 'oui') {
        $retourClaude(['code' => autorisation_creer($moi['id'], $clientId, $redirection, $p('code_challenge'))]);
    } else {
        $retourClaude(['error' => 'access_denied']);
    }
}

debut_page(['titre' => 'Connecteur Claude', 'retour' => './']);
?>
<main class="page page--etroite">
  <div class="carte-blanche">
    <img class="carte-blanche__icone" src="assets/icones/couleur/lien.svg" alt="" width="64" height="64">
    <?php if ($erreur): ?><?= encadre($erreur, 'erreur') ?><?php endif; ?>
    <h1>Relier Claude à MiamMiam ?</h1>
    <p>Claude pourra, au nom de <strong><?= e($moi['prenom']) ?></strong> :</p>
    <ul class="liste-droits">
      <li>créer des recettes dans tes recettes ;</li>
      <li>chercher parmi les recettes que tu peux voir ;</li>
      <li>lire la liste des libellés.</li>
    </ul>
    <p class="petit">Il ne pourra ni modifier ni supprimer une recette. Tu peux couper cette connexion
      à tout moment dans Réglages. Tu vas revenir sur <strong><?= e((string) parse_url($redirection, PHP_URL_HOST)) ?></strong>.</p>
    <form method="post" action="autoriser.php" class="formulaire">
      <?= champ_csrf() ?>
      <?php foreach (['response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'resource'] as $k): ?>
        <input type="hidden" name="<?= $k ?>" value="<?= e($p($k)) ?>">
      <?php endforeach; ?>
      <button type="submit" name="choix" value="oui" class="gros-bouton">Autoriser Claude</button>
      <button type="submit" name="choix" value="non" class="mini">Refuser</button>
    </form>
  </div>
</main>
<?php fin_page(); ?>
