<?php
// Haut de page commun à toutes les pages.
// Avant d'inclure ce fichier, on peut définir :
//   $titre  : le titre de la page
//   $racine : '' pour les pages à la racine, '../' pour les pages du dossier admin/
if (!isset($titre)) {
    $titre = NOM_SITE;
}
if (!isset($racine)) {
    $racine = '';
}
$theme = theme_actuel();

// Page actuelle, pour allumer le bon bouton du menu
$page_actuelle = '';
if ($racine === '') {
    $page_actuelle = basename($_SERVER['SCRIPT_NAME']);
}

// Icônes du menu (dessins SVG simples)
$icones = [
    'accueil' => '<path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
    'boutique' => '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 10a4 4 0 0 0 8 0"/>',
    'collection' => '<rect x="7" y="3" width="13" height="16" rx="2"/><path d="M4 7v12a2 2 0 0 0 2 2h10"/>',
    'echanges' => '<path d="M4 8h14l-4-4M20 16H6l4 4"/>',
    'marche' => '<path d="M4 9l2-5h12l2 5M4 9v11h16V9M4 9h16M9 20v-6h6v6"/>',
    'memory' => '<rect x="3" y="4" width="8" height="11" rx="2"/><rect x="13" y="9" width="8" height="11" rx="2"/><path d="M7 8v3M17 13v3"/>',
    'classement' => '<path d="M8 21V11H3v10zM15 21V5H9v16zM21 21v-7h-5v7z"/>',
];
$menu_bas = [
    'index.php' => ['Accueil', 'accueil'],
    'boutique.php' => ['Boutique', 'boutique'],
    'collection.php' => ['Collection', 'collection'],
    'echanges.php' => ['Échanges', 'echanges'],
    'marche.php' => ['Marché', 'marche'],
    'memory.php' => ['Memory', 'memory'],
];
?>
<!DOCTYPE html>
<html lang="fr" data-bs-theme="<?= $theme === 'sombre' ? 'dark' : 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titre) ?> - <?= e(NOM_SITE) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= $racine ?>images/logo.svg">
    <!-- Bootstrap (librairie CSS uniquement, pas le JavaScript) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Polices Google Fonts -->
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,700;0,800;0,900;1,800&family=Chakra+Petch:ital,wght@0,600;0,700;1,700&family=Fira+Sans:wght@400;500;600;700&display=swap">
    <!-- ?v=... change quand style.css est modifié : le navigateur recharge alors le fichier au lieu de garder l'ancien -->
    <link rel="stylesheet" href="<?= $racine ?>css/style.css?v=<?= filemtime(__DIR__ . '/../css/style.css') ?>">
</head>
<body class="theme-<?= $theme ?>">

<header class="barre-haut">
    <a class="logo" href="<?= $racine ?>index.php" title="Accueil">
        <img class="logo-image" src="<?= $racine ?>images/logo.svg" alt="" width="48" height="48">
        <span class="logo-texte">TCG <span>L2 Info</span></span>
    </a>

    <nav class="pilule liens-haut">
        <?php if (est_connecte()): ?>
            <a href="<?= $racine ?>catalogue.php" class="<?= $page_actuelle === 'catalogue.php' ? 'actif' : '' ?>">Catalogue</a>
            <a href="<?= $racine ?>favoris.php" class="<?= $page_actuelle === 'favoris.php' ? 'actif' : '' ?>">Favoris (<?= count(lire_favoris()) ?>)</a>
        <?php endif; ?>
        <a href="<?= $racine ?>classement.php" class="<?= $page_actuelle === 'classement.php' ? 'actif' : '' ?>">Classement</a>
        <?php if (est_admin()): ?>
            <a href="<?= $racine ?>admin/index.php" class="lien-admin <?= $racine === '../' ? 'actif' : '' ?>">Admin</a>
        <?php endif; ?>
    </nav>

    <div class="pilule droite-haut">
        <form method="post" action="<?= $racine ?>theme.php">
            <button type="submit" class="bouton-rond" title="Changer de thème"><?= $theme === 'sombre' ? '☀' : '☾' ?></button>
        </form>
        <?php if (est_connecte()): ?>
            <span class="solde" title="Tes Octets"><span class="piece"></span><?= nombre(mes_octets($db)) ?></span>
            <a class="avatar" href="<?= $racine ?>compte.php" title="Mon compte"><?= e(strtoupper(substr($_SESSION['pseudo'], 0, 1))) ?></a>
            <a class="lien-discret" href="<?= $racine ?>deconnexion.php">Déconnexion</a>
        <?php else: ?>
            <a class="lien-discret" href="<?= $racine ?>connexion.php">Connexion</a>
            <a class="btn-blanc petit" href="<?= $racine ?>inscription.php">Inscription</a>
        <?php endif; ?>
    </div>
</header>

<?php if (est_connecte()): ?>
<nav class="menu-bas">
    <?php foreach ($menu_bas as $fichier => $infos): ?>
        <a href="<?= $racine . $fichier ?>" class="<?= $page_actuelle === $fichier ? 'actif' : '' ?>">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $icones[$infos[1]] ?></svg>
            <span><?= $infos[0] ?></span>
        </a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<main class="container page">
<?php
// Affichage du message flash s'il y en a un
if (isset($_SESSION['flash'])) {
    echo '<div class="alert alert-' . e($_SESSION['flash']['type']) . '">' . e($_SESSION['flash']['texte']) . '</div>';
    unset($_SESSION['flash']);
}
?>
