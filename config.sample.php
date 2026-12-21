<?php
/*
 * Modèle de configuration de MiamMiam.
 *
 * 1. Copier ce fichier en « config.php » (même dossier).
 * 2. Remplir les valeurs ci-dessous (espace client OVH > Web Cloud >
 *    Hébergements > Bases de données).
 * 3. Envoyer config.php avec FileZilla dans /home/devallt/cmath/MiamMiam/.
 *
 * config.php ne doit JAMAIS être ajouté à Git : il est listé dans .gitignore
 * et le déploiement automatique ne l'envoie ni ne le supprime.
 */

return [
    // Base de données MySQL
    'db' => [
        'serveur'      => 'devalltmiammiam.mysql.db',
        'base'         => 'devalltmiammiam',
        'utilisateur'  => 'devalltmiammiam',
        'mot_de_passe' => 'A_REMPLIR',
        'port'         => 3306,
        'prefixe'      => 'mm_',
    ],

    // Adresse publique du site (avec la barre oblique finale)
    'url' => 'https://cmath.xyz/MiamMiam/',

    // Facultatif : adresse d'expédition des mails de connexion
    // (miammiam@cmath.xyz si cette ligne est absente)
    // 'mail_expediteur' => 'miammiam@cmath.xyz',
];
