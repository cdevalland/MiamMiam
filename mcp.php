<?php
/*
 * Connecteur IA : l'adresse à ajouter dans Claude ou Mistral (protocole MCP, « Streamable HTTP »).
 * Chaque appel est un message JSON-RPC envoyé en POST, avec le jeton du membre.
 * L'autorisation est dans inc/oauth.php, les outils dans inc/connecteur.php.
 */
ini_set('display_errors', '0'); // un avertissement PHP casserait la réponse JSON
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';
require __DIR__ . '/inc/oauth.php';
require __DIR__ . '/inc/connecteur.php';
require __DIR__ . '/inc/connecteur-cave.php';
require __DIR__ . '/inc/connecteur-courses.php';

const MM_VERSIONS_MCP = ['2025-11-25', '2025-06-18', '2025-03-26'];

/** Erreur au format JSON-RPC. */
function erreur_rpc(mixed $id, int $code, string $message, int $http = 200): never
{
    repondre_json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]], $http);
}

// Un navigateur ne doit pas pouvoir appeler le connecteur depuis un autre site
$origine = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origine !== '' && !in_array($origine, array_merge(...array_column(services_ia(), 'origines')), true)) {
    erreur_rpc(null, -32600, 'Origine refusée.', 403);
}

$jeton = jeton_recu();
try {
    $moi = $jeton === '' ? null : membre_du_jeton($jeton);
} catch (PDOException $ex) {
    error_log('MiamMiam, mcp : ' . $ex->getMessage());
    erreur_rpc(null, -32603, 'La base de MiamMiam ne répond pas, ou attend une mise à jour (page Installation).', 503);
}
if (!$moi) {
    header('WWW-Authenticate: Bearer ' . ($jeton !== '' ? 'error="invalid_token", ' : '')
        . 'resource_metadata="' . url_site() . '.well-known/oauth-protected-resource", scope="' . MM_PORTEE . '"');
    erreur_rpc(null, -32001, 'Connexion à MiamMiam nécessaire.', 401);
}
if (!est_post()) {
    header('Allow: POST');
    erreur_rpc(null, -32600, 'Méthode POST attendue.', 405);
}

$corps = (string) file_get_contents('php://input', false, null, 0, 1_000_001);
if (strlen($corps) > 1_000_000) {
    erreur_rpc(null, -32600, 'Message trop long.', 413);
}
$m = json_decode($corps, true);
if (!is_array($m)) {
    erreur_rpc(null, -32700, 'JSON illisible.', 400);
}
if (($m['jsonrpc'] ?? '') !== '2.0' || !is_string($m['method'] ?? null)) {
    // Une réponse à une demande du serveur (il n'en fait pas), ou un message invalide
    if (array_key_exists('result', $m) || array_key_exists('error', $m)) {
        http_response_code(202);
        exit;
    }
    erreur_rpc(null, -32600, 'Message JSON-RPC invalide.', 400);
}
if (!array_key_exists('id', $m)) {
    http_response_code(202); // notification : rien à répondre
    exit;
}

$id = $m['id'];
$params = is_array($m['params'] ?? null) ? $m['params'] : [];
$repondre = fn(array|stdClass $resultat) => repondre_json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultat]);

switch ($m['method']) {
    case 'initialize':
        $v = $params['protocolVersion'] ?? '';
        $repondre([
            'protocolVersion' => in_array($v, MM_VERSIONS_MCP, true) ? $v : MM_VERSIONS_MCP[0],
            'capabilities'    => ['tools' => new stdClass()],
            'serverInfo'      => ['name' => 'miammiam', 'title' => 'MiamMiam', 'version' => MM_VERSION,
                'icons' => [['src' => url_site() . 'assets/icones/apple-touch-icon.png', 'mimeType' => 'image/png']]],
            'instructions'    => consignes_claude(),
        ]);

    case 'ping':
        $repondre(new stdClass());

    case 'tools/list':
        $repondre(['tools' => outils_claude()]);

    case 'tools/call':
        $nom = is_string($params['name'] ?? null) ? $params['name'] : '';
        if (!in_array($nom, array_column(outils_claude(), 'name'), true)) {
            erreur_rpc($id, -32602, 'Outil inconnu.');
        }
        try {
            $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
            $texte = outil_executer($nom, $args, $moi);
            $repondre(['content' => [['type' => 'text', 'text' => $texte]], 'isError' => false]);
        } catch (Throwable $ex) {
            // Les PDOException sont aussi des RuntimeException : leur message reste dans le journal
            $lisible = get_class($ex) === RuntimeException::class;
            if (!$lisible) {
                error_log('MiamMiam, mcp ' . $nom . ' : ' . $ex->getMessage());
            }
            $repondre(['content' => [['type' => 'text', 'text' => $lisible ? $ex->getMessage()
                : 'Erreur dans MiamMiam : rien n\'a été enregistré.']], 'isError' => true]);
        }

    default:
        erreur_rpc($id, -32601, 'Méthode inconnue.');
}
