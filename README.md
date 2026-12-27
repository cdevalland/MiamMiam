# MiamMiam

MiamMiam est le carnet de cuisine de la famille : les recettes, mais aussi les courses,
les menus de la semaine, le congélateur, le garde-manger et la cave à vin.

C'est un site web en français, pensé pour l'ordinateur, la tablette et le téléphone. Il peut
s'installer sur l'écran d'accueil comme une application.

<p align="center">
  <img src=".github/images/accueil-ordinateur.png" alt="Page d'accueil sur ordinateur : six gros boutons, Recettes, Courses, Cave, Congélateur, Garde-manger et Planification des repas" width="72%">
  <img src=".github/images/accueil-telephone.png" alt="La même page d'accueil sur téléphone" width="22%">
</p>

## Ce que fait MiamMiam

### Recettes

- Écrire ses recettes, avec photos, temps, ingrédients, étapes, notes et libellés
  (type de plat, source, cuisson, régime, saison, occasion…).
- Importer une recette depuis l'adresse d'un site ou depuis un fichier : page web enregistrée,
  PDF, Word (`.docx`), LibreOffice, RTF ou texte. Le formulaire se remplit, il reste à relire.
- Retrouver une recette par la recherche et par un filtre à bulles, y compris « avec » ou
  « sans » tel ingrédient.
- Adapter les quantités au nombre de personnes, lancer les minuteurs et suivre la recette
  étape par étape en mode cuisine.
- Donner sa note, noter « je l'ai faite aujourd'hui », imprimer la recette ou l'enregistrer en PDF.

### Courses

- Tenir une ou plusieurs listes, communes à tout le foyer et rangées par rayon.
- Ajouter les ingrédients d'une recette, pour le nombre de personnes voulu : les mêmes
  ingrédients sont regroupés.
- Reprendre en un geste ses produits habituels.

### Planification des repas

- Prévoir les repas du foyer, à la semaine ou au mois, avec des recettes ou un simple texte
  (« Restes », « Resto »).
- Envoyer les ingrédients des jours choisis dans la liste de courses.
- Demander une idée de repas quand on n'en a pas.

### Cave

- Garder une fiche par vin : photos, prix, goût, accords, années où le boire, avis de chacun.
- Dessiner le plan de sa cave et savoir où est rangée chaque bouteille.
- Voir ses vins sur une carte, suivre les entrées et les sorties en chiffres, et garder les
  coordonnées des vignerons et des vendeurs.

### Congélateur

- Savoir ce qu'il contient, tiroir par tiroir, et ce qu'il faut manger en premier.
- Se voir proposer une date « à manger avant » selon le type d'aliment (durées réglables).

### Garde-manger

- Suivre ses produits sans compter : « il y en a », « bientôt fini » ou « fini ».
- Mettre dans les courses ce qui manque, et noter une date « à manger avant » si on le souhaite.

## Avec Claude ou Mistral

Un connecteur, facultatif, relie MiamMiam à Claude ou à Mistral. On photographie une page de
livre de cuisine ou l'étiquette d'une bouteille, et l'IA crée la recette ou la fiche du vin.
On peut aussi lui demander où est rangé un vin, ou lequel ouvrir avec le plat du soir. Le mode
d'emploi et des exemples de phrases sont dans les Réglages du site.

## Qui voit quoi

- L'accès est réservé aux membres ajoutés par un administrateur. On se connecte sans mot de
  passe, avec un lien ou un code à 6 chiffres reçu par mail.
- Chacun modifie seulement ses propres recettes (un administrateur peut les modifier toutes).
  On choisit de partager ou non les siennes, et on peut en garder certaines privées.
- Les membres d'un même foyer partagent les courses, les menus, la cave, le congélateur et le
  garde-manger.

## Technique et installation

- PHP 8.1 ou plus (extensions `pdo_mysql`, `curl`, `dom` et `gd`) et MySQL. Il n'y a ni
  framework ni étape de compilation : un hébergement mutualisé suffit.
- Les identifiants de la base vont dans `config.php`, à créer d'après
  [`config.sample.php`](config.sample.php) et à ne jamais mettre dans Git.
- `installation.php` crée les tables et le premier administrateur, `verification.php` contrôle
  la configuration.
- Chaque fusion sur `main` met le site en ligne par FTP, avec GitHub Actions.
- Un administrateur peut télécharger une sauvegarde complète (base et photos) et la restaurer
  depuis les Réglages.

Le détail, étape par étape, est dans [installation.md](installation.md). Il décrit
l'installation d'origine : pour en faire une autre, il faut adapter `config.php`, `RewriteBase`
dans `.htaccess` et `server-dir` dans `.github/workflows/deploy.yml`.

## Crédits

- Icônes : [Fluent Emoji](https://github.com/microsoft/fluentui-emoji) de Microsoft (licence MIT).
- Police : [Fredoka](https://fonts.google.com/specimen/Fredoka) (SIL Open Font License).
- Cartes : [MapLibre GL JS](https://maplibre.org/), OpenFreeMap, © OpenStreetMap.
- Lecture des PDF : [PDF.js](https://mozilla.github.io/pdf.js/) de Mozilla.
