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
- **Administration** (`admin/`, réservée aux utilisateurs avec le rôle `admin`) : CRUD des cartes, des catégories et des utilisateurs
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
admin/               index.php, cartes.php, carte_form.php, categories.php, utilisateurs.php
css/style.css
images/cartes/       images des cartes
data/cartes.json     cartes importées par install.php
Dockerfile, docker-compose.yml
```

## Installation avec WAMP (Windows)

1. Copier le dossier dans `C:/wamp64/www/tcg-php`
2. Vérifier `config.php` (par défaut : utilisateur `root`, mot de passe vide, port 3306 ; mettre 3307 si votre MySQL WAMP est sur ce port)
3. Ouvrir `http://localhost/tcg-php/install.php` et créer le compte administrateur
4. Ouvrir `http://localhost/tcg-php/`

Pour les mails, il faut un serveur SMTP : par exemple [Mailpit](https://mailpit.axllent.org/) en local (port 1025),
ou un vrai compte (ex : Gmail avec un mot de passe d'application : `SMTP_HOST=smtp.gmail.com`, `SMTP_PORT=587`, `SMTP_TLS=oui`).

## Installation avec Docker

```bash
docker compose up -d --build
```

- Site : http://localhost:8080 (aller d'abord sur http://localhost:8080/install.php)
- Mails reçus (Mailpit) : http://localhost:8025
- phpMyAdmin : http://localhost:8081

## Sécurité

- Toutes les requêtes avec des données de l'utilisateur utilisent des **requêtes préparées** (`mysqli_prepare`) : pas d'injection SQL
- Tout ce qui est affiché passe par `htmlspecialchars` (fonction `e()`) : pas de faille XSS
- Mots de passe hachés avec `password_hash` / `password_verify`
- Pages d'administration protégées par `admin_obligatoire()` (vérification du rôle en session)
- Les actions qui modifient des données utilisent la méthode POST
