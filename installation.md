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
| Déploiement | GitHub Actions → FTP, à chaque merge sur `main` (à venir) |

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
- [ ] Écrire le workflow `.github/workflows/deploy.yml` (**à venir**). Il devra :
  - envoyer uniquement dans `cmath/MiamMiam/` ;
  - ne rien supprimer en dehors de ce dossier ;
  - **exclure `config.php`** (il n'existe que sur le serveur) ;
  - **exclure le dossier des photos** (les photos des recettes vivent sur le serveur).
- [ ] Vérifier un premier déploiement réel (**à venir**).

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

- [ ] Ajouter `config.php` au fichier `.gitignore` du dépôt (**à venir**, avec le code).
- [ ] Fournir un modèle `config.sample.php` dans le dépôt (**à venir**, avec le code).
- [ ] Créer `config.php` (**à venir**) :
  1. copier `config.sample.php` en `config.php` sur son PC ;
  2. y mettre : serveur MySQL, nom de la base, utilisateur, mot de passe
     (valeurs trouvées dans l'espace client OVH, voir section 5) ;
  3. l'envoyer avec **FileZilla** dans `/home/devallt/cmath/MiamMiam/` ;
  4. ne jamais l'ajouter à Git.

L'envoi automatique (section 4) ne touche jamais à ce fichier.

---

## 7. Envoi des mails de connexion

La connexion au site se fera par un lien (et un code à 6 chiffres) reçu par mail.

- [x] Décidé : les mails partiront de l'hébergement OVH, depuis une adresse `@cmath.xyz`.
- [ ] Réglage DNS **SPF** du domaine `cmath.xyz` pour que les mails ne tombent pas
  en spam (**à venir**, à faire ensemble).

---

## 8. Premier lancement du site

- [ ] Page d'installation qui crée les tables `mm_…` dans la base (**à venir**).
- [ ] Création du premier compte administrateur (**à venir**).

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
   `/home/devallt/cmath/MiamMiam/`. *(à venir)*
6. **Déploiement** : lancer le workflow de déploiement (merge sur `main`, ou relance
   manuelle dans l'onglet *Actions* de GitHub) pour envoyer les fichiers du site.
   *(à venir)*
7. **Tables** : ouvrir la page d'installation du site pour créer les tables `mm_…`.
   *(à venir)*
8. **Administrateur** : créer le premier compte administrateur. *(à venir)*
9. **Photos** : si on restaure une sauvegarde, renvoyer le dossier des photos avec
   FileZilla (il n'est pas dans Git). *(à venir)*
10. **Mails** : vérifier le réglage SPF du domaine `cmath.xyz` et tester la réception
    d'un mail de connexion. *(à venir)*
11. **Vérification** : ouvrir https://cmath.xyz/MiamMiam/ et se connecter.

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
