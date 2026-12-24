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

        2 => [
            'titre' => 'Recettes, libellés, photos, notes',
            'sql'   => [
                // Groupes de libellés (Type de plat, Source, Régime…). Le groupe « Auteur »
                // n'est pas ici : il est calculé à partir des membres.
                "CREATE TABLE IF NOT EXISTS {p}groupes (
                    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    code       VARCHAR(30)  NULL,
                    nom        VARCHAR(60)  NOT NULL,
                    icone      VARCHAR(40)  NOT NULL DEFAULT 'etiquette',
                    fond       CHAR(7)      NOT NULL DEFAULT '#f6ece6',
                    bord       CHAR(7)      NOT NULL DEFAULT '#b9a79c',
                    un_seul    TINYINT(1)   NOT NULL DEFAULT 0,
                    allume     TINYINT(1)   NOT NULL DEFAULT 1,
                    limite     TINYINT UNSIGNED NOT NULL DEFAULT 0,
                    ordre      SMALLINT     NOT NULL DEFAULT 0,
                    UNIQUE KEY code (code)
                ) $moteur",

                "CREATE TABLE IF NOT EXISTS {p}libelles (
                    id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    groupe_id INT UNSIGNED NOT NULL,
                    nom       VARCHAR(60)  NOT NULL,
                    icone     VARCHAR(40)  NULL,
                    ordre     SMALLINT     NOT NULL DEFAULT 0,
                    cree_par  INT UNSIGNED NULL,
                    cree_le   DATETIME     NOT NULL,
                    UNIQUE KEY groupe_nom (groupe_id, nom),
                    CONSTRAINT {p}libelles_groupe FOREIGN KEY (groupe_id) REFERENCES {p}groupes (id) ON DELETE CASCADE
                ) $moteur",

                "CREATE TABLE IF NOT EXISTS {p}recettes (
                    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    utilisateur_id INT UNSIGNED NOT NULL,
                    titre          VARCHAR(190) NOT NULL,
                    description    TEXT NULL,
                    source_url     VARCHAR(500) NULL,
                    portions       DECIMAL(7,2) NULL,
                    portions_unite VARCHAR(40)  NULL,
                    prep_min       SMALLINT UNSIGNED NULL,
                    cuisson_min    SMALLINT UNSIGNED NULL,
                    repos_min      SMALLINT UNSIGNED NULL,
                    ingredients    MEDIUMTEXT NULL,
                    etapes         MEDIUMTEXT NULL,
                    notes          MEDIUMTEXT NULL,
                    privee         TINYINT(1) NOT NULL DEFAULT 0,
                    copie_de       INT UNSIGNED NULL,
                    copie_de_txt   VARCHAR(250) NULL,
                    cree_le        DATETIME NOT NULL,
                    modifie_le     DATETIME NOT NULL,
                    KEY utilisateur (utilisateur_id),
                    CONSTRAINT {p}recettes_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES {p}utilisateurs (id)
                ) $moteur",

                "CREATE TABLE IF NOT EXISTS {p}recettes_libelles (
                    recette_id INT UNSIGNED NOT NULL,
                    libelle_id INT UNSIGNED NOT NULL,
                    PRIMARY KEY (recette_id, libelle_id),
                    KEY libelle (libelle_id),
                    CONSTRAINT {p}rl_recette FOREIGN KEY (recette_id) REFERENCES {p}recettes (id) ON DELETE CASCADE,
                    CONSTRAINT {p}rl_libelle FOREIGN KEY (libelle_id) REFERENCES {p}libelles (id) ON DELETE CASCADE
                ) $moteur",

                // Les lignes d'ingrédients analysées (quantité, unité, nom), pour la recherche
                // « avec / sans » et, plus tard, la liste de courses.
                "CREATE TABLE IF NOT EXISTS {p}ingredients (
                    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    recette_id INT UNSIGNED NOT NULL,
                    ordre      SMALLINT UNSIGNED NOT NULL,
                    partie     VARCHAR(120) NULL,
                    quantite   DECIMAL(10,3) NULL,
                    quantite2  DECIMAL(10,3) NULL,
                    unite      VARCHAR(40)  NULL,
                    nom        VARCHAR(250) NOT NULL,
                    KEY recette (recette_id),
                    CONSTRAINT {p}ingredients_recette FOREIGN KEY (recette_id) REFERENCES {p}recettes (id) ON DELETE CASCADE
                ) $moteur",

                "CREATE TABLE IF NOT EXISTS {p}photos (
                    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    recette_id INT UNSIGNED NOT NULL,
                    fichier    VARCHAR(80) NOT NULL,
                    largeur    SMALLINT UNSIGNED NOT NULL,
                    hauteur    SMALLINT UNSIGNED NOT NULL,
                    principale TINYINT(1) NOT NULL DEFAULT 0,
                    ordre      SMALLINT NOT NULL DEFAULT 0,
                    cree_le    DATETIME NOT NULL,
                    KEY recette (recette_id),
                    CONSTRAINT {p}photos_recette FOREIGN KEY (recette_id) REFERENCES {p}recettes (id) ON DELETE CASCADE
                ) $moteur",

                // Une note de 1 à 5 étoiles par membre et par recette.
                "CREATE TABLE IF NOT EXISTS {p}notes (
                    recette_id     INT UNSIGNED NOT NULL,
                    utilisateur_id INT UNSIGNED NOT NULL,
                    note           TINYINT UNSIGNED NOT NULL,
                    modifie_le     DATETIME NOT NULL,
                    PRIMARY KEY (recette_id, utilisateur_id),
                    CONSTRAINT {p}notes_recette FOREIGN KEY (recette_id) REFERENCES {p}recettes (id) ON DELETE CASCADE,
                    CONSTRAINT {p}notes_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES {p}utilisateurs (id) ON DELETE CASCADE
                ) $moteur",

                // « Je l'ai faite aujourd'hui » : une ligne par fois, par membre.
                "CREATE TABLE IF NOT EXISTS {p}cuisinees (
                    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    recette_id     INT UNSIGNED NOT NULL,
                    utilisateur_id INT UNSIGNED NOT NULL,
                    le             DATE NOT NULL,
                    KEY recette (recette_id, utilisateur_id),
                    CONSTRAINT {p}cuisinees_recette FOREIGN KEY (recette_id) REFERENCES {p}recettes (id) ON DELETE CASCADE,
                    CONSTRAINT {p}cuisinees_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES {p}utilisateurs (id) ON DELETE CASCADE
                ) $moteur",

                // Recettes liées (dans les deux sens : on range toujours le plus petit id en premier).
                "CREATE TABLE IF NOT EXISTS {p}liens (
                    recette_a INT UNSIGNED NOT NULL,
                    recette_b INT UNSIGNED NOT NULL,
                    PRIMARY KEY (recette_a, recette_b),
                    KEY recette_b (recette_b),
                    CONSTRAINT {p}liens_a FOREIGN KEY (recette_a) REFERENCES {p}recettes (id) ON DELETE CASCADE,
                    CONSTRAINT {p}liens_b FOREIGN KEY (recette_b) REFERENCES {p}recettes (id) ON DELETE CASCADE
                ) $moteur",
            ],
            'php' => 'remplir_groupes_de_depart',
        ],

        3 => [
            'titre' => 'Libellé Source « IGBA » renommé en « IG Bas »',
            'sql'   => [
                // Renomme seulement si « IG Bas » n'existe pas déjà dans le groupe Source
                "UPDATE {p}libelles l JOIN {p}groupes g ON g.id = l.groupe_id
                    SET l.nom = 'IG Bas'
                  WHERE g.code = 'source' AND l.nom = 'IGBA'
                    AND NOT EXISTS (SELECT 1 FROM (SELECT x.id FROM {p}libelles x JOIN {p}groupes y ON y.id = x.groupe_id
                                                    WHERE y.code = 'source' AND x.nom = 'IG Bas') AS deja)",
            ],
        ],

        4 => [
            'titre' => 'Connecteur Claude',
            'sql'   => [
                // Une ligne par autorisation donnée à Claude par un membre (voir inc/oauth.php).
                // Seules les empreintes des codes et des jetons sont gardées.
                "CREATE TABLE IF NOT EXISTS {p}connexions_claude (
                    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    utilisateur_id      INT UNSIGNED NOT NULL,
                    client_id           VARCHAR(250) NOT NULL,
                    redirection         VARCHAR(250) NOT NULL,
                    code_hash           CHAR(64) NULL,
                    code_defi           CHAR(43) NULL,
                    code_expire_le      DATETIME NULL,
                    acces_hash          CHAR(64) NULL,
                    acces_expire_le     DATETIME NULL,
                    renouv_hash         CHAR(64) NULL,
                    renouv_expire_le    DATETIME NULL,
                    renouv_ancien_hash  CHAR(64) NULL,
                    renouv_change_le    DATETIME NULL,
                    cree_le             DATETIME NOT NULL,
                    vu_le               DATETIME NULL,
                    UNIQUE KEY code_hash (code_hash),
                    UNIQUE KEY acces_hash (acces_hash),
                    UNIQUE KEY renouv_hash (renouv_hash),
                    KEY renouv_ancien_hash (renouv_ancien_hash),
                    KEY utilisateur (utilisateur_id),
                    CONSTRAINT {p}connexions_claude_utilisateur FOREIGN KEY (utilisateur_id)
                        REFERENCES {p}utilisateurs (id) ON DELETE CASCADE
                ) $moteur",
            ],
        ],

        5 => [
            'titre' => 'Groupe de libellés « Cuisson »',
            'sql'   => [],
            'php'   => 'ajouter_groupe_cuisson',
        ],

        6 => [
            'titre' => 'Groupe « Cuisson » placé juste après « Source »',
            'sql'   => [
                "UPDATE {p}groupes SET ordre = 25 WHERE code = 'cuisson'",
            ],
        ],

        7 => [
            'titre' => 'Listes de courses et foyers',
            'sql'   => [
                // Un foyer = les personnes qui partagent les mêmes listes de courses.
                // Quelqu'un « sans foyer » a en fait un foyer à lui tout seul, créé au besoin.
                "CREATE TABLE IF NOT EXISTS {p}foyers (
                    id      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    maison  TEXT NOT NULL,
                    ordre   TEXT NOT NULL,
                    cree_le DATETIME NOT NULL
                ) $moteur",

                // Clé sur le membre : chacun n'appartient qu'à un seul foyer.
                "CREATE TABLE IF NOT EXISTS {p}foyers_membres (
                    utilisateur_id INT UNSIGNED NOT NULL PRIMARY KEY,
                    foyer_id       INT UNSIGNED NOT NULL,
                    depuis_le      DATETIME NOT NULL,
                    KEY foyer (foyer_id),
                    CONSTRAINT {p}fm_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES {p}utilisateurs (id) ON DELETE CASCADE,
                    CONSTRAINT {p}fm_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE
                ) $moteur",

                // Les identifiants des listes et des lignes sont tirés au hasard par le navigateur :
                // on peut ainsi en créer sans réseau et renvoyer deux fois la même demande sans doublon.
                "CREATE TABLE IF NOT EXISTS {p}courses_listes (
                    uid         CHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
                    foyer_id    INT UNSIGNED NOT NULL,
                    nom         VARCHAR(60) NOT NULL,
                    icone       VARCHAR(20) NOT NULL DEFAULT 'panier',
                    principale  TINYINT(1) NOT NULL DEFAULT 0,
                    cree_le     DATETIME NOT NULL,
                    KEY foyer (foyer_id),
                    CONSTRAINT {p}cl_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE
                ) $moteur",

                // Une ligne par ajout. « Farine » venue de deux recettes = deux lignes ; la page les
                // regroupe et fait le total.
                "CREATE TABLE IF NOT EXISTS {p}courses_lignes (
                    uid       CHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
                    liste_uid CHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                    nom       VARCHAR(250) NOT NULL,
                    quantite  DECIMAL(10,3) NULL,
                    unite     VARCHAR(40) NULL,
                    recette   VARCHAR(190) NULL,
                    auteur_id INT UNSIGNED NULL,
                    pris      TINYINT(1) NOT NULL DEFAULT 0,
                    cree_le   DATETIME NOT NULL,
                    KEY liste (liste_uid),
                    CONSTRAINT {p}cg_liste FOREIGN KEY (liste_uid) REFERENCES {p}courses_listes (uid) ON DELETE CASCADE,
                    CONSTRAINT {p}cg_auteur FOREIGN KEY (auteur_id) REFERENCES {p}utilisateurs (id) ON DELETE SET NULL
                ) $moteur",

                // Rayon choisi à la main pour un article : retenu pour tout le foyer.
                "CREATE TABLE IF NOT EXISTS {p}courses_rayons (
                    foyer_id INT UNSIGNED NOT NULL,
                    article  VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
                    rayon    VARCHAR(20) NOT NULL,
                    PRIMARY KEY (foyer_id, article),
                    CONSTRAINT {p}cr_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE
                ) $moteur",
            ],
        ],

        8 => [
            'titre' => 'Planification des repas',
            'sql'   => [
                // Un repas = une case du planning (un jour et un moment : matin, midi, gouter, soir)
                "CREATE TABLE IF NOT EXISTS {p}planning_repas (
                    uid      CHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
                    foyer_id INT UNSIGNED NOT NULL,
                    jour     DATE NOT NULL,
                    moment   VARCHAR(10) NOT NULL,
                    pers     TINYINT UNSIGNED NOT NULL,
                    note     VARCHAR(200) NOT NULL DEFAULT '',
                    KEY foyer (foyer_id, jour),
                    CONSTRAINT {p}pr_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE
                ) $moteur",

                // « texte » : ce qu'on a écrit, ou le titre de la recette (il reste si la recette est supprimée).
                // « envoye » : ses ingrédients sont déjà partis dans les courses.
                "CREATE TABLE IF NOT EXISTS {p}planning_plats (
                    uid        CHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
                    repas_uid  CHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                    ordre      INT NOT NULL DEFAULT 0,
                    recette_id INT UNSIGNED NULL,
                    texte      VARCHAR(190) NOT NULL,
                    envoye     TINYINT(1) NOT NULL DEFAULT 0,
                    auteur_id  INT UNSIGNED NULL,
                    KEY repas (repas_uid),
                    CONSTRAINT {p}pp_repas FOREIGN KEY (repas_uid) REFERENCES {p}planning_repas (uid) ON DELETE CASCADE,
                    CONSTRAINT {p}pp_recette FOREIGN KEY (recette_id) REFERENCES {p}recettes (id) ON DELETE SET NULL,
                    CONSTRAINT {p}pp_auteur FOREIGN KEY (auteur_id) REFERENCES {p}utilisateurs (id) ON DELETE SET NULL
                ) $moteur",

                // Réglages du planning (JSON). En dernier : cette requête ne peut pas être rejouée.
                "ALTER TABLE {p}foyers ADD COLUMN planning TEXT NULL",
            ],
        ],

        9 => [
            'titre' => 'Produits habituels',
            'sql'   => [
                // Produits ajoutés à la main (pas ceux des recettes) et mis dans le caddie, avec la dernière
                // quantité. « fois » : nombre d'achats. Majuscules et accents ne comptent pas dans le nom.
                "CREATE TABLE IF NOT EXISTS {p}courses_habitues (
                    foyer_id INT UNSIGNED NOT NULL,
                    nom      VARCHAR(250) NOT NULL,
                    quantite DECIMAL(10,3) NULL,
                    unite    VARCHAR(40) NULL,
                    fois     INT UNSIGNED NOT NULL DEFAULT 1,
                    vu_le    DATETIME NOT NULL,
                    PRIMARY KEY (foyer_id, nom),
                    CONSTRAINT {p}ch_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE
                ) $moteur",

                // Au départ : ce qui est déjà dans les listes
                "INSERT IGNORE INTO {p}courses_habitues (foyer_id, nom, quantite, unite, fois, vu_le)
                    SELECT l.foyer_id, g.nom, g.quantite, g.unite, 1, g.cree_le
                      FROM {p}courses_lignes g JOIN {p}courses_listes l ON l.uid = g.liste_uid
                     WHERE g.recette IS NULL ORDER BY g.cree_le DESC",
            ],
        ],

        10 => [
            'titre' => 'Cave à vin',
            'sql'   => [
                // Une fiche = une cuvée et un millésime. La cave appartient au foyer.
                // Goût : de 0 à 100 (léger → puissant, souple → tannique, sec → moelleux, peu acide → acide).
                "CREATE TABLE IF NOT EXISTS {p}vins (
                    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    foyer_id      INT UNSIGNED NOT NULL,
                    couleur       VARCHAR(10) NOT NULL,
                    domaine       VARCHAR(120) NOT NULL DEFAULT '',
                    cuvee         VARCHAR(120) NOT NULL DEFAULT '',
                    appellation   VARCHAR(100) NOT NULL DEFAULT '',
                    region        VARCHAR(60) NOT NULL DEFAULT '',
                    pays          VARCHAR(60) NOT NULL DEFAULT '',
                    millesime     SMALLINT UNSIGNED NULL,
                    cepages       VARCHAR(250) NOT NULL DEFAULT '',
                    degre         DECIMAL(3,1) NULL,
                    contenance    DECIMAL(5,1) NOT NULL DEFAULT 75,
                    boire_de      SMALLINT UNSIGNED NULL,
                    boire_a       SMALLINT UNSIGNED NULL,
                    puissance     TINYINT UNSIGNED NULL,
                    tanins        TINYINT UNSIGNED NULL,
                    sucre         TINYINT UNSIGNED NULL,
                    acidite       TINYINT UNSIGNED NULL,
                    gout_source   VARCHAR(120) NOT NULL DEFAULT '',
                    aromes        VARCHAR(400) NOT NULL DEFAULT '',
                    plats         VARCHAR(400) NOT NULL DEFAULT '',
                    prix_estime   DECIMAL(8,2) NULL,
                    estime_le     DATE NULL,
                    estime_source VARCHAR(500) NOT NULL DEFAULT '',
                    auteur_id     INT UNSIGNED NULL,
                    cree_le       DATETIME NOT NULL,
                    modifie_le    DATETIME NOT NULL,
                    KEY foyer (foyer_id),
                    CONSTRAINT {p}vi_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE,
                    CONSTRAINT {p}vi_auteur FOREIGN KEY (auteur_id) REFERENCES {p}utilisateurs (id) ON DELETE SET NULL
                ) $moteur",

                "CREATE TABLE IF NOT EXISTS {p}vins_photos (
                    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    vin_id     INT UNSIGNED NOT NULL,
                    fichier    CHAR(24) NOT NULL,
                    largeur    SMALLINT UNSIGNED NOT NULL,
                    hauteur    SMALLINT UNSIGNED NOT NULL,
                    principale TINYINT(1) NOT NULL DEFAULT 0,
                    cree_le    DATETIME NOT NULL,
                    KEY vin (vin_id),
                    CONSTRAINT {p}vp_vin FOREIGN KEY (vin_id) REFERENCES {p}vins (id) ON DELETE CASCADE
                ) $moteur",

                // Note, favori et commentaire : propres à chaque membre
                "CREATE TABLE IF NOT EXISTS {p}vins_avis (
                    vin_id         INT UNSIGNED NOT NULL,
                    utilisateur_id INT UNSIGNED NOT NULL,
                    note           TINYINT UNSIGNED NULL,
                    favori         TINYINT(1) NOT NULL DEFAULT 0,
                    commentaire    VARCHAR(2000) NOT NULL DEFAULT '',
                    modifie_le     DATETIME NOT NULL,
                    PRIMARY KEY (vin_id, utilisateur_id),
                    CONSTRAINT {p}va_vin FOREIGN KEY (vin_id) REFERENCES {p}vins (id) ON DELETE CASCADE,
                    CONSTRAINT {p}va_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES {p}utilisateurs (id) ON DELETE CASCADE
                ) $moteur",

                // Entrées (prix d'une bouteille, vendeur) et sorties (raison : bue, offerte, cassee).
                // Le stock d'un vin est la différence entre les deux : il n'est écrit nulle part ailleurs.
                "CREATE TABLE IF NOT EXISTS {p}vins_mouvements (
                    id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    vin_id    INT UNSIGNED NOT NULL,
                    sens      ENUM('entree','sortie') NOT NULL,
                    nombre    SMALLINT UNSIGNED NOT NULL,
                    jour      DATE NOT NULL,
                    prix      DECIMAL(8,2) NULL,
                    vendeur   VARCHAR(120) NOT NULL DEFAULT '',
                    raison    VARCHAR(10) NOT NULL DEFAULT '',
                    auteur_id INT UNSIGNED NULL,
                    cree_le   DATETIME NOT NULL,
                    KEY vin (vin_id, jour),
                    CONSTRAINT {p}vm_vin FOREIGN KEY (vin_id) REFERENCES {p}vins (id) ON DELETE CASCADE,
                    CONSTRAINT {p}vm_auteur FOREIGN KEY (auteur_id) REFERENCES {p}utilisateurs (id) ON DELETE SET NULL
                ) $moteur",

                // Descriptifs d'une région ou d'une appellation, communs à tous les vins qui la portent
                "CREATE TABLE IF NOT EXISTS {p}vins_textes (
                    foyer_id INT UNSIGNED NOT NULL,
                    genre    ENUM('region','appellation') NOT NULL,
                    nom      VARCHAR(100) NOT NULL,
                    texte    TEXT NOT NULL,
                    source   VARCHAR(120) NOT NULL DEFAULT '',
                    PRIMARY KEY (foyer_id, genre, nom),
                    CONSTRAINT {p}vt_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE
                ) $moteur",
            ],
        ],

        11 => [
            'titre' => 'Cave : ce que l\'IA a proposé',
            'sql'   => [
                // Champs d'un vin proposés par l'IA et pas encore corrigés, séparés par des virgules (voir MM_CHAMPS_IA)
                "ALTER TABLE {p}vins ADD COLUMN propose_ia VARCHAR(120) NOT NULL DEFAULT ''",
            ],
        ],

        12 => [
            'titre' => 'Cave : plan des emplacements',
            'sql'   => [
                // casiers : [[colonnes, rangées], …] en JSON, de gauche à droite (voir inc/cave-plan.php)
                "CREATE TABLE IF NOT EXISTS {p}vins_lieux (
                    id       INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    foyer_id INT UNSIGNED NOT NULL,
                    lettre   CHAR(1) NOT NULL,
                    nom      VARCHAR(60) NOT NULL DEFAULT '',
                    casiers  VARCHAR(500) NOT NULL,
                    cree_le  DATETIME NOT NULL,
                    UNIQUE KEY lettre (foyer_id, lettre),
                    CONSTRAINT {p}vl_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE
                ) $moteur",

                // Une ligne = une bouteille rangée. Celles qui n'ont pas de ligne sont « à ranger ».
                "CREATE TABLE IF NOT EXISTS {p}vins_places (
                    lieu_id INT UNSIGNED NOT NULL,
                    rangee  TINYINT UNSIGNED NOT NULL,
                    colonne SMALLINT UNSIGNED NOT NULL,
                    vin_id  INT UNSIGNED NOT NULL,
                    PRIMARY KEY (lieu_id, rangee, colonne),
                    KEY vin (vin_id),
                    CONSTRAINT {p}vl_lieu FOREIGN KEY (lieu_id) REFERENCES {p}vins_lieux (id) ON DELETE CASCADE,
                    CONSTRAINT {p}vl_vin FOREIGN KEY (vin_id) REFERENCES {p}vins (id) ON DELETE CASCADE
                ) $moteur",
            ],
        ],

        13 => [
            'titre' => 'Cave : contacts',
            'sql'   => [
                // Vignerons, cavistes, magasins… (voir inc/cave-contacts.php)
                "CREATE TABLE IF NOT EXISTS {p}vins_contacts (
                    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    foyer_id   INT UNSIGNED NOT NULL,
                    nom        VARCHAR(120) NOT NULL,
                    type       VARCHAR(20) NOT NULL DEFAULT '',
                    personne   VARCHAR(120) NOT NULL DEFAULT '',
                    tel        VARCHAR(40) NOT NULL DEFAULT '',
                    mail       VARCHAR(190) NOT NULL DEFAULT '',
                    site       VARCHAR(250) NOT NULL DEFAULT '',
                    ville      VARCHAR(80) NOT NULL DEFAULT '',
                    adresse    VARCHAR(250) NOT NULL DEFAULT '',
                    notes      VARCHAR(4000) NOT NULL DEFAULT '',
                    cree_le    DATETIME NOT NULL,
                    modifie_le DATETIME NOT NULL,
                    UNIQUE KEY nom (foyer_id, nom),
                    CONSTRAINT {p}vc_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE
                ) $moteur",

                // Contacts qui se ressemblent mais que le foyer a dits différents (contact_a < contact_b)
                "CREATE TABLE IF NOT EXISTS {p}vins_contacts_differents (
                    contact_a INT UNSIGNED NOT NULL,
                    contact_b INT UNSIGNED NOT NULL,
                    PRIMARY KEY (contact_a, contact_b),
                    CONSTRAINT {p}vd_a FOREIGN KEY (contact_a) REFERENCES {p}vins_contacts (id) ON DELETE CASCADE,
                    CONSTRAINT {p}vd_b FOREIGN KEY (contact_b) REFERENCES {p}vins_contacts (id) ON DELETE CASCADE
                ) $moteur",

                // Chez qui les bouteilles ont été achetées. « vendeur » garde le nom si le contact est supprimé.
                "ALTER TABLE {p}vins_mouvements ADD COLUMN contact_id INT UNSIGNED NULL AFTER vendeur,
                    ADD CONSTRAINT {p}vm_contact FOREIGN KEY (contact_id) REFERENCES {p}vins_contacts (id) ON DELETE SET NULL",
            ],
        ],

        14 => [
            'titre' => 'Cave : un contact pour chaque « Acheté chez » déjà écrit',
            'sql'   => [],
            'php'   => fn() => creer_contacts_de_depart(),
        ],
        15 => [
            'titre' => 'Cave : lieu d\'origine d\'un vin, pour la carte',
            'sql'   => [
                // Rempli seulement si quelqu'un a choisi le lieu à la main ; sinon MiamMiam le cherche (inc/cave-carte.php)
                "ALTER TABLE {p}vins ADD lieu VARCHAR(100) NOT NULL DEFAULT '', ADD lon DECIMAL(6,3) NULL, ADD lat DECIMAL(6,3) NULL",
            ],
        ],

        16 => [
            'titre' => 'Congélateur',
            'sql'   => [
                // Appareils du foyer. genre : toujours « congelateur ».
                // tiroirs : leurs noms, en JSON, du premier au dernier ; '' pour un tiroir sans nom (voir inc/reserves.php)
                "CREATE TABLE IF NOT EXISTS {p}reserves_lieux (
                    id       INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    foyer_id INT UNSIGNED NOT NULL,
                    genre    VARCHAR(12) NOT NULL,
                    lettre   CHAR(1) NOT NULL,
                    nom      VARCHAR(60) NOT NULL,
                    tiroirs  VARCHAR(1000) NOT NULL,
                    cree_le  DATETIME NOT NULL,
                    UNIQUE KEY lettre (foyer_id, genre, lettre),
                    CONSTRAINT {p}rl_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE
                ) $moteur",

                // Quantité 0 : épuisé, gardé un jour pour pouvoir annuler
                "CREATE TABLE IF NOT EXISTS {p}reserves_produits (
                    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    lieu_id    INT UNSIGNED NOT NULL,
                    tiroir     TINYINT UNSIGNED NOT NULL,
                    nom        VARCHAR(120) NOT NULL,
                    type       VARCHAR(12) NOT NULL,
                    quantite   INT UNSIGNED NOT NULL,
                    unite      VARCHAR(12) NOT NULL,
                    range_le   DATE NOT NULL,
                    avant_le   DATE NOT NULL,
                    note       VARCHAR(500) NOT NULL DEFAULT '',
                    photo      CHAR(24) NULL,
                    auteur_id  INT UNSIGNED NULL,
                    cree_le    DATETIME NOT NULL,
                    modifie_le DATETIME NOT NULL,
                    KEY lieu (lieu_id),
                    CONSTRAINT {p}rp_lieu FOREIGN KEY (lieu_id) REFERENCES {p}reserves_lieux (id) ON DELETE CASCADE,
                    CONSTRAINT {p}rp_auteur FOREIGN KEY (auteur_id) REFERENCES {p}utilisateurs (id) ON DELETE SET NULL
                ) $moteur",

                // Produits déjà rangés, proposés pendant la saisie
                "CREATE TABLE IF NOT EXISTS {p}reserves_habitues (
                    foyer_id INT UNSIGNED NOT NULL,
                    genre    VARCHAR(12) NOT NULL,
                    nom      VARCHAR(120) NOT NULL,
                    type     VARCHAR(12) NOT NULL,
                    unite    VARCHAR(12) NOT NULL,
                    fois     INT UNSIGNED NOT NULL DEFAULT 1,
                    vu_le    DATETIME NOT NULL,
                    PRIMARY KEY (foyer_id, genre, nom),
                    CONSTRAINT {p}rh_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE
                ) $moteur",

                // Durées de conservation choisies par le foyer (JSON). En dernier : cette requête ne peut pas être rejouée.
                "ALTER TABLE {p}foyers ADD COLUMN congelateur VARCHAR(500) NULL",
            ],
        ],

        17 => [
            'titre' => 'Cave : adresse des vignerons sur la carte',
            'sql'   => [
                // situe : l'adresse déjà cherchée (« '' » : aucune) ; lon et lat : ce que l'IGN a trouvé, ou NULL (voir vignerons_situer())
                "ALTER TABLE {p}vins_contacts ADD situe VARCHAR(340) NOT NULL DEFAULT '', ADD lon DECIMAL(8,5) NULL, ADD lat DECIMAL(8,5) NULL",
            ],
        ],

        18 => [
            'titre' => 'Garde-manger',
            'sql'   => [
                // article : nom simplifié (article_cle, inc/garde-manger.php) ; etat : plein, bas ou vide.
                // achat_* : ce qu'il y avait avant le dernier achat, pour l'article remis dans la liste de courses
                "CREATE TABLE IF NOT EXISTS {p}garde_manger (
                    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    foyer_id       INT UNSIGNED NOT NULL,
                    article        VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
                    nom            VARCHAR(120) NOT NULL,
                    etat           VARCHAR(8) NOT NULL,
                    avant_le       DATE NULL,
                    achat_etat     VARCHAR(8) NULL,
                    achat_avant_le DATE NULL,
                    auteur_id      INT UNSIGNED NULL,
                    cree_le        DATETIME NOT NULL,
                    UNIQUE KEY article (foyer_id, article),
                    CONSTRAINT {p}gm_foyer FOREIGN KEY (foyer_id) REFERENCES {p}foyers (id) ON DELETE CASCADE,
                    CONSTRAINT {p}gm_auteur FOREIGN KEY (auteur_id) REFERENCES {p}utilisateurs (id) ON DELETE SET NULL
                ) $moteur",
            ],
        ],
    ];
}

/** Crée les contacts des achats déjà notés. Peut être relancé sans créer de doublon. */
function creer_contacts_de_depart(): void
{
    require_once __DIR__ . '/recettes.php';
    require_once __DIR__ . '/courses.php'; // la cave
    $achats = bdd()->query('SELECT DISTINCT v.foyer_id, m.vendeur FROM ' . table('vins_mouvements') . ' m JOIN ' . table('vins') . ' v ON v.id = m.vin_id
        WHERE m.sens = \'entree\' AND m.vendeur <> \'\' AND m.contact_id IS NULL ORDER BY v.foyer_id, m.vendeur')->fetchAll();
    foreach ($achats as $a) {
        en_transaction(fn() => contact_retrouver_achats((int) $a['foyer_id'], contact_nomme((int) $a['foyer_id'], $a['vendeur']), $a['vendeur']));
    }
}

/** Groupe « Cuisson » (four, cocotte…) : plusieurs choix possibles, éteint par défaut dans le filtre. */
function ajouter_groupe_cuisson(): void
{
    inserer_groupes([
        ['cuisson', 'Cuisson', 'cuisson', '#fde4dc', '#c8553d', 0, 0, 0, [
            ['Four', null], ['Cocotte', null], ['Basse température', null], ['Vapeur', null]]],
    ], 25); // entre Source (20) et Régime (30)
}

/** Groupes et libellés proposés au départ (on peut en ajouter ensuite depuis le site). */
function remplir_groupes_de_depart(): void
{
    $groupes = [
        // code, nom, icône, fond, bord, un seul choix, allumé par défaut dans le filtre, limite affichée
        ['type',     'Type de plat', 'assiette', '#dff3e8', '#3aa66a', 1, 1, 0, [
            ['Entrée', 'plat-entree'], ['Plat', 'plat-plat'], ['Dessert', 'plat-dessert'], ['Soupe', 'plat-soupe'],
            ['Boisson', 'plat-boisson'], ['Sauce', 'plat-sauce'], ['Apéritif', 'plat-aperitif'], ['Petit-déj', 'plat-petit-dej']]],
        ['source',   'Source',       'livres',   '#f3e3f3', '#a45aa8', 1, 1, 6, [['Marmiton', null], ['IG Bas', null]]],
        ['regime',   'Régime',       'feuille',  '#e6f4d7', '#6b9d2f', 0, 0, 0, [
            ['Végétarien', null], ['Végan', null], ['Sans gluten', null], ['Sans lactose', null]]],
        ['saison',   'Saison',       'saison',   '#fff1c9', '#d69e00', 0, 0, 0, [
            ['Printemps', null], ['Été', null], ['Automne', null], ['Hiver', null]]],
        ['occasion', 'Occasion',     'fete',     '#ffe6cc', '#e07b1a', 0, 0, 5, [
            ['Repas rapide', null], ['Pique-nique', null], ['Camping', null], ['Apéro', null],
            ['Noël', null], ['Anniversaire', null], ['Brunch', null]]],
    ];
    inserer_groupes($groupes, 10);
}

/**
 * Ajoute des groupes et leurs libellés (sans doublon : un groupe ou un libellé déjà là est gardé tel quel).
 * Chaque groupe : [code, nom, icône, fond, bord, un seul choix, allumé dans le filtre, limite, [[libellé, icône], …]].
 */
function inserer_groupes(array $groupes, int $ordreDepart): void
{
    $insG = bdd()->prepare('INSERT IGNORE INTO ' . table('groupes') . ' (code, nom, icone, fond, bord, un_seul, allume, limite, ordre) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $insL = bdd()->prepare('INSERT IGNORE INTO ' . table('libelles') . ' (groupe_id, nom, icone, ordre, cree_le) VALUES (?, ?, ?, ?, ?)');
    $idG = bdd()->prepare('SELECT id FROM ' . table('groupes') . ' WHERE code = ?');
    foreach ($groupes as $k => [$code, $nom, $icone, $fond, $bord, $unSeul, $allume, $limite, $libelles]) {
        $insG->execute([$code, $nom, $icone, $fond, $bord, $unSeul, $allume, $limite, $ordreDepart + $k * 10]);
        $idG->execute([$code]);
        $gid = (int) $idG->fetchColumn();
        foreach ($libelles as $i => [$l, $ic]) {
            $insL->execute([$gid, $l, $ic, $i, maintenant()]);
        }
    }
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
