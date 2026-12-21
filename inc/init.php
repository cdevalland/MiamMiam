<?php
/*
 * Chargé en tête de chaque page de MiamMiam.
 * - lit config.php s'il existe (il n'existe que sur le serveur) ;
 * - ouvre la session (utilisée plus tard par la connexion par lien magique) ;
 * - fournit quelques petites fonctions communes.
 */

declare(strict_types=1);

const MM_VERSION = '0.1.1';

$mm_config = is_file(__DIR__ . '/../config.php') ? require __DIR__ . '/../config.php' : [];

// Cookie de session limité au dossier du site (/MiamMiam/), jamais au reste de cmath.xyz
$mm_chemin = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
session_name('miammiam');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => $mm_chemin,
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

/** Échappe un texte pour l'afficher dans du HTML. */
function e(?string $texte): string
{
    return htmlspecialchars((string) $texte, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Personne connectée, ou null.
 * Emplacement prévu : la connexion par lien magique remplira $_SESSION['utilisateur']
 * (tableau avec au moins 'nom' et 'role').
 */
function utilisateur_connecte(): ?array
{
    $u = $_SESSION['utilisateur'] ?? null;
    return is_array($u) ? $u : null;
}

/** Jeton anti-falsification pour les formulaires. */
function jeton_csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}
