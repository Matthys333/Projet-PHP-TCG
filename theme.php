<?php
// Change le thème clair / sombre, enregistré dans le cookie "theme" pendant 1 an.
require_once 'includes/fonctions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (theme_actuel() === 'sombre') {
        setcookie('theme', 'clair', time() + 365 * 24 * 3600, '/');
    } else {
        setcookie('theme', 'sombre', time() + 365 * 24 * 3600, '/');
    }
}

// Retour sur la page précédente si elle vient de notre site, sinon l'accueil
$retour = 'index.php';
if (isset($_SERVER['HTTP_REFERER']) && isset($_SERVER['HTTP_HOST'])) {
    $hote_precedent = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST);
    $port_precedent = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_PORT);
    if ($port_precedent) {
        $hote_precedent .= ':' . $port_precedent;
    }
    if ($hote_precedent === $_SERVER['HTTP_HOST']) {
        $retour = $_SERVER['HTTP_REFERER'];
    }
}
rediriger($retour);
