<?php
// Fichier de configuration du site.
// Les valeurs peuvent être données par des variables d'environnement (Docker),
// sinon on prend les valeurs par défaut (WAMP en local).

function lire_config($nom, $defaut)
{
    $valeur = getenv($nom);
    if ($valeur === false || $valeur === '') {
        return $defaut;
    }
    return $valeur;
}

// Base de données MySQL
define('DB_HOST', lire_config('DB_HOST', 'localhost'));
define('DB_PORT', (int) lire_config('DB_PORT', '3306'));
define('DB_USER', lire_config('DB_USER', 'root'));
define('DB_PASS', lire_config('DB_PASS', ''));
define('DB_NAME', lire_config('DB_NAME', 'tcg_l2'));

// Connexion à MySQL.
// Si aucun mot de passe n'est donné par une variable d'environnement, on essaie
// les mots de passe par défaut des serveurs locaux :
// '' (vide) pour WAMP / XAMPP, 'root' pour UwAMP / MAMP.
// $nom_base peut être vide ('') pour se connecter sans choisir de base (install.php).
function connecter_mysql($nom_base)
{
    $mots_de_passe = [DB_PASS];
    if (getenv('DB_PASS') === false) {
        $mots_de_passe = array_unique([DB_PASS, '', 'root']);
    }

    $derniere_erreur = null;
    foreach ($mots_de_passe as $mot_de_passe) {
        try {
            $db = mysqli_connect(DB_HOST, DB_USER, $mot_de_passe, $nom_base, DB_PORT);
            mysqli_set_charset($db, 'utf8mb4');
            return $db;
        } catch (mysqli_sql_exception $ex) {
            $derniere_erreur = $ex;
        }
    }
    throw $derniere_erreur;
}

// Serveur mail SMTP
define('SMTP_HOST', lire_config('SMTP_HOST', 'localhost'));
define('SMTP_PORT', (int) lire_config('SMTP_PORT', '1025'));
define('SMTP_USER', lire_config('SMTP_USER', ''));        // vide = pas d'authentification
define('SMTP_PASS', lire_config('SMTP_PASS', ''));
define('SMTP_TLS', lire_config('SMTP_TLS', 'non'));        // "oui" pour utiliser STARTTLS (ex: Gmail port 587)
define('MAIL_FROM', lire_config('MAIL_FROM', 'no-reply@tcg-l2.local'));

// Nom du site
define('NOM_SITE', 'TCG L2 Info');

// Boosters gratuits de l'accueil
define('CARTES_PAR_BOOSTER', 5);        // nombre de cartes à l'ouverture
define('MINUTES_RECHARGE_BOOSTER', 10); // un nouveau booster toutes les X minutes
define('RESERVE_BOOSTERS_MAX', 6);      // la réserve peut stocker au maximum X boosters

// Anti-malchance (pity) : rareté garantie si elle n'est pas tombée pendant X boosters ouverts
define('PITY_LEGENDARIUS', 80);         // Legendarius garantie dans le 80e booster ouvert sans Legendarius (ou mieux)
define('PITY_MYTHICUS', 200);           // Mythicus garantie dans le 200e booster ouvert sans Mythicus (ou mieux)

// Memory game
define('MEMORY_GAIN_PAR_PARTIE', 10);   // Octets gagnés par partie gagnée
define('MEMORY_QUOTA', 50);             // au maximum X Octets gagnés...
define('MEMORY_HEURES_QUOTA', 5);       // ... toutes les X heures
define('MEMORY_PAIRES_MAX', 8);         // nombre de paires au maximum sur le plateau
