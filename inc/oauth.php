<?php
/*
 * Autorisation du connecteur, pour Claude et Mistral (OAuth 2.1, avec PKCE).
 * Les commentaires parlent de Claude ; Mistral suit le même parcours.
 *
 * 1. Claude appelle mcp.php sans jeton : réponse 401, avec l'adresse des informations
 *    à lire (.well-known/…, servies par oauth-infos.php).
 * 2. Claude envoie la personne sur autoriser.php. Elle se connecte à MiamMiam si besoin,
 *    puis accepte. Claude reçoit un code valable 5 minutes, une seule fois.
 * 3. Claude échange ce code (oauth-jeton.php) contre un jeton d'accès d'une heure
 *    et un jeton de renouvellement, changé à chaque utilisation.
 *
 * Seules les adresses de retour des services listés dans services_ia() sont acceptées :
 * aucun autre ne peut recevoir de code. La base ne garde que l'empreinte des codes et des jetons.
 */

declare(strict_types=1);

const MM_PORTEE          = 'recettes';
const MM_DUREE_CODE      = 5 * 60;
const MM_DUREE_ACCES     = 3600;
const MM_DUREE_RENOUV    = 180 * 86400;         // repoussée à chaque utilisation
const MM_TOLERANCE_RENOUV = 10 * 60;            // ancien jeton encore accepté (réponse perdue en route)

/**
 * Les services qui peuvent se relier à MiamMiam. Pour en ajouter un, il faut connaître
 * son adresse de retour exacte.
 *  - client   : identifiant donné par oauth-inscription.php
 *  - fiche    : adresses acceptées aussi comme identifiant (fiche publiée par le service)
 *  - retours  : adresses où renvoyer la personne, avec le code
 *  - origines : sites depuis lesquels un navigateur peut appeler mcp.php
 *  - secret   : le service peut réclamer un « secret client » à l'inscription
 */
function services_ia(): array
{
    return [
        'claude' => [
            'nom'      => 'Claude',
            'client'   => 'claude-miammiam',
            'fiche'    => '#^https://claude\.(?:ai|com)/[A-Za-z0-9._~/-]+$#D',
            'retours'  => ['https://claude.ai/api/mcp/auth_callback', 'https://claude.com/api/mcp/auth_callback'],
            'origines' => ['https://claude.ai', 'https://claude.com'],
            'secret'   => false,
        ],
        'mistral' => [
            'nom'      => 'Mistral',
            'client'   => 'mistral-miammiam',
            'fiche'    => null,
            'retours'  => ['https://callback.mistral.ai/v1/integrations_auth/oauth2_callback'],
            'origines' => ['https://chat.mistral.ai'],
            'secret'   => true,
        ],
    ];
}

/** Le service (« claude », « mistral ») à qui appartient une adresse de retour, ou null. */
function service_du_retour(string $retour): ?string
{
    foreach (services_ia() as $code => $s) {
        if (in_array($retour, $s['retours'], true)) {
            return $code;
        }
    }
    return null;
}

/** Adresse du connecteur, à coller dans Claude ou Mistral. */
function url_connecteur(): string
{
    return url_site() . 'mcp.php';
}

/** Répond en JSON et s'arrête. Ces réponses ne vont jamais à un navigateur : pas de cookie. */
function repondre_json(array|stdClass $donnees, int $code = 200, bool $enCache = false): never
{
    http_response_code($code);
    header_remove('Set-Cookie');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: ' . ($enCache ? 'public, max-age=3600' : 'no-store'));
    header('X-Content-Type-Options: nosniff');
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Erreur au format OAuth. */
function erreur_oauth(string $erreur, string $detail, int $code = 400): never
{
    repondre_json(['error' => $erreur, 'error_description' => $detail], $code);
}

/** Informations sur le serveur d'autorisation. */
function infos_serveur(): array
{
    $s = url_site();
    return [
        'issuer'                                => rtrim($s, '/'),
        'authorization_endpoint'                => $s . 'autoriser.php',
        'token_endpoint'                        => $s . 'oauth-jeton.php',
        'registration_endpoint'                 => $s . 'oauth-inscription.php',
        'response_types_supported'              => ['code'],
        'response_modes_supported'              => ['query'],
        'grant_types_supported'                 => ['authorization_code', 'refresh_token'],
        'token_endpoint_auth_methods_supported' => ['none'],
        'code_challenge_methods_supported'      => ['S256'],
        'scopes_supported'                      => [MM_PORTEE],
        'client_id_metadata_document_supported' => true,
        // Champs exigés par le format « openid-configuration », sans usage ici
        'jwks_uri'                              => $s . 'oauth-infos.php?quoi=cles',
        'subject_types_supported'               => ['public'],
        'id_token_signing_alg_values_supported' => ['RS256'],
    ];
}

/** Informations sur le connecteur lui-même. */
function infos_ressource(): array
{
    return [
        'resource'                 => url_connecteur(),
        'resource_name'            => 'MiamMiam',
        'authorization_servers'    => [rtrim(url_site(), '/')],
        'scopes_supported'         => [MM_PORTEE],
        'bearer_methods_supported' => ['header'],
    ];
}

/**
 * Le service qui fait cette demande, ou null si elle n'est pas acceptable. L'identifiant et
 * l'adresse de retour doivent être ceux du même service ; la vraie protection est la liste
 * des adresses de retour.
 */
function service_demandeur(string $clientId, string $retour): ?array
{
    $s = services_ia()[service_du_retour($retour) ?? ''] ?? null;
    $connu = $s && ($clientId === $s['client'] || ($s['fiche'] && strlen($clientId) <= 250 && preg_match($s['fiche'], $clientId)));
    return $connu ? $s : null;
}

/** Le paramètre « resource », s'il est donné, doit désigner ce connecteur, ou le site qui le contient. */
function ressource_acceptee(string $ressource): bool
{
    $c = url_connecteur();
    $origine = parse_url($c, PHP_URL_SCHEME) . '://' . preg_replace('#^[^:]+://([^/]+).*$#', '$1', $c);
    return $ressource === '' || in_array(rtrim($ressource, '/'), [$c, rtrim(url_site(), '/'), $origine], true);
}

/**
 * Identifiant du client, dans le formulaire ou dans l'en-tête « Authorization: Basic ».
 * Le secret éventuel n'est pas vérifié : il est donné à quiconque s'inscrit, donc il ne prouve
 * rien. C'est le code à usage unique et son vérificateur PKCE qui protègent l'échange.
 */
function client_recu(string $dansFormulaire): string
{
    if ($dansFormulaire !== '' || !preg_match('/^Basic\s+(\S+)$/i', entete_authorization(), $m)) {
        return $dansFormulaire;
    }
    return urldecode(explode(':', (string) base64_decode($m[1]), 2)[0]);
}

/** Crée une autorisation et renvoie le code à donner à Claude. */
function autorisation_creer(int $utilisateurId, string $clientId, string $redirection, string $defi): string
{
    $t = table('connexions_claude');
    // Ménage : codes jamais utilisés et connexions expirées
    bdd()->exec("DELETE FROM $t WHERE (renouv_hash IS NULL AND code_expire_le < NOW() - INTERVAL 1 HOUR) OR renouv_expire_le < NOW()");
    $code = bin2hex(random_bytes(32));
    bdd()->prepare("INSERT INTO $t (utilisateur_id, client_id, redirection, code_hash, code_defi, code_expire_le, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?)")
        ->execute([$utilisateurId, $clientId, $redirection, empreinte($code), $defi, maintenant(MM_DUREE_CODE), maintenant()]);
    return $code;
}

/** Échange un code contre des jetons. Null si le code n'est pas bon. */
function echanger_code(string $code, string $clientId, string $redirection, string $verificateur): ?array
{
    $t = table('connexions_claude');
    $st = bdd()->prepare("SELECT c.id, c.client_id, c.redirection, c.code_defi FROM $t c JOIN " . table('utilisateurs') . ' u ON u.id = c.utilisateur_id
        WHERE c.code_hash = ? AND c.code_expire_le > NOW() AND u.actif = 1');
    $st->execute([empreinte($code)]);
    $c = $st->fetch();
    if (!$c) {
        return null;
    }
    // Le code ne sert qu'une fois, même si la suite échoue
    $maj = bdd()->prepare("UPDATE $t SET code_hash = NULL WHERE id = ? AND code_hash = ?");
    $maj->execute([$c['id'], empreinte($code)]);
    $defi = rtrim(strtr(base64_encode(hash('sha256', $verificateur, true)), '+/', '-_'), '=');
    if ($maj->rowCount() !== 1 || !hash_equals($c['client_id'], $clientId) || ($redirection !== '' && !hash_equals($c['redirection'], $redirection)) // facultative en OAuth 2.1
        || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verificateur) || !hash_equals($c['code_defi'], $defi)) {
        return null;
    }
    return jetons_donner((int) $c['id'], null);
}

/** Renouvelle les jetons. Null si le jeton de renouvellement n'est pas bon. */
function renouveler_jetons(string $renouv, string $clientId): ?array
{
    $t = table('connexions_claude');
    $h = empreinte($renouv);
    $st = bdd()->prepare("SELECT c.id, c.client_id, c.renouv_hash, c.renouv_change_le FROM $t c JOIN " . table('utilisateurs') . ' u ON u.id = c.utilisateur_id
        WHERE (c.renouv_hash = ? OR c.renouv_ancien_hash = ?) AND c.renouv_expire_le > NOW() AND u.actif = 1');
    $st->execute([$h, $h]);
    $c = $st->fetch();
    if (!$c || ($clientId !== '' && !hash_equals($c['client_id'], $clientId))) {
        return null;
    }
    if (!hash_equals((string) $c['renouv_hash'], $h) && strtotime((string) $c['renouv_change_le']) < time() - MM_TOLERANCE_RENOUV) {
        // Un vieux jeton qui ressort : peut-être volé. On coupe cette connexion.
        bdd()->prepare("DELETE FROM $t WHERE id = ?")->execute([$c['id']]);
        return null;
    }
    return jetons_donner((int) $c['id'], (string) $c['renouv_hash']);
}

/** Fabrique et range de nouveaux jetons ; null si une autre demande vient de le faire. */
function jetons_donner(int $connexionId, ?string $renouvActuel): ?array
{
    $acces = bin2hex(random_bytes(32));
    $renouv = bin2hex(random_bytes(32));
    $st = bdd()->prepare('UPDATE ' . table('connexions_claude') . ' SET acces_hash = ?, acces_expire_le = ?, renouv_ancien_hash = renouv_hash,
        renouv_hash = ?, renouv_expire_le = ?, renouv_change_le = ? WHERE id = ? AND renouv_hash <=> ?');
    $st->execute([empreinte($acces), maintenant(MM_DUREE_ACCES), empreinte($renouv), maintenant(MM_DUREE_RENOUV), maintenant(), $connexionId, $renouvActuel]);
    return $st->rowCount() !== 1 ? null : [
        'access_token'  => $acces,
        'token_type'    => 'Bearer',
        'expires_in'    => MM_DUREE_ACCES,
        'refresh_token' => $renouv,
        'scope'         => MM_PORTEE,
    ];
}

/** L'en-tête Authorization, quel que soit l'endroit où le serveur le range. */
function entete_authorization(): string
{
    $a = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($a === '' && function_exists('getallheaders')) {
        $a = array_change_key_case(getallheaders())['authorization'] ?? '';
    }
    return trim((string) $a);
}

/** Le jeton envoyé dans l'en-tête Authorization ('' s'il n'y en a pas). */
function jeton_recu(): string
{
    return preg_match('/^Bearer\s+(\S+)$/i', entete_authorization(), $m) ? $m[1] : '';
}

/** Le membre à qui appartient ce jeton d'accès, ou null. */
function membre_du_jeton(string $jeton): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $jeton)) {
        return null;
    }
    $st = bdd()->prepare('SELECT u.id, u.prenom, u.role, u.partage, c.id AS connexion_id FROM ' . table('connexions_claude') . ' c
        JOIN ' . table('utilisateurs') . ' u ON u.id = c.utilisateur_id
        WHERE c.acces_hash = ? AND c.acces_expire_le > NOW() AND u.actif = 1');
    $st->execute([empreinte($jeton)]);
    $u = $st->fetch();
    if (!$u) {
        return null;
    }
    bdd()->prepare('UPDATE ' . table('connexions_claude') . ' SET vu_le = ? WHERE id = ?')->execute([maintenant(), $u['connexion_id']]);
    $u['id'] = (int) $u['id'];
    $u['partage'] = (bool) $u['partage'];
    return $u;
}

/** Services reliés par un membre : code du service => date de dernière utilisation. */
function services_relies(int $utilisateurId): array
{
    $st = bdd()->prepare('SELECT redirection, COALESCE(vu_le, cree_le) AS vu FROM ' . table('connexions_claude') . ' WHERE utilisateur_id = ? AND renouv_expire_le > NOW()');
    $st->execute([$utilisateurId]);
    $r = [];
    foreach ($st->fetchAll() as $c) {
        if ($code = service_du_retour($c['redirection'])) {
            $r[$code] = max($r[$code] ?? '', $c['vu']);
        }
    }
    return $r;
}

/** Coupe l'accès d'un service aux recettes d'un membre. */
function couper_service(int $utilisateurId, string $code): void
{
    $st = bdd()->prepare('DELETE FROM ' . table('connexions_claude') . ' WHERE utilisateur_id = ? AND redirection = ?');
    foreach (services_ia()[$code]['retours'] ?? [] as $retour) {
        $st->execute([$utilisateurId, $retour]);
    }
}
