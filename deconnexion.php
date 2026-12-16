<?php
// Déconnexion : on vide et on détruit la session.
require_once 'includes/fonctions.php';

$_SESSION = [];
session_destroy();

session_start();
message_flash('Vous êtes déconnecté.', 'info');
rediriger('index.php');
