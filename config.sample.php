<?php
/*
 * Modèle de configuration de MiamMiam.
 *
 * 1. Copier ce fichier en « config.php » (même dossier).
 * 2. Remplir les valeurs ci-dessous (la base de données se trouve
 *    dans l'espace client de l'hébergeur).
 * 3. Envoyer config.php avec FileZilla dans le dossier du site, à côté de index.php.
 *
 * config.php ne doit JAMAIS être ajouté à Git : il est listé dans .gitignore
 * et le déploiement automatique ne l'envoie ni ne le supprime.
 */

return [
    // Base de données MySQL
    'db' => [
        'serveur'      => 'localhost',
        'base'         => 'nom_de_la_base',
        'utilisateur'  => 'utilisateur',
        'mot_de_passe' => 'A_REMPLIR',
        'port'         => 3306,
        'prefixe'      => 'mm_',
    ],

    // Adresse publique du site (avec la barre oblique finale)
    'url' => 'https://www.exemple.fr/MiamMiam/',

    // Facultatif : adresse d'expédition des mails de connexion
    // (si cette ligne est absente : miammiam@ suivi du domaine de « url », sans www)
    // 'mail_expediteur' => 'miammiam@exemple.fr',
];
