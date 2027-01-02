# Installer MiamMiam

Ce guide explique comment installer MiamMiam chez soi, sur un hébergement web ordinaire. Il n'y a
rien à compiler : on copie des fichiers, on remplit un fichier de configuration, puis on termine
dans le navigateur.

Dans tout le guide, `https://www.exemple.fr/cuisine/` représente l'adresse de ton site. Remplace-la
par la tienne.

- [Ce qu'il faut](#ce-quil-faut)
- [Installation](#installation)
- [Vérifier que tout marche](#vérifier-que-tout-marche)
- [Mettre à jour](#mettre-à-jour)
- [Déploiement automatique avec GitHub (facultatif)](#déploiement-automatique-avec-github-facultatif)
- [Sauvegarde et restauration](#sauvegarde-et-restauration)
- [En cas de problème](#en-cas-de-problème)

## Ce qu'il faut

- **PHP 8.1 ou plus**, avec les extensions `pdo_mysql`, `mbstring`, `curl`, `dom`, `zip` et `gd`
  (avec la prise en charge du WebP). La plupart des hébergements mutualisés les ont déjà.
- **Une base MySQL ou MariaDB**.
- **Apache**, avec les fichiers `.htaccess` autorisés et `mod_rewrite`. Avec un autre serveur (nginx
  par exemple), il faut recopier toi-même les règles des fichiers `.htaccess`, sinon `inc/` et
  d'autres fichiers internes seraient lisibles depuis le web.
- **Une adresse en `https://`**, nécessaire pour installer MiamMiam comme une application et pour
  relier une IA.
- **L'envoi de mails par PHP** (fonction `mail()`) : les membres se connectent avec un lien ou un
  code reçu par mail.
- Un logiciel de transfert de fichiers, comme [FileZilla](https://filezilla-project.org/), et les
  identifiants FTP ou SFTP donnés par ton hébergeur.

## Installation

### 1. Créer la base de données

Dans l'espace client de ton hébergeur, crée une base MySQL, de préférence réservée à MiamMiam.
Note quatre informations : le serveur, le nom de la base, l'utilisateur et le mot de passe.

### 2. Récupérer le code

```bash
git clone https://github.com/cdevalland/MiamMiam.git
```

Sans Git, utilise sur la page du dépôt le bouton *Code > Download ZIP*, puis décompresse le fichier.

### 3. Créer `config.php`

Copie `config.sample.php` sous le nom `config.php`, dans le même dossier. Les valeurs du modèle sont
des exemples : **remplace-les toutes par les tiennes**.

```php
return [
    'db' => [
        'serveur'      => 'localhost',        // donné par l'hébergeur
        'base'         => 'nom_de_la_base',
        'utilisateur'  => 'utilisateur',
        'mot_de_passe' => 'mot de passe de la base',
        'port'         => 3306,
        'prefixe'      => 'mm_',              // début du nom des tables
    ],

    // Adresse publique du site, avec la barre oblique finale
    'url' => 'https://www.exemple.fr/cuisine/',

    // Adresse d'où partent les mails de connexion
    'mail_expediteur' => 'miammiam@exemple.fr',
];
```

- Dans le modèle, la ligne `mail_expediteur` est désactivée par `//`. Sans elle, les mails partent de
  `miammiam@` suivi du domaine de ton site. Pour une autre adresse, enlève ces deux barres et
  indique-la, toujours avec ton propre domaine.
- `config.php` contient un mot de passe : ne le partage pas et ne le mets jamais dans Git
  (`.gitignore` l'écarte déjà).

### 4. Indiquer le dossier du site dans `.htaccess`

Dans le fichier `.htaccess` à la racine du projet, adapte la ligne `RewriteBase` au chemin de ton
adresse :

| Adresse du site | Ligne à écrire |
|---|---|
| `https://www.exemple.fr/cuisine/` | `RewriteBase /cuisine/` |
| `https://cuisine.exemple.fr/` | `RewriteBase /` |

### 5. Envoyer les fichiers

Avec ton logiciel de transfert, envoie tout le contenu du projet, `config.php` compris, dans le
dossier du serveur qui correspond à ton adresse. Vérifie que les fichiers `.htaccess` sont bien
partis (il y en a un à la racine et un dans `inc/`) : leur nom commence par un point et certains
logiciels les cachent. Le dossier `.git` et le dossier `.github` ne servent pas sur le serveur :
ne les envoie pas.

PHP doit pouvoir écrire dans le dossier du site (il y crée `photos/`) et dans `inc/`, utilisé
pendant une restauration. C'est généralement déjà le cas sur un hébergement mutualisé.

### 6. Vérifier la configuration

Ouvre `https://www.exemple.fr/cuisine/verification.php`. Toutes les lignes doivent être ✅ ; en cas de
❌, la page dit quoi corriger. Les lignes ➖ « Lecture d'un autre site » se testent plus tard, une
fois connecté.

### 7. Créer les tables et l'administrateur

Fais cette étape tout de suite après l'envoi des fichiers.

1. Ouvre `https://www.exemple.fr/cuisine/installation.php` et touche « Créer / mettre à jour les
   tables ».
2. Sur la même page, crée le premier administrateur : prénom, adresse mail et **mot de passe de la
   base MySQL**, qui prouve que le site est bien à toi.

Tu es connecté aussitôt, sans mail. La page d'installation est ensuite réservée aux administrateurs.

Tu as déjà une sauvegarde de MiamMiam ? Fais cette étape, puis
[restaure-la](#sauvegarde-et-restauration) : elle remplacera cette base vide.

### 8. Ajouter les membres

Dans *Réglages > Membres*, ajoute chaque personne avec son prénom et son adresse mail. Il n'y a pas
d'inscription libre : seules les adresses de cette liste peuvent se connecter.

### 9. Relier une IA (facultatif)

Chaque membre peut relier son compte Claude ou Mistral depuis *Réglages > Connecteur IA*, où se
trouvent l'adresse à copier et le mode d'emploi.

## Vérifier que tout marche

- **Les mails** : sur un autre appareil, touche *Connexion* et tape ton adresse. Le mail doit arriver
  en quelques minutes.
- **Les photos** : crée une recette avec une photo.
- **L'import depuis un site** : une fois connecté, rouvre `verification.php`. Les lignes « Lecture d'un
  autre site » doivent passer à ✅.
- **Les fichiers protégés** : `https://www.exemple.fr/cuisine/inc/schema.php` et
  `https://www.exemple.fr/cuisine/installation.md` doivent être refusés (erreur 403). S'ils
  s'affichent ou donnent une page blanche, les fichiers `.htaccess` ne sont pas pris en compte.

## Mettre à jour

1. Fais d'abord une [sauvegarde](#sauvegarde-et-restauration).
2. Récupère la nouvelle version (`git pull`, ou un nouveau ZIP) et envoie les fichiers sur le
   serveur. Garde ton `config.php`, ta ligne `RewriteBase` et le dossier `photos/` du serveur.
3. Si un bandeau jaune l'annonce sur l'accueil, ouvre `installation.php` et touche « Créer / mettre à
   jour les tables ». Seuls les administrateurs voient ce bandeau.

## Déploiement automatique avec GitHub (facultatif)

Le fichier `.github/workflows/deploy.yml` envoie le site par FTP à chaque modification de la branche
`main`. Pour t'en servir :

1. Fais une copie (*fork*) du dépôt sur ton compte GitHub, et mets-y ta ligne `RewriteBase`.
2. Dans *Settings > Secrets and variables > Actions* de ta copie, crée quatre secrets :
   `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` et **`FTP_DOSSIER`**. Ce dernier est le dossier de ton
   site, vu depuis la racine de ton compte FTP, avec une barre oblique à la fin (par exemple
   `www/MiamMiam/`). Relis bien cette valeur : c'est là que les fichiers seront écrits.
3. Par sécurité, l'envoi est refusé si ce dossier ne s'appelle pas `MiamMiam`. Si le tien porte un
   autre nom, indique-le dans `deploy.yml`, à la ligne `NOM_ATTENDU`.
4. Dans ce même fichier, `protocol: ftp` envoie le mot de passe sans le chiffrer. Si ton hébergeur
   accepte le FTPS, écris plutôt `protocol: ftps`.
5. Dans l'onglet *Actions*, active les workflows, puis lance celui du déploiement avec
   *Run workflow*.

`config.php`, `photos/` et les fichiers `.md` ne sont jamais envoyés ni supprimés par ce
déploiement. Il faut donc envoyer `config.php` soi-même, une seule fois.

## Sauvegarde et restauration

La base et le dossier `photos/` n'existent **que sur ton serveur** : pense à les sauvegarder.

**Sauvegarder** : *Réglages > Administration > Sauvegarde* (administrateurs). Le fichier
`miammiam-….zip` contient toute la base (`miammiam.sql`) et les photos. Un rappel s'affiche sur
l'accueil des administrateurs quand la dernière sauvegarde a plus de 3 mois. Ce fichier contient les
adresses mail des membres : ne le partage pas et ne le mets pas dans Git.

La sauvegarde ne contient ni `config.php`, ni les connexions en cours, ni les accès des IA : après
une restauration, chacun se reconnecte par mail et relie de nouveau son IA.

**Restaurer depuis MiamMiam** : même page, « Restaurer une sauvegarde ». Le site montre le contenu du
fichier avant de demander confirmation, remet les photos absentes, puis remplace toute la base. La
base d'avant est mise de côté, et un bouton permet d'y revenir.

**Restaurer à la main**, si le site ne marche plus. Cela remplace **tout** ce que contient la base.

1. Décompresse le fichier `miammiam-….zip` sur ton ordinateur.
2. Dans l'outil de gestion de la base (phpMyAdmin, ou l'espace client de ton hébergeur), choisis la
   base de MiamMiam, vérifie bien son nom, puis importe `miammiam.sql`.
3. Envoie le contenu du dossier `photos/` dans le dossier `photos/` du site.
4. Ouvre le site et reconnecte-toi par mail. Si un bandeau jaune annonce une mise à jour de la base,
   ouvre `installation.php` et lance-la.

Pour revenir plutôt à la base mise de côté pendant une restauration, récupère sur le serveur
`inc/avant-restauration.sql.gz` et importe ce fichier à l'étape 2.

## En cas de problème

| Ce qui se passe | À vérifier |
|---|---|
| Erreur 500 sur toutes les pages | L'hébergeur refuse peut-être une ligne de `.htaccess` : regarde le journal d'erreurs. Vérifie aussi la version de PHP. |
| « config.php est absent du serveur » | Le fichier doit être à côté de `index.php` et s'appeler exactement `config.php`. |
| « Connexion à la base impossible » | Ouvre `verification.php` : la page dit si c'est le serveur, le nom de la base ou le mot de passe. |
| Le mail de connexion n'arrive pas | Regarde dans les spams, vérifie `mail_expediteur`, puis le réglage SPF du domaine chez ton hébergeur. |
| Les photos sont refusées | L'extension `gd` doit accepter le WebP, et PHP doit pouvoir écrire dans le dossier du site. |
| L'IA n'arrive pas à se relier | Vérifie `RewriteBase` dans `.htaccess`, `url` dans `config.php`, et que le site est en `https://`. |
