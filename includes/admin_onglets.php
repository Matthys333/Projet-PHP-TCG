<?php
// Onglets de navigation de l'administration (inclus en haut de chaque page du dossier admin/)
$onglets_admin = [
    'index.php' => 'Tableau de bord',
    'cartes.php' => 'Cartes',
    'categories.php' => 'Catégories',
    'utilisateurs.php' => 'Utilisateurs',
    'cartes_joueurs.php' => 'Cartes des joueurs',
    'argent.php' => 'Argent',
];
$page_actuelle = basename($_SERVER['PHP_SELF']);
if ($page_actuelle === 'carte_form.php') {
    $page_actuelle = 'cartes.php'; // le formulaire d'une carte fait partie de l'onglet Cartes
}
?>
<ul class="nav nav-tabs onglets-admin mt-3 mb-3">
    <?php foreach ($onglets_admin as $fichier => $nom): ?>
        <li class="nav-item">
            <a class="nav-link <?= $page_actuelle === $fichier ? 'active' : '' ?>" href="<?= $fichier ?>"><?= $nom ?></a>
        </li>
    <?php endforeach; ?>
</ul>
