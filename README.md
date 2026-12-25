# TCG L2 Info - Projet PHP

Jeu de cartes à collectionner de la promo L2 Informatique (Université de Guyane), en PHP procédural + MySQL.

## Fonctionnalités

- **Accueil du jeu** (`index.php`) : réserve de 6 boosters gratuits de 5 cartes (1 nouveau toutes les 10 min, bouton « Tout ouvrir »), progression, place au classement, « beaux tirages » récents
- **Catalogue des cartes** (`catalogue.php`, réservé aux joueurs connectés : les visiteurs ne voient que les raretés) avec recherche, filtre par catégorie et par rareté
- **Boutique** (`boutique.php`) : boosters classique / prestige / à thème et cartes du jour, payés en **Octets** (monnaie du jeu)
- **Collection** (`collection.php`) : progression par catégorie, cartes manquantes, recyclage des doublons en Octets
- **Marché** (`marche.php`) : vendre ses cartes à prix fixe, acheter celles des autres (transaction SQL)
- **Échanges** (`echanges.php`) : proposer une carte contre une carte, accepter / refuser / annuler (transaction SQL)
- **Anti-malchance** : Legendarius garantie dans le 80e booster ouvert sans en avoir eu, Mythicus dans le 200e (colonnes `users.pity_legendarius` et `users.pity_mythicus`)
- **Memory game** (`memory.php`) : paires avec les cartes possédées en double, +10 Octets par victoire, au plus 50 Octets toutes les 5 h
- **Classement** (`classement.php`) : points par carte différente selon la rareté
- **Comptes utilisateurs** : inscription, connexion, déconnexion, suppression de son compte (`compte.php`)
- **Cookies** :
  - `favoris` : liste des cartes favorites (ajouter, retirer, changer l'ordre, tout supprimer)
  - `theme` : thème sombre (par défaut) / clair
  - `dernier_pseudo` : « se souvenir de mon pseudo » sur la page de connexion
- **Relations many-to-many** :
  - `carte_categorie` : une carte a plusieurs catégories, une catégorie contient plusieurs cartes
  - `collection` : un joueur possède plusieurs cartes, une carte est possédée par plusieurs joueurs
- **Administration** (`admin/`, réservée aux utilisateurs avec le rôle `admin`) : CRUD des cartes, des catégories et des utilisateurs, gestion de l'argent (Octets) et des cartes de tous les participants, admins compris (ajouter, transférer d'un compte à un autre, retirer)
- **Mail automatique via SMTP** à l'inscription et à la suppression du compte (`includes/mail.php`, écrit à la main avec `fsockopen`)

## Arborescence

```
index.php            point d'entrée : accueil du jeu
install.php          crée la base, les tables, importe les cartes, crée l'admin
config.php           paramètres BDD et SMTP
carte.php            détail d'une carte
inscription.php / connexion.php / deconnexion.php / compte.php
catalogue.php / boutique.php / collection.php / marche.php / echanges.php / classement.php
favoris.php / theme.php
includes/            db.php, fonctions.php, mail.php, header.php, footer.php, cartes_obtenues.php
admin/               index.php, cartes.php, carte_form.php, categories.php, utilisateurs.php, argent.php, cartes_joueurs.php
css/style.css
images/cartes/       images des cartes
data/cartes.json     cartes importées par install.php
outils/              importer_univers.php : crée des cartes à partir d'animes / jeux (à lancer dans un terminal)
Dockerfile, docker-compose.yml
```

## Lancer le projet sur sa machine

Deux méthodes au choix :

- **Méthode 1 : Docker** (recommandée) : les mêmes commandes sur Linux et sur Windows, et tout est déjà configuré (PHP, MySQL, serveur de mails, phpMyAdmin).
- **Méthode 2 : sans Docker** : avec UwAMP, WAMP ou XAMPP sur Windows, avec PHP et MariaDB installés à la main sur Linux.

Dans les deux cas, il faut d'abord **récupérer le code**.

### Étape 0 : récupérer le code

Installer Git si besoin :

- **Linux** (Ubuntu / Debian) : `sudo apt install git`
- **Windows** : télécharger et installer [Git for Windows](https://git-scm.com/download/win) (garder les options par défaut), puis ouvrir **Git Bash** ou **PowerShell**

Puis cloner le dépôt :

```bash
git clone https://github.com/Matthys333/Projet-PHP-TCG.git
cd Projet-PHP-TCG
```

Sans Git, on peut aussi télécharger le ZIP depuis GitHub (bouton vert **Code** puis **Download ZIP**) et le décompresser.

---

### Méthode 1 : avec Docker (Linux et Windows)

#### 1. Installer Docker

- **Windows 10 / 11** : installer [Docker Desktop](https://www.docker.com/products/docker-desktop/) (garder l'option « WSL 2 » cochée), redémarrer le PC si demandé, puis **lancer Docker Desktop** et attendre qu'il indique « Engine running ».
- **Linux** (Ubuntu / Debian) :

  ```bash
  sudo apt update
  sudo apt install docker.io docker-compose-v2
  sudo usermod -aG docker $USER
  ```

  Se déconnecter puis se reconnecter de sa session (pour pouvoir utiliser `docker` sans `sudo`).
  Si le paquet `docker-compose-v2` n'existe pas sur votre version, suivre la [documentation officielle de Docker](https://docs.docker.com/engine/install/).

Vérifier que tout marche : `docker compose version` doit afficher un numéro de version.

#### 2. Démarrer le site

Dans le dossier `Projet-PHP-TCG` (terminal sur Linux, PowerShell ou Git Bash sur Windows) :

```bash
docker compose up -d --build
```

La première fois, Docker télécharge les images (quelques minutes). Attendre ensuite **30 secondes** que MySQL finisse de démarrer.

#### 3. Installer la base de données (une seule fois)

1. Ouvrir **http://localhost:8080/install.php**
2. La page crée la base, les tables et importe les 67 cartes
3. Remplir le formulaire pour créer le **compte administrateur** (pseudo, email, mot de passe de 8 caractères minimum)

Si la page affiche « Impossible de se connecter à MySQL », MySQL n'a pas fini de démarrer : attendre un peu et recharger la page.

#### 4. Jouer

| Adresse | Contenu |
|---|---|
| http://localhost:8080 | le site |
| http://localhost:8025 | Mailpit : les mails envoyés par le site (inscription, suppression de compte) |
| http://localhost:8081 | phpMyAdmin (utilisateur `tcg`, mot de passe `tcg_mdp`) |

#### Commandes utiles

| Commande | Effet |
|---|---|
| `docker compose stop` | arrête le site (les comptes et les cartes sont gardés) |
| `docker compose up -d` | relance le site |
| `docker compose up -d --build` | relance le site **après une modification du code** (obligatoire, sinon l'ancienne version reste affichée) |
| `docker compose down -v` | ⚠ supprime tout, base de données comprise (il faudra relancer `install.php`) |

Si un port est déjà utilisé (erreur `port is already allocated`), changer le premier nombre dans `docker-compose.yml`, par exemple `"8090:80"` au lieu de `"8080:80"`, puis utiliser http://localhost:8090.

---

### Méthode 2 : sans Docker

#### Windows avec UwAMP, WAMP ou XAMPP

**La base de données n'a pas besoin d'être créée à la main** : il n'y a pas de fichier `.sql` à importer. Le fichier `install.php` crée la base `tcg_l2`, toutes les tables et les 67 cartes à partir d'un MySQL vide.

1. Installer et lancer le serveur :
   - [UwAMP](https://www.uwamp.com/) : lancer `UwAmp.exe`, puis vérifier que **Apache** et **MySQL** sont démarrés ;
   - [WampServer](https://www.wampserver.com/) : l'icône WAMP doit devenir **verte** ;
   - [XAMPP](https://www.apachefriends.org/) : démarrer **Apache** et **MySQL** dans le panneau.
2. Placer le dossier du projet dans le dossier web du serveur :
   - UwAMP : `UwAmp\www\Projet-PHP-TCG`
   - WAMP : `C:\wamp64\www\Projet-PHP-TCG`
   - XAMPP : `C:\xampp\htdocs\Projet-PHP-TCG`
3. Rien à modifier dans `config.php` : le site se connecte à MySQL avec l'utilisateur `root` et essaie tout seul les deux mots de passe par défaut, **vide** (WAMP, XAMPP) puis **`root`** (UwAMP). Le port par défaut est `3306`. Si votre MySQL utilise un autre port (par exemple `3307` pour MariaDB dans WAMP), changer `'3306'` dans la ligne `DB_PORT` de `config.php`. Si votre mot de passe `root` est différent, le mettre dans la ligne `DB_PASS`.
4. Ouvrir **http://localhost/Projet-PHP-TCG/install.php** et créer le compte administrateur.
5. Ouvrir **http://localhost/Projet-PHP-TCG/** et jouer.

Le site fonctionne avec **PHP 7.0 ou plus récent** (la version de PHP par défaut d'UwAMP suffit) et MySQL 5.7 ou plus récent.

#### Linux (Ubuntu / Debian) avec PHP et MariaDB

1. Installer PHP, l'extension MySQL et MariaDB :

   ```bash
   sudo apt update
   sudo apt install php-cli php-mysql mariadb-server
   ```

2. Créer un utilisateur MySQL pour le site (sur Ubuntu, `root` ne peut pas se connecter depuis PHP sans mot de passe) :

   ```bash
   sudo mysql -e "CREATE USER 'tcg'@'localhost' IDENTIFIED BY 'tcg_mdp'; GRANT ALL PRIVILEGES ON tcg_l2.* TO 'tcg'@'localhost';"
   ```

3. Dans le dossier `Projet-PHP-TCG`, lancer le serveur web intégré de PHP en lui donnant l'utilisateur créé :

   ```bash
   DB_USER=tcg DB_PASS=tcg_mdp php -S localhost:8000
   ```

   Laisser ce terminal ouvert pendant qu'on utilise le site (Ctrl+C pour l'arrêter).
4. Ouvrir **http://localhost:8000/install.php** et créer le compte administrateur.
5. Ouvrir **http://localhost:8000** et jouer.

#### Les mails sans Docker

Le site fonctionne sans serveur de mails (l'inscription marche, seul le mail de bienvenue n'est pas envoyé). Pour recevoir les mails :

- en local, installer et lancer [Mailpit](https://mailpit.axllent.org/) : il écoute sur le port 1025 (déjà la valeur par défaut de `config.php`) et affiche les mails sur http://localhost:8025 ;
- ou utiliser un vrai compte, par exemple Gmail avec un mot de passe d'application : dans `config.php`, mettre `SMTP_HOST` à `smtp.gmail.com`, `SMTP_PORT` à `587`, `SMTP_TLS` à `oui`, et remplir `SMTP_USER` / `SMTP_PASS` (ne pas envoyer ces identifiants sur GitHub).

---

### Se connecter à l'administration

Se connecter sur le site avec le compte administrateur créé dans `install.php` : un lien **Admin** apparaît dans le menu du haut (gestion des cartes, des catégories et des utilisateurs).

## Ajouter des cartes

### Une carte à la fois

Dans l'administration : **Admin → Cartes → Ajouter une carte** (nom, description, rareté, image, catégories).

### Des univers entiers, automatiquement

Le script `outils/importer_univers.php` crée les cartes de plusieurs univers d'un coup (One Piece, Bleach, Sonic, Elden Ring...). Ce n'est pas une page du site : il se lance **dans un terminal**, depuis le dossier du projet, avec PHP installé sur la machine (extension `openssl` activée) :

```bash
php outils/importer_univers.php
```

Pour un seul univers :

```bash
php outils/importer_univers.php "One Piece"
```

Pour chaque univers, il récupère les 15 personnages les plus populaires, télécharge leur image dans `images/cartes/` et les ajoute à `data/cartes.json`, avec une catégorie au nom de l'univers (donc un booster à thème par univers). Le personnage le plus populaire devient Arcanus, les moins populaires Vulgaris.

- **Animes et mangas** : les personnages viennent de l'API publique d'[AniList](https://anilist.co), triés par nombre de fans. Les personnages qui viennent surtout d'une autre œuvre (caméos) sont écartés automatiquement, et on peut corriger un nom ou mettre les noms dans l'ordre japonais (option `renommer` et `ordre_nom` dans le script).
- **Jeux et séries** (Gravity Falls, Sonic, Elden Ring, The Last of Us, Wakfu) : les images viennent des wikis Fandom, et la liste des personnages est écrite dans le script, du plus rare au plus commun.

La liste des univers, le nombre de cartes par univers et l'échelle des raretés se règlent en haut du script. Les wikis Fandom refusent parfois les téléchargements trop rapides : le script réessaie, et s'il manque encore des images il suffit de le relancer, il n'ajoute que les cartes manquantes.

Ensuite, pour mettre les nouvelles cartes dans la base : ouvrir à nouveau **install.php**. Il ajoute les cartes de `data/cartes.json` qui ne sont pas encore dans la base, sans toucher aux comptes ni aux collections. Avec Docker, pas besoin de reconstruire : les dossiers `images/cartes` et `data` sont partagés entre la machine et le conteneur (les images envoyées depuis l'administration sont donc enregistrées dans le projet, et ne disparaissent plus à la reconstruction).

Les noms et descriptions sont créés automatiquement (par exemple « Personnage principal de One Piece ») : on peut les modifier dans `data/cartes.json` avant l'import, ou dans l'administration après.

Les images appartiennent à leurs auteurs (studios, éditeurs) ; elles sont utilisées ici uniquement dans le cadre d'un projet de cours non commercial.

## Sécurité

- Toutes les requêtes avec des données de l'utilisateur utilisent des **requêtes préparées** (`mysqli_prepare`) : pas d'injection SQL
- Tout ce qui est affiché passe par `htmlspecialchars` (fonction `e()`) : pas de faille XSS
- Mots de passe hachés avec `password_hash` / `password_verify`
- Pages d'administration protégées par `admin_obligatoire()` (vérification du rôle en session)
- Les actions qui modifient des données utilisent la méthode POST
