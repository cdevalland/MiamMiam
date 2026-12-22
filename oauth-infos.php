<?php
/*
 * Informations lues par Claude ou Mistral avant de se connecter (voir inc/oauth.php et .htaccess).
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/oauth.php';

match ((string) ($_GET['quoi'] ?? '')) {
    'serveur'   => repondre_json(infos_serveur(), 200, true),
    'ressource' => repondre_json(infos_ressource(), 200, true),
    'cles'      => repondre_json(['keys' => []], 200, true),
    default     => repondre_json(['error' => 'not_found'], 404),
};
