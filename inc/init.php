<?php
/*
 * Chargé en tête de chaque page de MiamMiam.
 * - lit config.php s'il existe (il n'existe que sur le serveur) ;
 * - fournit les petites fonctions communes (échappement, jeton anti-falsification,
 *   personne connectée, redirections).
 *
 * Pas de session PHP : la connexion repose sur un cookie « appareil » (environ 1 an)
 * dont l'empreinte est rangée dans la table mm_appareils (voir inc/auth.php).
 */

declare(strict_types=1);

const MM_VERSION = '0.19.2';

date_default_timezone_set('Europe/Paris');

$mm_config = is_file(__DIR__ . '/../config.php') ? require __DIR__ . '/../config.php' : [];

require_once __DIR__ . '/bdd.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/gabarit.php';

/** Chemin du site sur le serveur, par exemple « /MiamMiam/ ». Les cookies y sont limités. */
function chemin_site(): string
{
    static $c = null;
    if ($c === null) {
        $c = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
    }
    return $c;
}

/** Adresse publique complète du site (avec la barre oblique finale). */
function url_site(): string
{
    global $mm_config;
    if (!empty($mm_config['url'])) {
        return rtrim((string) $mm_config['url'], '/') . '/';
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . chemin_site();
}

function est_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

/** Pose un cookie limité au dossier du site. $duree en secondes (0 = jusqu'à la fermeture). */
function poser_cookie(string $nom, string $valeur, int $duree): void
{
    setcookie($nom, $valeur, [
        'expires'  => $duree > 0 ? time() + $duree : ($duree < 0 ? time() - 3600 : 0),
        'path'     => chemin_site(),
        'secure'   => est_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if ($duree < 0) {
        unset($_COOKIE[$nom]);
    } else {
        $_COOKIE[$nom] = $valeur;
    }
}

/** Échappe un texte pour l'afficher dans du HTML. */
function e(?string $texte): string
{
    return htmlspecialchars((string) $texte, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Jeton anti-falsification pour les formulaires (« double cookie ») :
 * un cookie aléatoire, recopié dans chaque formulaire envoyé.
 */
function jeton_csrf(): string
{
    $j = (string) ($_COOKIE['miammiam_csrf'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $j)) {
        $j = bin2hex(random_bytes(16));
        poser_cookie('miammiam_csrf', $j, 400 * 86400);
    }
    return $j;
}

function champ_csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(jeton_csrf()) . '">';
}

/** Vrai si le formulaire reçu porte le bon jeton. */
function csrf_ok(): bool
{
    $recu = (string) ($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '');
    $attendu = (string) ($_COOKIE['miammiam_csrf'] ?? '');
    return $attendu !== '' && hash_equals($attendu, $recu);
}

function est_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Redirige vers une page du site et s'arrête. */
function aller(string $page): never
{
    header('Location: ' . $page, true, 303);
    exit;
}

/** Page réservée aux personnes connectées : sinon, direction la page de connexion. */
function exiger_connexion(): array
{
    $u = utilisateur_connecte();
    if (!$u) {
        aller('connexion.php');
    }
    return $u;
}

/** Page réservée aux administrateurs. */
function exiger_admin(): array
{
    $u = exiger_connexion();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        page_erreur('Page réservée aux administrateurs.');
    }
    return $u;
}

/** Nettoie une adresse mail tapée ; renvoie '' si elle n'a pas l'air valable. */
function mail_propre(string $mail): string
{
    $mail = mb_strtolower(trim($mail));
    return filter_var($mail, FILTER_VALIDATE_EMAIL) && mb_strlen($mail) <= 190 ? $mail : '';
}

// Le cookie anti-falsification doit être posé avant tout affichage.
jeton_csrf();
