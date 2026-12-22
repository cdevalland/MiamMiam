<?php
/*
 * Inscription automatique de Claude ou de Mistral (RFC 7591). Rien n'est enregistré : chaque
 * service reçoit toujours le même identifiant, et seules ses adresses de retour sont acceptées.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/oauth.php';

if (!est_post()) {
    header('Allow: POST');
    erreur_oauth('invalid_request', 'Méthode POST attendue.', 405);
}
$d = json_decode((string) file_get_contents('php://input', false, null, 0, 65536), true);
$demandes = is_array($d) && is_array($d['redirect_uris'] ?? null) ? array_filter($d['redirect_uris'], 'is_string') : [];

// On ne garde que les adresses connues ; elles doivent toutes être du même service
$retours = array_values(array_filter($demandes, fn($r) => service_du_retour($r) !== null));
$codes = array_unique(array_map('service_du_retour', $retours));
if (count($codes) !== 1) {
    erreur_oauth('invalid_redirect_uri', 'MiamMiam n\'accepte que Claude et Mistral.');
}
$service = services_ia()[reset($codes)];

// Certains services exigent un « secret client ». Il ne protège rien (voir client_recu) :
// on en donne un seulement pour qu'ils acceptent la réponse. Sans précision, la norme
// suppose la méthode client_secret_basic.
$methode = $d['token_endpoint_auth_method'] ?? 'client_secret_basic';
$secret = $service['secret'] && in_array($methode, ['client_secret_basic', 'client_secret_post'], true);

repondre_json([
    'client_id'                  => $service['client'],
    'client_id_issued_at'        => time(),
    'client_name'                => $service['nom'],
    'redirect_uris'              => $retours,
    'grant_types'                => ['authorization_code', 'refresh_token'],
    'response_types'             => ['code'],
    'token_endpoint_auth_method' => $secret ? $methode : 'none',
    'scope'                      => MM_PORTEE,
] + ($secret ? ['client_secret' => bin2hex(random_bytes(24)), 'client_secret_expires_at' => 0] : []), 201);
