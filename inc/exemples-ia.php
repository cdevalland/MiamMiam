<?php
/*
 * Exemples de phrases à donner à l'IA, affichés dans les Réglages (paragraphe Connecteur IA).
 * N'y mettre que ce que les outils du connecteur savent faire (inc/connecteur.php, inc/connecteur-cave.php et inc/connecteur-courses.php).
 */

declare(strict_types=1);

/** Renvoie [titre => ['aide' => phrase, 'exemples' => [[ce qu'on envoie, phrase à écrire, ce qui se passe], …]], …]. */
function exemples_ia(): array
{
    return [
        'Ajouter une recette' => [
            'aide' => 'Les libellés doivent déjà exister dans MiamMiam. Seule la source est créée si elle est nouvelle.',
            'exemples' => [
                ['Photo d\'une page de livre', 'Crée cette recette dans MiamMiam, source IG Bas.',
                    'Tu reçois un lien pour garder la photo de la page dans la recette.'],
                ['Photo d\'une page de livre', 'Crée cette recette dans MiamMiam, source IG Bas, avec les libellés Plat, Végétarien, Automne et Cocotte.', ''],
                ['Photo d\'une page de livre', 'Crée cette recette dans MiamMiam, mais adapte les quantités pour 6 personnes au lieu de 4. Choisis toi-même les libellés qui conviennent.', ''],
                ['Photo d\'une recette manuscrite', 'Crée cette recette dans MiamMiam, source Mamie Jo, libellés Dessert et Noël. Demande-moi si un mot est illisible.', ''],
                ['Photos de plusieurs pages', 'Crée une recette dans MiamMiam pour chacune de ces pages, source IG Bas, et choisis les libellés.', ''],
                ['Sans photo', 'Ajoute ma vinaigrette dans MiamMiam : 3 cuillères à soupe d\'huile d\'olive, 1 de vinaigre, 1 cuillère à café de moutarde, sel et poivre. Pour 4 personnes, 5 minutes de préparation, libellé Sauce. Mets-la en recette privée.', ''],
            ],
        ],
        'Retrouver une recette' => [
            'aide' => '',
            'exemples' => [
                ['', 'Est-ce que j\'ai déjà une recette de gratin dauphinois dans MiamMiam ?', ''],
                ['', 'Quelles recettes de MiamMiam utilisent des courgettes et du chèvre ?', ''],
            ],
        ],
        'Lire la liste de courses' => [
            'aide' => 'L\'IA lit ce qui reste à prendre. Elle ne peut ni ajouter, ni cocher, ni supprimer un article.',
            'exemples' => [
                ['', 'Que reste-t-il à acheter dans ma liste de courses MiamMiam ?', ''],
                ['', 'Lis ma liste Camping dans MiamMiam et dis-moi ce que j\'ai pu oublier.', ''],
            ],
        ],
        'Ajouter des vins à la cave' => [
            'aide' => 'L\'IA te montre un résumé et attend ton accord avant d\'enregistrer. Elle propose aussi les cépages, le goût, les plats et les années où boire le vin.',
            'exemples' => [
                ['Photo d\'une étiquette', 'Ajoute 6 bouteilles de ce vin à ma cave MiamMiam, achetées 12,50 € pièce à la foire aux vins le 15 septembre.',
                    'Tu reçois un lien pour ajouter la photo de la bouteille.'],
                ['Photo d\'une étiquette', 'On m\'a offert cette bouteille. Ajoute-la à ma cave MiamMiam, sans prix, et range-la en A5-6.',
                    'A5-6 : emplacement A, rangée 5 depuis le haut, colonne 6 depuis la gauche.'],
                ['Photo ou PDF d\'une facture', 'Ajoute tous les vins de cette facture à ma cave MiamMiam, avec les quantités, les prix et la date d\'achat. Garde aussi les coordonnées du vendeur.', ''],
                ['Sans photo', 'Ajoute à ma cave MiamMiam 3 bouteilles de Chinon rouge 2022 du domaine Dupont, à 9 € la bouteille, et 2 magnums de leur rosé 2024 à 18 €.', ''],
            ],
        ],
        'Ranger, sortir et choisir un vin' => [
            'aide' => 'Pour ranger les bouteilles, dessine d\'abord le plan de ta cave dans MiamMiam.',
            'exemples' => [
                ['', 'Range mes 6 bouteilles de Chinon 2022 dans MiamMiam, à partir de la place B2-1.', ''],
                ['', 'Où est rangé le Chinon 2022 dans ma cave MiamMiam ?', ''],
                ['', 'On a bu une bouteille de Chinon 2022 hier soir. Note-le dans MiamMiam, avec 4 étoiles.', ''],
                ['', 'Que boire ce soir avec un magret de canard ? Choisis dans ma cave MiamMiam, plutôt un vin à boire vite.', ''],
                ['', 'Qu\'est-ce que j\'ai acheté au domaine Dupont, et à quel prix ? Regarde dans MiamMiam.', ''],
            ],
        ],
    ];
}
