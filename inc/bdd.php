<?php
/*
 * Connexion à la base MySQL, avec les réglages de config.php.
 * À inclure après inc/init.php.
 */

declare(strict_types=1);

/** Renvoie la connexion PDO (ouverte une seule fois). Lève une exception en cas d'échec. */
function bdd(): PDO
{
    static $pdo = null;
    global $mm_config;

    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (empty($mm_config['db'])) {
        throw new RuntimeException('config.php est absent ou ne contient pas de section « db ».');
    }

    $db  = $mm_config['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $db['serveur'], (int) ($db['port'] ?? 3306), $db['base']);

    $pdo = new PDO($dsn, $db['utilisateur'], $db['mot_de_passe'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    // Même heure que PHP (Europe/Paris), pour que NOW() et date() s'accordent
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}

/** Nom d'une table avec son préfixe (mm_ par défaut). */
function table(string $nom): string
{
    global $mm_config;
    return ($mm_config['db']['prefixe'] ?? 'mm_') . $nom;
}
