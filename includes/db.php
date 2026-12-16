<?php
// Connexion à la base de données avec mysqli en mode procédural.
require_once __DIR__ . '/../config.php';

// mysqli lance une erreur si une requête échoue
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $db = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    mysqli_set_charset($db, 'utf8mb4');
} catch (mysqli_sql_exception $e) {
    // On n'affiche pas le détail de l'erreur à l'utilisateur (sécurité)
    error_log('Erreur connexion BDD : ' . $e->getMessage());
    http_response_code(500);
    echo '<h1>Base de données indisponible</h1>';
    echo '<p>Vérifiez que MySQL est lancé et que <a href="install.php">install.php</a> a été exécuté.</p>';
    exit;
}
