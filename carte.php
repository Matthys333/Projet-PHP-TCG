<?php
// Page de détail d'une carte : carte.php?id=12
require_once 'includes/fonctions.php';
connexion_obligatoire(); // les visiteurs ne doivent pas voir les cartes

$id = (int) ($_GET['id'] ?? 0);

$req = mysqli_prepare($db, 'SELECT * FROM cartes WHERE id = ?');
mysqli_stmt_bind_param($req, 'i', $id);
mysqli_stmt_execute($req);
$carte = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

if (!$carte) {
    http_response_code(404);
    message_flash('Cette carte n\'existe pas.', 'danger');
    rediriger('catalogue.php');
}

// Catégories de la carte (relation many-to-many)
$req = mysqli_prepare($db, 'SELECT categories.* FROM categories
    INNER JOIN carte_categorie ON carte_categorie.categorie_id = categories.id
    WHERE carte_categorie.carte_id = ? ORDER BY categories.nom');
mysqli_stmt_bind_param($req, 'i', $id);
mysqli_stmt_execute($req);
$categories = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);

// Combien d'exemplaires je possède ?
$ma_quantite = 0;
if (est_connecte()) {
    $req = mysqli_prepare($db, 'SELECT quantite FROM collection WHERE user_id = ? AND carte_id = ?');
    mysqli_stmt_bind_param($req, 'ii', $_SESSION['user_id'], $id);
    mysqli_stmt_execute($req);
    $ligne = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    if ($ligne) {
        $ma_quantite = $ligne['quantite'];
    }
    // Numéros de mes exemplaires (n°1 = 1er exemplaire de cette carte sorti dans le jeu)
    $mes_numeros = mes_numeros($db, $_SESSION['user_id'], $id);
}

// Combien de joueurs possèdent cette carte ?
$req = mysqli_prepare($db, "SELECT COUNT(*) AS nb FROM collection INNER JOIN users ON users.id = collection.user_id
    WHERE collection.carte_id = ? AND users.role <> 'reserve'");
mysqli_stmt_bind_param($req, 'i', $id);
mysqli_stmt_execute($req);
$nb_possesseurs = mysqli_fetch_assoc(mysqli_stmt_get_result($req))['nb'];

$est_favori = in_array($id, lire_favoris(), true);
$titre = $carte['nom'];
require 'includes/header.php';
?>

<a href="catalogue.php" class="btn-sombre petit mb-4">← Retour au catalogue</a>

<div class="bloc"><div class="row carte-detail g-4 align-items-center">
    <div class="col-md-5 text-center">
        <div class="carte-grande"><?= face_carte($carte) ?></div>
    </div>
    <div class="col-md-7">
        <p class="sur-titre"><?= nombre($carte['dernier_numero']) ?> exemplaire(s) sorti(s) dans le jeu</p>
        <h1 class="grand-titre" style="font-size: clamp(2.5rem, 6vw, 4.5rem);"><?= e($carte['nom']) ?></h1>
        <p><?= badge_rarete($carte['rarete']) ?></p>

        <?php if ($carte['description'] !== ''): ?>
            <p class="lead fst-italic">« <?= e($carte['description']) ?> »</p>
        <?php endif; ?>

        <h2 class="h5">Catégories</h2>
        <p>
            <?php foreach ($categories as $cat): ?>
                <a href="catalogue.php?categorie=<?= $cat['id'] ?>" class="btn-sombre petit me-1 mb-1"><?= e($cat['nom']) ?></a>
            <?php endforeach; ?>
            <?php if (count($categories) === 0): ?>
                <span class="text-body-secondary">Aucune catégorie</span>
            <?php endif; ?>
        </p>

        <ul class="list-unstyled">
            <li>👥 Possédée par <strong><?= $nb_possesseurs ?></strong> joueur(s)</li>
            <?php if (est_connecte()): ?>
                <li>🃏 Vous en avez <strong><?= $ma_quantite ?></strong> exemplaire(s)<?php if (count($mes_numeros) > 0): ?>
                    : <strong>n°<?= implode(', n°', $mes_numeros) ?></strong><?php endif; ?></li>
            <?php endif; ?>
        </ul>

        <form method="post" action="favoris.php">
            <input type="hidden" name="carte_id" value="<?= $carte['id'] ?>">
            <input type="hidden" name="retour" value="carte.php?id=<?= $carte['id'] ?>">
            <?php if ($est_favori): ?>
                <input type="hidden" name="action" value="retirer">
                <button class="btn-sombre texte-or" type="submit">★ Retirer des favoris</button>
            <?php else: ?>
                <input type="hidden" name="action" value="ajouter">
                <button class="btn-sombre" type="submit">☆ Ajouter aux favoris</button>
            <?php endif; ?>
        </form>
    </div>
</div></div>

<?php require 'includes/footer.php'; ?>
