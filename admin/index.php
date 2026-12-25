<?php
// Tableau de bord de l'administration (réservé aux admins).
require_once '../includes/fonctions.php';
admin_obligatoire();

$nb_cartes = mysqli_fetch_assoc(mysqli_query($db, 'SELECT COUNT(*) AS nb FROM cartes'))['nb'];
$nb_categories = mysqli_fetch_assoc(mysqli_query($db, 'SELECT COUNT(*) AS nb FROM categories'))['nb'];
$nb_users = mysqli_fetch_assoc(mysqli_query($db, "SELECT COUNT(*) AS nb FROM users WHERE role <> 'reserve'"))['nb'];
$total_octets = mysqli_fetch_assoc(mysqli_query($db, "SELECT COALESCE(SUM(octets), 0) AS total FROM users WHERE role <> 'reserve'"))['total'];

// Les 5 cartes les plus possédées
$top = mysqli_fetch_all(mysqli_query($db, 'SELECT cartes.nom, SUM(collection.quantite) AS total
    FROM collection INNER JOIN cartes ON cartes.id = collection.carte_id
    GROUP BY cartes.id, cartes.nom ORDER BY total DESC LIMIT 5'), MYSQLI_ASSOC);

$titre = 'Administration';
$racine = '../';
require '../includes/header.php';
?>

<h1>Administration</h1>
<?php require '../includes/admin_onglets.php'; ?>

<div class="row g-3 mb-4">
    <div class="col-md-6 col-lg-3">
        <div class="card card-body text-center">
            <div class="display-6"><?= $nb_cartes ?></div>
            <div>Cartes</div>
            <a href="cartes.php" class="btn btn-primary mt-2">Gérer les cartes</a>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card card-body text-center">
            <div class="display-6"><?= $nb_categories ?></div>
            <div>Catégories</div>
            <a href="categories.php" class="btn btn-primary mt-2">Gérer les catégories</a>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card card-body text-center">
            <div class="display-6"><?= $nb_users ?></div>
            <div>Utilisateurs</div>
            <a href="utilisateurs.php" class="btn btn-primary mt-2">Gérer les utilisateurs</a>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card card-body text-center">
            <div class="display-6"><?= nombre($total_octets) ?></div>
            <div>Octets en circulation</div>
            <a href="argent.php" class="btn btn-primary mt-2">Gérer l'argent</a>
        </div>
    </div>
</div>

<h2 class="h5">Cartes les plus possédées</h2>
<?php if (count($top) === 0): ?>
    <p class="text-body-secondary">Aucun booster n'a encore été ouvert.</p>
<?php else: ?>
    <ol>
        <?php foreach ($top as $ligne): ?>
            <li><?= e($ligne['nom']) ?> (<?= $ligne['total'] ?> exemplaires)</li>
        <?php endforeach; ?>
    </ol>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
