<?php
// CRUD des cartes : liste (Read) + suppression (Delete).
// La création et la modification se font dans carte_form.php.
require_once '../includes/fonctions.php';
admin_obligatoire();

// Suppression d'une carte
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'supprimer') {
    $id = (int) ($_POST['id'] ?? 0);
    // Les liens dans carte_categorie et collection sont supprimés automatiquement (ON DELETE CASCADE)
    $req = mysqli_prepare($db, 'DELETE FROM cartes WHERE id = ?');
    mysqli_stmt_bind_param($req, 'i', $id);
    mysqli_stmt_execute($req);
    message_flash('Carte supprimée.');
    rediriger('cartes.php');
}

// Liste des cartes avec leurs catégories (GROUP_CONCAT regroupe les noms)
$cartes = mysqli_fetch_all(mysqli_query($db, "SELECT cartes.*, GROUP_CONCAT(categories.nom ORDER BY categories.nom SEPARATOR ', ') AS liste_categories
    FROM cartes
    LEFT JOIN carte_categorie ON carte_categorie.carte_id = cartes.id
    LEFT JOIN categories ON categories.id = carte_categorie.categorie_id
    GROUP BY cartes.id
    ORDER BY cartes.nom"), MYSQLI_ASSOC);

$titre = 'Gestion des cartes';
$racine = '../';
require '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1>Gestion des cartes</h1>
    <a href="carte_form.php" class="btn btn-success">+ Nouvelle carte</a>
</div>
<a href="index.php">← Retour à l'administration</a>

<table class="table table-striped align-middle mt-3">
    <thead>
        <tr><th>Image</th><th>Nom</th><th>Rareté</th><th>Catégories</th><th>Actions</th></tr>
    </thead>
    <tbody>
    <?php foreach ($cartes as $carte): ?>
        <tr>
            <td><img src="../images/cartes/<?= e($carte['image']) ?>" class="miniature" alt=""></td>
            <td><?= e($carte['nom']) ?></td>
            <td><?= badge_rarete($carte['rarete']) ?></td>
            <td><?= e($carte['liste_categories'] ?? '') ?></td>
            <td class="text-nowrap">
                <a href="carte_form.php?id=<?= $carte['id'] ?>" class="btn btn-sm btn-outline-primary">Modifier</a>
                <form method="post" class="d-inline" onsubmit="return confirm('Supprimer cette carte ?');">
                    <input type="hidden" name="action" value="supprimer">
                    <input type="hidden" name="id" value="<?= $carte['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<?php require '../includes/footer.php'; ?>
