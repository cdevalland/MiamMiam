<?php
/*
 * Inscription automatique de Claude (RFC 7591). Rien n'est enregistré : tout le monde reçoit
 * le même identifiant, et seules les adresses de retour de Claude sont acceptées.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/oauth.php';

if (!est_post()) {
    header('Allow: POST');
    erreur_oauth('invalid_request', 'Méthode POST attendue.', 405);
}
$d = json_decode((string) file_get_contents('php://input', false, null, 0, 65536), true);
$retours = is_array($d) ? ($d['redirect_uris'] ?? null) : null;
if (!is_array($retours) || !$retours || array_filter($retours, fn($r) => !in_array($r, MM_RETOURS_CLAUDE, true))) {
    erreur_oauth('invalid_redirect_uri', 'MiamMiam n\'accepte que Claude (claude.ai).');
}
repondre_json([
    'client_id'                  => MM_CLIENT_CLAUDE,
    'client_id_issued_at'        => time(),
    'client_name'                => 'Claude',
    'redirect_uris'              => array_values($retours),
    'grant_types'                => ['authorization_code', 'refresh_token'],
    'response_types'             => ['code'],
    'token_endpoint_auth_method' => 'none',
    'scope'                      => MM_PORTEE,
], 201);
