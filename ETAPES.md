# Étapes du projet PHP (ce qu'il fallait faire, dans l'ordre)

## 1. Préparer l'environnement
- Installer WAMP (Windows) ou Docker (Linux) : Apache + PHP + MySQL + phpMyAdmin
- Créer le dossier du projet avec une arborescence logique (`includes/`, `admin/`, `css/`, `images/`)
- Choix : reprendre le TCG du projet GitHub Pages, mais le réécrire en PHP (l'ancienne version utilisait npm/React, interdits)

## 2. Concevoir la base de données
- `users` (id, pseudo, email, mot_de_passe, role, date_inscription)
- `cartes` (id, nom, description, rarete, image)
- `categories` (id, nom)
- `carte_categorie` (carte_id, categorie_id) → **many to many** cartes ↔ catégories
- `collection` (user_id, carte_id, quantite) → **many to many** joueurs ↔ cartes

## 3. install.php
- Se connecte à MySQL, crée la base et les tables (`CREATE TABLE IF NOT EXISTS`)
- Importe les cartes depuis `data/cartes.json`
- Formulaire pour créer le premier administrateur (bloqué une fois l'admin créé)

## 4. Connexion à la base (mysqli procédural)
- `config.php` : paramètres ; `includes/db.php` : `mysqli_connect`
- Toujours `mysqli_prepare` + `mysqli_stmt_bind_param` pour les données de l'utilisateur (anti injection SQL)

## 5. Vue principale
- `index.php` : bannière, recherche, filtres, grille de cartes (Bootstrap CSS seulement)
- `carte.php` : détail d'une carte et ses catégories
- `includes/header.php` / `footer.php` : menu commun

## 6. Gestion des utilisateurs
- `inscription.php` : vérifications, `password_hash`, connexion automatique
- `connexion.php` / `deconnexion.php` : sessions (`$_SESSION`)
- `compte.php` : suppression du compte (avec mot de passe)

## 7. Cookies
- `favoris.php` : ajouter / retirer / changer l'ordre / tout supprimer (cookie `favoris`)
- `theme.php` : thème clair/sombre (cookie `theme`)
- `connexion.php` : se souvenir du pseudo (cookie `dernier_pseudo`)

## 8. Le jeu
- Monnaie « Octets » (colonne `users.octets`), tables `tirages`, `ventes` et `echanges`
- `index.php` : réserve de 6 boosters gratuits de 5 cartes (1 nouveau toutes les 10 min, bouton « Tout ouvrir »), résumé du joueur, derniers beaux tirages
- `boutique.php` : boosters payants (classique, prestige, à thème) et cartes du jour
- `collection.php` : progression par catégorie, recyclage des doublons en Octets
- `marche.php` / `echanges.php` : achat-vente et échanges entre joueurs, avec `mysqli_begin_transaction` / `mysqli_commit` / `mysqli_rollback`
- Anti-malchance dans `ouvrir_booster()` (includes/fonctions.php) : Legendarius garantie au 80e booster sans Legendarius, Mythicus au 200e sans Mythicus
- `memory.php` : memory game avec les cartes en double, gains limités à 50 Octets toutes les 5 h (colonnes `users.memory_gains` et `users.memory_debut`)
- `classement.php` : score = somme des points des cartes différentes selon la rareté
- Style : fond sombre, grands titres en majuscules, boutons pilule, menu flottant en bas (`css/style.css`)

## 9. Administration protégée
- Rôle `admin` dans la table `users`, vérifié par `admin_obligatoire()` en haut de chaque page de `admin/`
- CRUD cartes (avec envoi d'image et choix des catégories), CRUD catégories, CRUD utilisateurs

## 10. Mail SMTP
- `includes/mail.php` : dialogue SMTP écrit à la main (`fsockopen`, EHLO, AUTH LOGIN, MAIL FROM, RCPT TO, DATA)
- Mail automatique à l'inscription et à la suppression du compte

## 11. Déploiement
- `Dockerfile` + `docker-compose.yml` (PHP/Apache, MySQL, Mailpit, phpMyAdmin)
- `README.md` avec les instructions WAMP et Docker

## 12. Rendu
- Créer un dépôt GitHub **public**, puis :
  ```bash
  git init
  git add .
  git commit -m "Projet PHP TCG L2"
  git branch -M main
  git remote add origin https://github.com/<pseudo>/<depot>.git
  git push -u origin main
  ```
- Vérifier sur une autre machine : cloner, `docker compose up -d --build`, ouvrir `install.php`

## Pour la soutenance : savoir expliquer
- Pourquoi les requêtes préparées empêchent l'injection SQL
- La différence session (côté serveur) / cookie (côté navigateur)
- Les deux tables de liaison many-to-many et les `ON DELETE CASCADE`
- Comment la page admin est protégée (rôle en session vérifié sur chaque page)
- Les étapes du dialogue SMTP
