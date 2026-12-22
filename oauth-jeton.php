<?php
/*
 * Claude ou Mistral échange ici son code, ou son jeton de renouvellement, contre un jeton d'accès
 * (voir inc/oauth.php).
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/oauth.php';

if (!est_post()) {
    header('Allow: POST');
    erreur_oauth('invalid_request', 'Méthode POST attendue.', 405);
}
$p = fn(string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
$client = client_recu($p('client_id'));

if (!ressource_acceptee($p('resource'))) {
    erreur_oauth('invalid_target', 'Cette ressource n\'est pas le connecteur MiamMiam.');
}
try {
    $jetons = match ($p('grant_type')) {
        'authorization_code' => echanger_code($p('code'), $client, $p('redirect_uri'), $p('code_verifier')),
        'refresh_token'      => renouveler_jetons($p('refresh_token'), $client),
        default              => erreur_oauth('unsupported_grant_type', 'Type de demande inconnu.'),
    };
} catch (PDOException $ex) {
    error_log('MiamMiam, oauth-jeton : ' . $ex->getMessage());
    erreur_oauth('server_error', 'La base de données ne répond pas.', 503);
}
if (!$jetons) {
    erreur_oauth('invalid_grant', 'Autorisation expirée ou déjà utilisée : relier à nouveau MiamMiam.');
}
repondre_json($jetons);
