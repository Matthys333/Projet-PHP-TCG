<?php
// install.php : crée la base de données, les tables, importe les cartes
// et crée le premier compte administrateur.
// À lancer une seule fois : http://localhost/tcg-php/install.php

require_once __DIR__ . '/config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$erreurs = [];
$termine = false;

function e($texte)
{
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
}

// 1. Connexion au serveur MySQL (sans choisir de base pour l'instant)
try {
    $db = connecter_mysql('');
} catch (mysqli_sql_exception $ex) {
    die('<h1>Impossible de se connecter à MySQL</h1><p>Vérifiez les paramètres dans config.php.</p>');
}

// 2. Création de la base et des tables
mysqli_query($db, 'CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
mysqli_select_db($db, DB_NAME);

mysqli_query($db, "CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pseudo VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    mot_de_passe VARCHAR(255) NOT NULL,
    role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    date_inscription DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    octets INT NOT NULL DEFAULT 500,
    boosters_reserve INT NOT NULL DEFAULT 6,
    boosters_recharge DATETIME NULL,
    memory_gains INT NOT NULL DEFAULT 0,
    memory_debut DATETIME NULL,
    pity_legendarius INT NOT NULL DEFAULT 0,
    pity_mythicus INT NOT NULL DEFAULT 0
) ENGINE=InnoDB");

// Si la table users existait déjà (ancienne version du site), on ajoute les colonnes manquantes
$colonnes = [
    'octets' => 'INT NOT NULL DEFAULT 500',
    'boosters_reserve' => 'INT NOT NULL DEFAULT 6',
    'boosters_recharge' => 'DATETIME NULL',
    'memory_gains' => 'INT NOT NULL DEFAULT 0',
    'memory_debut' => 'DATETIME NULL',
    'pity_legendarius' => 'INT NOT NULL DEFAULT 0',
    'pity_mythicus' => 'INT NOT NULL DEFAULT 0',
];
foreach ($colonnes as $nom_colonne => $definition) {
    $req = mysqli_prepare($db, 'SELECT COUNT(*) AS nb FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $table = 'users';
    $nom_base = DB_NAME;
    mysqli_stmt_bind_param($req, 'sss', $nom_base, $table, $nom_colonne);
    mysqli_stmt_execute($req);
    if ((int) mysqli_fetch_assoc(mysqli_stmt_get_result($req))['nb'] === 0) {
        mysqli_query($db, "ALTER TABLE users ADD COLUMN $nom_colonne $definition");
    }
}

mysqli_query($db, "CREATE TABLE IF NOT EXISTS cartes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    description TEXT,
    rarete VARCHAR(20) NOT NULL,
    image VARCHAR(255) NOT NULL
) ENGINE=InnoDB");

mysqli_query($db, "CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB");

// Relation many-to-many : une carte a plusieurs catégories, une catégorie a plusieurs cartes
mysqli_query($db, "CREATE TABLE IF NOT EXISTS carte_categorie (
    carte_id INT NOT NULL,
    categorie_id INT NOT NULL,
    PRIMARY KEY (carte_id, categorie_id),
    FOREIGN KEY (carte_id) REFERENCES cartes(id) ON DELETE CASCADE,
    FOREIGN KEY (categorie_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Relation many-to-many : un utilisateur possède plusieurs cartes, une carte est possédée par plusieurs utilisateurs
mysqli_query($db, "CREATE TABLE IF NOT EXISTS collection (
    user_id INT NOT NULL,
    carte_id INT NOT NULL,
    quantite INT NOT NULL DEFAULT 1,
    PRIMARY KEY (user_id, carte_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (carte_id) REFERENCES cartes(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Historique des cartes tirées dans les boosters (pour « Les beaux tirages » de l'accueil)
mysqli_query($db, "CREATE TABLE IF NOT EXISTS tirages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    carte_id INT NOT NULL,
    date_tirage DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (carte_id) REFERENCES cartes(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Marché : cartes mises en vente par les joueurs, à prix fixe
mysqli_query($db, "CREATE TABLE IF NOT EXISTS ventes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vendeur_id INT NOT NULL,
    carte_id INT NOT NULL,
    prix INT NOT NULL,
    date_vente DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vendeur_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (carte_id) REFERENCES cartes(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Échanges : une carte contre une carte entre deux joueurs
mysqli_query($db, "CREATE TABLE IF NOT EXISTS echanges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proposeur_id INT NOT NULL,
    destinataire_id INT NOT NULL,
    carte_offerte_id INT NOT NULL,
    carte_demandee_id INT NOT NULL,
    statut ENUM('en_attente', 'accepte', 'refuse', 'annule') NOT NULL DEFAULT 'en_attente',
    date_echange DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (proposeur_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (destinataire_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (carte_offerte_id) REFERENCES cartes(id) ON DELETE CASCADE,
    FOREIGN KEY (carte_demandee_id) REFERENCES cartes(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// 3. Import des cartes depuis data/cartes.json
// On ajoute seulement les cartes qui ne sont pas encore dans la base (on les reconnaît à leur image).
// Comme ça, on peut relancer install.php après avoir ajouté des cartes dans data/cartes.json.
$cartes = json_decode(file_get_contents(__DIR__ . '/data/cartes.json'), true);
$nb_nouvelles = 0;

if (is_array($cartes)) {
    $req_existe = mysqli_prepare($db, 'SELECT id FROM cartes WHERE image = ?');
    $req_carte = mysqli_prepare($db, 'INSERT INTO cartes (nom, description, rarete, image) VALUES (?, ?, ?, ?)');
    $req_cat = mysqli_prepare($db, 'INSERT INTO categories (nom) VALUES (?)');
    $req_cherche_cat = mysqli_prepare($db, 'SELECT id FROM categories WHERE nom = ?');
    $req_lien = mysqli_prepare($db, 'INSERT INTO carte_categorie (carte_id, categorie_id) VALUES (?, ?)');

    foreach ($cartes as $carte) {
        mysqli_stmt_bind_param($req_existe, 's', $carte['image']);
        mysqli_stmt_execute($req_existe);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($req_existe))) {
            continue; // déjà dans la base
        }

        mysqli_stmt_bind_param($req_carte, 'ssss', $carte['nom'], $carte['description'], $carte['rarete'], $carte['image']);
        mysqli_stmt_execute($req_carte);
        $carte_id = mysqli_insert_id($db);

        foreach ($carte['categories'] as $nom_categorie) {
            // On cherche la catégorie, et on la crée si elle n'existe pas encore
            mysqli_stmt_bind_param($req_cherche_cat, 's', $nom_categorie);
            mysqli_stmt_execute($req_cherche_cat);
            $ligne = mysqli_fetch_assoc(mysqli_stmt_get_result($req_cherche_cat));
            if ($ligne) {
                $categorie_id = $ligne['id'];
            } else {
                mysqli_stmt_bind_param($req_cat, 's', $nom_categorie);
                mysqli_stmt_execute($req_cat);
                $categorie_id = mysqli_insert_id($db);
            }

            mysqli_stmt_bind_param($req_lien, 'ii', $carte_id, $categorie_id);
            mysqli_stmt_execute($req_lien);
        }
        $nb_nouvelles++;
    }
}

$resultat = mysqli_query($db, 'SELECT COUNT(*) AS nb FROM cartes');
$nb_cartes = (int) mysqli_fetch_assoc($resultat)['nb'];

// 4. Y a-t-il déjà un administrateur ?
$resultat = mysqli_query($db, "SELECT COUNT(*) AS nb FROM users WHERE role = 'admin'");
$admin_existe = (int) mysqli_fetch_assoc($resultat)['nb'] > 0;

// 5. Création du compte administrateur avec le formulaire
if (!$admin_existe && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pseudo = trim($_POST['pseudo'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mdp = $_POST['mot_de_passe'] ?? '';

    if (strlen($pseudo) < 3 || strlen($pseudo) > 50) {
        $erreurs[] = 'Le pseudo doit faire entre 3 et 50 caractères.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreurs[] = 'Adresse email invalide.';
    }
    if (strlen($mdp) < 8) {
        $erreurs[] = 'Le mot de passe doit faire au moins 8 caractères.';
    }

    if (count($erreurs) === 0) {
        $hash = password_hash($mdp, PASSWORD_DEFAULT);
        $req = mysqli_prepare($db, "INSERT INTO users (pseudo, email, mot_de_passe, role) VALUES (?, ?, ?, 'admin')");
        mysqli_stmt_bind_param($req, 'sss', $pseudo, $email, $hash);
        mysqli_stmt_execute($req);
        $admin_existe = true;
        $termine = true;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Installation - <?= e(NOM_SITE) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 600px;">
    <h1 class="mb-4">Installation de <?= e(NOM_SITE) ?></h1>

    <div class="alert alert-success">
        ✅ Base <strong><?= e(DB_NAME) ?></strong> et tables créées.<br>
        ✅ <?= $nb_cartes ?> cartes dans la base<?= $nb_nouvelles > 0 ? ' (dont ' . $nb_nouvelles . ' ajoutées maintenant)' : '' ?>.
    </div>

    <?php if ($termine): ?>
        <div class="alert alert-success">✅ Compte administrateur créé !</div>
    <?php endif; ?>

    <?php if ($admin_existe): ?>
        <div class="alert alert-info">L'installation est terminée. Un administrateur existe déjà.</div>
        <a href="index.php" class="btn btn-primary">Aller sur le site</a>
    <?php else: ?>
        <?php foreach ($erreurs as $erreur): ?>
            <div class="alert alert-danger"><?= e($erreur) ?></div>
        <?php endforeach; ?>

        <h2 class="h4">Créer le compte administrateur</h2>
        <form method="post" class="card card-body">
            <div class="mb-3">
                <label class="form-label" for="pseudo">Pseudo</label>
                <input class="form-control" type="text" id="pseudo" name="pseudo" required value="<?= e($_POST['pseudo'] ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="mot_de_passe">Mot de passe (8 caractères minimum)</label>
                <input class="form-control" type="password" id="mot_de_passe" name="mot_de_passe" required minlength="8">
            </div>
            <button class="btn btn-success" type="submit">Créer l'administrateur</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
