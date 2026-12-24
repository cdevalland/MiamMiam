# Installation de MiamMiam

Ce fichier retrace tout ce qui a été fait pour installer le site MiamMiam.
Il sert à deux choses :

- garder l'historique de l'installation (qui a fait quoi, et quand) ;
- pouvoir tout réinstaller depuis zéro en suivant la partie « Réinstaller depuis zéro ».

> 🔒 **Aucun mot de passe ni identifiant secret dans ce fichier.**
> On indique seulement *où* les trouver et *où* les mettre.

Légende : `[x]` fait · `[ ]` à venir

---

## 1. Vue d'ensemble

| Élément | Valeur |
|---|---|
| Hébergement | OVH, offre **Perso** (mutualisé : PHP + MySQL) |
| Dossier du site sur le serveur | `/home/devallt/cmath/MiamMiam` |
| Adresse publique | https://cmath.xyz/MiamMiam/ |
| Dépôt GitHub | https://github.com/cdevalland/MiamMiam |
| Copie locale (PC de Chris) | `/home/chris/Documents/Cuisine/MiamMiam` |
| Base de données | MySQL dédiée, serveur `devalltmiammiam.mysql.db`, tables préfixées `mm_` |
| Déploiement | GitHub Actions → FTP, à chaque merge sur `main` (`.github/workflows/deploy.yml`) |

> ⚠️ **Règle impérative** : sur le serveur OVH, **rien ne doit être écrit en dehors de
> `/home/devallt/cmath/MiamMiam`**. Le reste de l'hébergement (`cmath.xyz` et ses autres
> dossiers) ne doit jamais être modifié ni supprimé par MiamMiam ou par son déploiement.

---

## 2. Hébergement OVH

- [x] Offre OVH Perso utilisée (pas de Docker, Node ni PostgreSQL : le site sera en PHP + MySQL).
- [x] Dossier du site choisi : `/home/devallt/cmath/MiamMiam` (21/12/2026).
- [x] Adresse publique : https://cmath.xyz/MiamMiam/

---

## 3. Dépôt GitHub et copie locale

- [x] Dépôt créé : https://github.com/cdevalland/MiamMiam
- [x] Copie locale chez Chris : `/home/chris/Documents/Cuisine/MiamMiam`
- [x] Façon de travailler validée (21/12/2026) :
  1. les modifications sont proposées dans des *pull requests* sur GitHub ;
  2. Chris les relit et les fusionne (merge) dans `main` ;
  3. Chris met à jour sa copie locale avec :
     ```bash
     cd /home/chris/Documents/Cuisine/MiamMiam
     git pull
     ```

---

## 4. Déploiement automatique (FTP via GitHub Actions)

Principe : à chaque merge sur la branche principale `main`, GitHub envoie les fichiers
du site par FTP sur l'hébergement OVH.

L'offre Perso ne permet pas de créer un compte FTP limité à un seul dossier.
C'est donc le **compte FTP principal** qui sert, et c'est le workflow qui limite
l'envoi au seul dossier `cmath/MiamMiam/` (aucune suppression en dehors).

- [x] Secrets créés par Chris dans GitHub (21/12/2026) :
  *Settings > Secrets and variables > Actions*
  - `FTP_SERVER` : adresse du serveur FTP OVH
  - `FTP_USERNAME` : identifiant FTP principal
  - `FTP_PASSWORD` : mot de passe FTP

  Où retrouver ces valeurs : espace client OVH, *Web Cloud > Hébergements >
  (votre hébergement) > FTP - SSH*.
- [x] Workflow `.github/workflows/deploy.yml` écrit (21/12/2026, avec l'écran d'accueil). Il :
  - se lance à chaque push sur `main` (donc à chaque fusion), ou à la main dans l'onglet
    *Actions* de GitHub (*Déploiement sur OVH > Run workflow*) ;
  - envoie uniquement dans `cmath/MiamMiam/` (le compte FTP principal a pour racine
    `/home/devallt`) ;
  - ne supprime que des fichiers qu'il a lui-même envoyés auparavant, et seulement dans
    ce dossier (liste tenue dans `cmath/MiamMiam/.ftp-deploy-sync-state.json`, à ne pas effacer) ;
  - **n'envoie jamais** `config.php`, le dossier `photos/`, `.git`, `.github` ni les fichiers `.md`.
  - utilise le FTP simple (`protocol: ftp`) : OVH Perso refuse le FTP chiffré (FTPS),
    le premier essai en FTPS a échoué le 21/12/2026 sans rien écrire sur le serveur.
- [x] Premier déploiement réel réussi le 21/12/2026 (37 fichiers envoyés, aucune suppression), écran d'accueil vérifié par Chris.

---

## 5. Base de données MySQL

- [x] Base MySQL dédiée créée par Chris (21/12/2026) dans l'espace client OVH :
  *Web Cloud > Hébergements > (votre hébergement) > Bases de données*.
- [x] Serveur : `devalltmiammiam.mysql.db`
- [x] Toutes les tables de MiamMiam seront préfixées `mm_`.

Où retrouver le nom de la base, l'utilisateur et le mot de passe : même écran OVH
(*Bases de données*). Le mot de passe peut y être réinitialisé si besoin.

---

## 6. Fichier de configuration `config.php`

`config.php` contient les identifiants MySQL. Il existe **uniquement sur le serveur**,
jamais dans Git.

- [x] `config.php` (et le dossier `photos/`) ajoutés au fichier `.gitignore` du dépôt (21/12/2026).
- [x] Modèle `config.sample.php` fourni dans le dépôt (21/12/2026).
- [x] Le fichier `.htaccess` interdit la lecture de `config.php`, `config.sample.php` et des
  fichiers `.md` depuis le web, ainsi que du dossier `inc/`.
- [x] `config.php` créé et envoyé sur le serveur par Chris (21/12/2026) ; `verification.php` entièrement ✅ (connexion MySQL OK). Procédure :
  1. Dans la copie locale (`/home/chris/Documents/Cuisine/MiamMiam`), faire `git pull`,
     puis copier `config.sample.php` en `config.php` (Git l'ignore, il ne partira pas sur GitHub).
  2. Remplir la partie `db` :
     - `serveur` : `devalltmiammiam.mysql.db` (déjà mis) ;
     - `base` et `utilisateur` : noms affichés dans l'espace client OVH, *Web Cloud >
       Hébergements > (votre hébergement) > Bases de données* (colonnes « Nom de la base »
       et « Nom d'utilisateur ») ;
     - `mot_de_passe` : celui choisi à la création de la base. Oublié ? Même écran, bouton
       « … » de la base > *Modifier le mot de passe* ;
     - `port` : laisser `3306` ; `prefixe` : laisser `mm_`.
  3. Avec **FileZilla**, l'envoyer dans `/home/devallt/cmath/MiamMiam/` (à côté de `index.php`).
  4. Ouvrir https://cmath.xyz/MiamMiam/verification.php : toutes les lignes doivent être ✅.
     La page n'affiche jamais les identifiants. En cas de ❌ elle dit quoi corriger
     (mot de passe refusé, nom de base inconnu, serveur injoignable…).
  5. Ne jamais ajouter `config.php` à Git ni coller le mot de passe dans une discussion.

Pour l'instant, seule la page de vérification utilise la base : aucune table n'existe encore.

- [x] Connexion à la base MySQL vérifiée depuis le site (21/12/2026).

L'envoi automatique (section 4) ne touche jamais à ce fichier.

---

## 7. Envoi des mails de connexion

La connexion au site se fera par un lien (et un code à 6 chiffres) reçu par mail.

- [x] Décidé : les mails partiront de l'hébergement OVH, depuis une adresse `@cmath.xyz`.
- [x] Connexion par lien magique codée (PR « Connexion et membres ») : `connexion.php`,
  `inc/auth.php`. Le mail contient un lien (15 min, usage unique) et un code à 6 chiffres.
  Expéditeur par défaut : `miammiam@cmath.xyz` ; on peut le changer dans `config.php`
  avec la ligne `'mail_expediteur' => 'autre@cmath.xyz',`.
  Limites : 3 demandes par adresse par quart d'heure, 10 par adresse IP par heure,
  5 essais de code par mail. Connexion d'un appareil : environ 1 an, prolongée à l'usage.
- [ ] Tester la réception d'un vrai mail de connexion sur le serveur.
- [ ] Réglage DNS **SPF** du domaine `cmath.xyz` pour que les mails ne tombent pas
  en spam (**à venir**, à faire ensemble).

---

## 8. Premier lancement du site

- [x] Écran d'accueil (21/12/2026) : `index.php`, titre MiamMiam, personne connectée,
  boutons Réglages et Connexion/Déconnexion, six gros boutons (Recettes, Courses, Cave,
  Congélateur, Garde-manger, Planification des repas). Seul Recettes aura bientôt sa page ;
  les autres affichent « bientôt ».
- [x] Site installable comme une appli (PWA) : `manifest.webmanifest`, `sw.js`, icônes
  dans `assets/icones/`.
- [x] Police Fredoka hébergée dans le dépôt (`assets/fonts/`, licence `OFL.txt`) et icônes
  Fluent Emoji de Microsoft (`assets/icones/3d/` et `assets/icones/couleur/`, licence MIT
  dans `assets/icones/LICENSE`). Aucun appel à Google Fonts.

- [x] Page d'installation `installation.php` : crée et met à jour les tables `mm_…`
  (étapes numérotées dans `inc/schema.php`, numéro de la dernière étape appliquée gardé dans
  `mm_parametres`). Tant qu'aucun administrateur n'existe, la page est ouverte ; ensuite elle
  est réservée aux administrateurs. Quand une nouvelle version du site demande une mise à jour
  de la base, un bandeau jaune le signale aux administrateurs.
- [x] Création du premier administrateur sur cette même page : prénom, adresse mail et, pour
  prouver qu'on est le propriétaire du site, le **mot de passe de la base MySQL** (celui de
  `config.php`). L'administrateur est connecté tout de suite, sans mail.
- [ ] Tables créées et premier administrateur (Chris) créé sur le serveur.
- [x] Page **Membres** (`membres.php`, administrateurs) : ajouter un membre (prénom, mail, rôle,
  mail d'invitation facultatif), nommer ou retirer un administrateur, désactiver un membre
  (déconnecté aussitôt de tous ses appareils) ou le réactiver, corriger un prénom.
- [x] Page **Réglages** (`reglages.php`, engrenage) : prénom, « Partager mes recettes »,
  déconnexion de tous ses appareils, liens Membres et Installation pour les administrateurs.

- [x] Recettes, première partie (PR « Formulaire d'une recette ») : étape 2 de la base,
  formulaire `recette-modifier.php` (création et modification), fiche `recette.php`,
  liste simple `recettes.php`. **Après la fusion, ouvrir `installation.php` et toucher
  « Créer / mettre à jour les tables »** (un bandeau jaune le rappelle aux administrateurs).
- [x] Photos : envoyées dans le dossier `photos/` du site (créé automatiquement, avec un
  `.htaccess` qui y interdit tout script). Chaque photo est réduite dans le navigateur, puis
  convertie par le serveur en WebP : une grande image (1600 px) et une vignette (480 px).
  Ce dossier n'est pas dans Git et le déploiement n'y touche jamais : il fait partie de la
  sauvegarde (voir « Sauvegarde et restauration »).

- [x] Page **Recettes** complète (`recettes.php`, `assets/js/recettes.js`, `api.php`) :
  recherche, pop-up Filtrer (bulles par groupe, ingrédients avec/sans, compteurs, filtre par
  défaut enregistré pour chaque membre), options d'affichage mémorisées, sélection multiple.
  Pas de nouvelle table : les réglages vont dans la colonne `reglages` de `mm_utilisateurs`.

- [x] **Fiche recette** complète (`recette.php`, `assets/js/recette.js`) : quantités
  recalculées par − / +, lignes à barrer, étapes à cocher, minuteurs (gardés si on recharge,
  sonnerie et vibration), ma note et moyenne des autres, « Je l'ai faite aujourd'hui »,
  recette privée, « Copier dans mes recettes » (photos comprises), impression propre,
  mode cuisine (une étape à la fois, écran gardé allumé quand le navigateur le permet).

Tables créées par l'étape 2 : `mm_groupes` et `mm_libelles` (groupes de libellés, remplis au
départ avec Type de plat, Source, Régime, Saison, Occasion), `mm_recettes`,
`mm_recettes_libelles`, `mm_ingredients` (lignes d'ingrédients analysées), `mm_photos`,
`mm_notes` (une note par membre), `mm_cuisinees` (« je l'ai faite »), `mm_liens` (recettes liées).

Table créée par l'étape 18 : `mm_garde_manger` (produits suivis dans le garde-manger du foyer, leur état et leur date).

Tables créées par l'étape 16 : `mm_reserves_lieux` (congélateurs et leurs tiroirs), `mm_reserves_produits` (ce qu'ils contiennent) et
`mm_reserves_habitues` (« Déjà congelés »). La colonne `congelateur` de `mm_foyers` garde les durées de conservation réglées par le foyer.

Tables créées par l'étape 10 : `mm_vins` (fiches de la cave du foyer), `mm_vins_photos`, `mm_vins_avis` (note, favori et
commentaire de chaque membre), `mm_vins_mouvements` (entrées et sorties), `mm_vins_textes` (descriptifs des régions et appellations).

Tables créées par l'étape 13 : `mm_vins_contacts` (vignerons, cavistes, magasins…) et `mm_vins_contacts_differents`. L'étape 14 crée un
contact pour chaque « Acheté chez » déjà écrit.

Table créée par l'étape 9 : `mm_courses_habitues` (produits habituels du foyer).

Tables créées par l'étape 7 : `mm_foyers`, `mm_foyers_membres`, `mm_courses_listes`, `mm_courses_lignes`,
`mm_courses_rayons` (rayon choisi à la main pour un article).

Tables créées par l'étape 1 : `mm_parametres`, `mm_utilisateurs`, `mm_jetons` (liens et codes,
seule leur empreinte est gardée), `mm_appareils` (connexions d'environ 1 an),
`mm_demandes` (pour limiter les envois de mails).

---

## 9. Réinstaller depuis zéro

À suivre dans l'ordre. Les étapes marquées *(à venir)* seront précisées quand
la partie correspondante existera.

1. **Hébergement** : avoir un hébergement OVH Perso et créer (s'il n'existe pas) le dossier
   `/home/devallt/cmath/MiamMiam`. Ne rien toucher en dehors de ce dossier.
2. **Base de données** : dans l'espace client OVH (*Web Cloud > Hébergements >
   Bases de données*), créer une base MySQL dédiée. Noter le serveur, le nom de la base
   et l'utilisateur ; choisir un mot de passe et le garder dans un endroit sûr
   (gestionnaire de mots de passe), **pas** dans ce dépôt.
3. **Copie locale** : récupérer le code sur le PC :
   ```bash
   cd /home/chris/Documents/Cuisine
   git clone https://github.com/cdevalland/MiamMiam.git
   ```
   (ou `git pull` si le dossier existe déjà).
4. **Secrets GitHub** : dans *Settings > Secrets and variables > Actions* du dépôt,
   vérifier ou recréer `FTP_SERVER`, `FTP_USERNAME` et `FTP_PASSWORD`
   (valeurs dans l'espace client OVH, *FTP - SSH*).
5. **Configuration** : copier `config.sample.php` en `config.php`, le remplir avec les
   informations de l'étape 2, puis l'envoyer avec FileZilla dans
   `/home/devallt/cmath/MiamMiam/`. Vérifier avec https://cmath.xyz/MiamMiam/verification.php (tout doit être ✅).
6. **Déploiement** : lancer le workflow de déploiement (merge sur `main`, ou relance
   manuelle dans l'onglet *Actions* de GitHub) pour envoyer les fichiers du site.
7. **Tables** : ouvrir https://cmath.xyz/MiamMiam/installation.php et toucher
   « Créer / mettre à jour les tables ».
8. **Administrateur** : sur la même page, créer le premier administrateur (prénom, mail,
   mot de passe de la base MySQL). Ajouter ensuite les membres depuis la page Membres.
   Si on a une sauvegarde, la restaurer à la place des étapes 7 et 8 : les membres y sont déjà.
9. **Photos** : si on a une sauvegarde, renvoyer aussi le dossier des photos
   (voir « Sauvegarde et restauration »).
10. **Mails** : vérifier le réglage SPF du domaine `cmath.xyz` et tester la réception
    d'un mail de connexion (bouton Connexion, puis son adresse).
11. **Vérification** : ouvrir https://cmath.xyz/MiamMiam/ et se connecter.

---

## Sauvegarde et restauration

La base et le dossier `photos/` n'existent **que sur le serveur OVH**. Le code, lui, est sur
GitHub et dans la copie locale : pas besoin de le sauvegarder.

**Sauvegarder** : *Réglages > Administration > Sauvegarde* (`sauvegarde.php`, administrateurs).
Le fichier `miammiam-….zip` contient `miammiam.sql` (toute la base) et `photos/`. Il est envoyé
directement au navigateur : aucune copie ne reste sur le serveur. Un bandeau le rappelle sur
l'accueil des administrateurs quand la dernière sauvegarde a plus de 3 mois.
Le fichier contient les adresses mail des membres : ne pas le partager ni le mettre dans Git.

Pas dans la sauvegarde : `config.php` (mot de passe de la base, à refaire avec
`config.sample.php`), ni les connexions en cours et les accès des IA (chacun se reconnecte par
mail et relie de nouveau Claude ou Mistral).

**Restaurer depuis MiamMiam** : même page, « Restaurer une sauvegarde ». Le site montre ce que
contient le fichier avant de demander confirmation, remet les photos absentes du serveur (sans en
effacer), puis remplace toute la base. La base d'avant est mise de côté dans
`inc/avant-restauration.sql.gz` (dossier interdit depuis le web) : elle est remise toute seule si la
restauration échoue, et un bouton permet d'y revenir ensuite.

**Restaurer à la main**, si le site ne marche plus (remplace **tout** ce que contient la base).
Pour revenir à la base mise de côté, récupérer `inc/avant-restauration.sql.gz` avec FileZilla et
l'importer à l'étape 3 à la place de `miammiam.sql`.

1. Si le site marche encore, télécharger d'abord une sauvegarde de l'état actuel.
2. Décompresser le fichier `miammiam-….zip` sur l'ordinateur.
3. Espace client OVH, *Hébergements web > (votre hébergement) > Bases de données* : bouton
   « ⁝ » de la base **`devalltmiammiam`** (vérifier le nom), puis *Importer un fichier*. Choisir
   `miammiam.sql`, cocher *Vider la base de données avant l'import*, puis *Confirmer*.
4. Avec FileZilla, envoyer le contenu du dossier `photos/` dans
   `/home/devallt/cmath/MiamMiam/photos/`, et nulle part ailleurs.
5. Ouvrir le site et se reconnecter par mail. Si un bandeau jaune annonce une mise à jour de la
   base (sauvegarde plus ancienne que le site), ouvrir `installation.php` et la lancer.

---

## 10. Historique

| Date | Ce qui a été fait |
|---|---|
| 20/12/2026 | Choix de faire MiamMiam sur mesure en PHP/MySQL, compatible OVH Perso. |
| 21/12/2026 | Dossier du site fixé : `/home/devallt/cmath/MiamMiam`, adresse https://cmath.xyz/MiamMiam/. |
| 21/12/2026 | Dépôt GitHub `cdevalland/MiamMiam` et copie locale mis en place. |
| 21/12/2026 | Secrets FTP créés dans GitHub (`FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`). |
| 21/12/2026 | Base MySQL dédiée créée sur `devalltmiammiam.mysql.db`. |
| 21/12/2026 | Création de ce fichier `installation.md`. |
| 21/12/2026 | Écran d'accueil, PWA, `config.sample.php`, `.gitignore`, `.htaccess` et workflow de déploiement FTP `deploy.yml`. |
| 21/12/2026 | Premier envoi en FTPS refusé par OVH (rien d'écrit) ; passage du workflow en FTP simple. |
| 21/12/2026 | Premier déploiement réussi. Ajout de `inc/bdd.php` (connexion MySQL) et de la page `verification.php`. |
| 21/12/2026 | `config.php` déposé sur le serveur ; page de vérification entièrement verte (connexion MySQL OK). |
| 21/12/2026 | Page d'installation (tables `mm_…`, premier administrateur), connexion par lien magique et code à 6 chiffres, pages Membres et Réglages. |
| 21/12/2026 | Étape 2 de la base (recettes, libellés, photos…), formulaire de création et de modification d'une recette avec photos, fiche recette simple. |
| 21/12/2026 | Page Recettes : recherche, pop-up Filtrer, options d'affichage, sélection multiple. |
| 21/12/2026 | Fiche recette complète : quantités ajustables, minuteurs, notes, « je l'ai faite », copie, mode cuisine. |
| 21/12/2026 | Étape 3 de la base : le libellé Source « IGBA » devient « IG Bas » (les recettes gardent leur libellé). |
| 21/12/2026 | Import d'une recette depuis un lien (fiches schema.org/Recipe) et test des connexions sortantes dans `verification.php`. |
| 21/12/2026 | Étape 4 de la base et connecteur Claude (`mcp.php`, `autoriser.php`, `oauth-*.php`) : créer une recette depuis une photo dans l'application Claude. **Après la fusion, ouvrir `installation.php` et mettre à jour les tables**, puis suivre Réglages > Connecteur Claude. Le fichier `.htaccess` contient l'adresse `/MiamMiam/` (ligne `RewriteBase`) : à changer si le site change de dossier. |
| 21/12/2026 | Formulaire d'une recette : coller une photo depuis le presse-papier, rogner et tourner une photo (nouvelle ou déjà enregistrée). Rien à faire sur le serveur. |
| 22/12/2026 | Fiche recette : photos en plein écran, vraie sonnerie des minuteurs (même iPhone en silencieux), écran gardé allumé pendant un minuteur, pendule en mode cuisine ; tuile « Coller une photo » sur tous les téléphones. Rien à faire sur le serveur. |
| 22/12/2026 | Tuile « Coller une photo » : vraie zone de collage (le clavier reste ouvert, presse-papier du clavier Android) ; mise en page plus solide avec une grande taille de police. Rien à faire sur le serveur. |
| 22/12/2026 | Photos sur téléphone : tuiles « Prendre une photo » (appareil) et « Choisir dans la galerie » ; tuile « Coller une photo » cachée (Android refuse de coller une image dans une page web), elle reste sur ordinateur. Rien à faire sur le serveur. |
| 22/12/2026 | Téléphone : la tuile « Choisir dans la galerie » devient « Ajouter une photo ». Rien à faire sur le serveur. |
| 22/12/2026 | Étape 5 de la base : groupe de libellés « Cuisson » (Four, Cocotte, Basse température, Vapeur ; plusieurs choix, éteint par défaut dans le filtre). **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 22/12/2026 | Étape 6 de la base : groupe « Cuisson » placé juste après « Source » (avant « Régime »). **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 22/12/2026 | Photo de la page (livre ou manuscrit) gardée dans la recette : page `photo-page.php`, dont Claude donne le lien après avoir créé la recette. Rien à faire sur le serveur. |
| 22/12/2026 | Le connecteur accepte aussi Mistral (Réglages > Connecteur IA). Rien à faire sur le serveur. |
| 22/12/2026 | Étape 7 de la base : listes de courses et foyers (tables `mm_foyers`, `mm_foyers_membres`, `mm_courses_listes`, `mm_courses_lignes`, `mm_courses_rayons`), page `courses.php`, bloc « Mon foyer » dans Réglages. **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 22/12/2026 | Étape 8 de la base : planification des repas (tables `mm_planning_repas` et `mm_planning_plats`, réglages dans `mm_foyers`), page `planification.php`, bouton « Planifier » sur la fiche recette. **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 22/12/2026 | Étape 9 de la base : produits habituels dans les courses (table `mm_courses_habitues`), rayon « Conserves ». **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 22/12/2026 | Courses : le nom d'un article se change dans sa fenêtre « ··· ». Rien à faire sur le serveur. |
| 22/12/2026 | Étape 10 de la base : cave à vin du foyer (tables `mm_vins`, `mm_vins_photos`, `mm_vins_avis`, `mm_vins_mouvements`, `mm_vins_textes`), pages `cave.php`, `vin.php` et `vin-modifier.php`. **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 22/12/2026 | Étape 11 de la base : le connecteur IA gère la cave (`inc/connecteur-cave.php`, `photo-vin.php`). **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 23/12/2026 | Étape 12 de la base : plan de la cave (tables `mm_vins_lieux` et `mm_vins_places`), page `cave-plan.php`. **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 23/12/2026 | Étapes 13 et 14 de la base : contacts de la cave (tables `mm_vins_contacts` et `mm_vins_contacts_differents`), pages `contacts.php` et `contact.php`. **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 23/12/2026 | Étape 15 de la base : carte de la cave (colonnes `lieu`, `lon` et `lat` dans `mm_vins`), page `cave-carte.php`. **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 23/12/2026 | Statistiques de la cave : page `cave-stats.php` (onglet « Stats »). Rien à faire sur le serveur. |
| 23/12/2026 | Fiche d'un vin : bouton « Modifier » sur un achat déjà noté (nombre, prix, vendeur, date). Rien à faire sur le serveur. |
| 23/12/2026 | Étape 16 de la base : congélateur du foyer (tables `mm_reserves_lieux`, `mm_reserves_produits` et `mm_reserves_habitues`, colonne `congelateur` dans `mm_foyers`), page `congelateur.php`. **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 23/12/2026 | Étape 17 de la base : adresse des vignerons sur la carte de la cave (colonnes `situe`, `lon` et `lat` dans `mm_vins_contacts`), trouvée par le service de l'IGN (`data.geopf.fr`). **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 23/12/2026 | Étape 18 de la base : garde-manger du foyer (table `mm_garde_manger`), page `garde-manger.php`, liens avec les courses, les recettes et le planning. **Après la fusion, ouvrir `installation.php` et mettre à jour les tables.** |
| 24/12/2026 | Page `sauvegarde.php` (Réglages > Administration > Sauvegarde) : télécharger la base et les photos, rappel sur l'accueil des administrateurs après 3 mois. Rien à faire sur le serveur. |
| 24/12/2026 | Bouton « Restaurer » dans la page Sauvegarde (`inc/restauration.php`), avec retour possible à la base d'avant. Rien à faire sur le serveur. |
| 24/12/2026 | Créer une recette depuis un fichier (page web enregistrée, PDF, Word, LibreOffice, RTF, texte) : `inc/import-fichier.php`, et PDF.js dans `assets/pdfjs/`. Rien à faire sur le serveur. |
| 24/12/2026 | Nouvelle recette : les cadres d'import par lien et par fichier ne s'ouvrent qu'à la demande (ligne « Importer depuis »). Rien à faire sur le serveur. |
