<?php
/*
 * Structure de la base MiamMiam, par étapes numérotées.
 *
 * La page installation.php applique, dans l'ordre, les étapes que la base n'a pas
 * encore reçues, puis note le numéro de la dernière dans mm_parametres
 * (clé « version_base »). On n'efface ni ne réécrit jamais une étape déjà publiée :
 * pour changer la structure, on AJOUTE une étape à la fin.
 *
 * Dans le SQL, {p} est remplacé par le préfixe des tables (mm_ par défaut).
 */

declare(strict_types=1);

function etapes_schema(): array
{
    $moteur = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    return [
        1 => [
            'titre' => 'Paramètres, membres et connexion par lien magique',
            'sql'   => [
                "CREATE TABLE IF NOT EXISTS {p}parametres (
                    cle    VARCHAR(64) NOT NULL PRIMARY KEY,
                    valeur TEXT NOT NULL
                ) $moteur",

                // Les membres de la famille. Le rôle « admin » gère les membres.
                "CREATE TABLE IF NOT EXISTS {p}utilisateurs (
                    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    email              VARCHAR(190) NOT NULL,
                    prenom             VARCHAR(60)  NOT NULL,
                    role               ENUM('admin','membre') NOT NULL DEFAULT 'membre',
                    actif              TINYINT(1) NOT NULL DEFAULT 1,
                    partage            TINYINT(1) NOT NULL DEFAULT 1,
                    reglages           TEXT NULL,
                    cree_le            DATETIME NOT NULL,
                    derniere_connexion DATETIME NULL,
                    UNIQUE KEY email (email)
                ) $moteur",

                // Liens magiques et codes à 6 chiffres envoyés par mail (on ne garde que leur empreinte).
                "CREATE TABLE IF NOT EXISTS {p}jetons (
                    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    utilisateur_id INT UNSIGNED NOT NULL,
                    lien_hash      CHAR(64) NOT NULL,
                    code_hash      CHAR(64) NOT NULL,
                    expire_le      DATETIME NOT NULL,
                    utilise_le     DATETIME NULL,
                    essais         TINYINT UNSIGNED NOT NULL DEFAULT 0,
                    cree_le        DATETIME NOT NULL,
                    UNIQUE KEY lien_hash (lien_hash),
                    KEY utilisateur (utilisateur_id),
                    CONSTRAINT {p}jetons_utilisateur FOREIGN KEY (utilisateur_id)
                        REFERENCES {p}utilisateurs (id) ON DELETE CASCADE
                ) $moteur",

                // Un appareil connecté (téléphone, PC, icône installée…) : environ 1 an.
                "CREATE TABLE IF NOT EXISTS {p}appareils (
                    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    utilisateur_id INT UNSIGNED NOT NULL,
                    jeton_hash     CHAR(64) NOT NULL,
                    description    VARCHAR(190) NOT NULL DEFAULT '',
                    cree_le        DATETIME NOT NULL,
                    vu_le          DATETIME NOT NULL,
                    expire_le      DATETIME NOT NULL,
                    UNIQUE KEY jeton_hash (jeton_hash),
                    KEY utilisateur (utilisateur_id),
                    CONSTRAINT {p}appareils_utilisateur FOREIGN KEY (utilisateur_id)
                        REFERENCES {p}utilisateurs (id) ON DELETE CASCADE
                ) $moteur",

                // Demandes de connexion, pour limiter les envois de mails.
                "CREATE TABLE IF NOT EXISTS {p}demandes (
                    id      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    ip      VARCHAR(45)  NOT NULL,
                    email   VARCHAR(190) NOT NULL,
                    cree_le DATETIME NOT NULL,
                    KEY ip (ip, cree_le),
                    KEY email (email, cree_le)
                ) $moteur",
            ],
        ],
    ];
}

/** Numéro de la dernière étape connue du code. */
function version_schema_code(): int
{
    return max(array_keys(etapes_schema()));
}

/** Numéro de la dernière étape appliquée à la base (0 si la base est vide). */
function version_schema_base(): int
{
    try {
        $v = bdd()->query("SELECT valeur FROM " . table('parametres') . " WHERE cle = 'version_base'")->fetchColumn();
        return $v === false ? 0 : (int) $v;
    } catch (Throwable $ex) {
        return 0; // table absente ou config.php manquant
    }
}

/** Vrai si la base est à jour (sans erreur si config.php manque). */
function schema_a_jour(): bool
{
    try {
        return version_schema_base() >= version_schema_code();
    } catch (Throwable $ex) {
        return false;
    }
}

/**
 * Applique les étapes manquantes. Renvoie la liste des titres appliqués.
 * Lève une exception si une requête échoue (les étapes déjà passées restent notées).
 */
function appliquer_schema(): array
{
    global $mm_config;
    $prefixe = $mm_config['db']['prefixe'] ?? 'mm_';
    $faites = [];
    $base = version_schema_base();

    foreach (etapes_schema() as $num => $etape) {
        if ($num <= $base) {
            continue;
        }
        foreach ($etape['sql'] as $sql) {
            bdd()->exec(str_replace('{p}', $prefixe, $sql));
        }
        if (isset($etape['php'])) {
            ($etape['php'])();
        }
        bdd()->prepare("REPLACE INTO {$prefixe}parametres (cle, valeur) VALUES ('version_base', ?)")
            ->execute([(string) $num]);
        $faites[] = "Étape $num : " . $etape['titre'];
    }
    return $faites;
}
