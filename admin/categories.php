<?php
// CRUD des catégories sur une seule page : créer, lister, renommer, supprimer.
require_once '../includes/fonctions.php';
admin_obligatoire();

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $nom = trim($_POST['nom'] ?? '');

    if (($action === 'ajouter' || $action === 'modifier') && ($nom === '' || strlen($nom) > 50)) {
        $erreur = 'Le nom de la catégorie est obligatoire (50 caractères maximum).';
    } else {
        try {
            if ($action === 'ajouter') {
                $req = mysqli_prepare($db, 'INSERT INTO categories (nom) VALUES (?)');
                mysqli_stmt_bind_param($req, 's', $nom);
                mysqli_stmt_execute($req);
                message_flash('Catégorie ajoutée.');
            } elseif ($action === 'modifier') {
                $req = mysqli_prepare($db, 'UPDATE categories SET nom = ? WHERE id = ?');
                mysqli_stmt_bind_param($req, 'si', $nom, $id);
                mysqli_stmt_execute($req);
                message_flash('Catégorie renommée.');
            } elseif ($action === 'supprimer') {
                $req = mysqli_prepare($db, 'DELETE FROM categories WHERE id = ?');
                mysqli_stmt_bind_param($req, 'i', $id);
                mysqli_stmt_execute($req);
                message_flash('Catégorie supprimée.');
            }
            rediriger('categories.php');
        } catch (mysqli_sql_exception $ex) {
            // Erreur 1062 = le nom existe déjà (colonne UNIQUE)
            if (mysqli_errno($db) === 1062 || $ex->getCode() === 1062) {
                $erreur = 'Une catégorie porte déjà ce nom.';
            } else {
                $erreur = 'Erreur lors de l\'enregistrement.';
            }
        }
    }
}

$categories = mysqli_fetch_all(mysqli_query($db, 'SELECT categories.*, COUNT(carte_categorie.carte_id) AS nb_cartes
    FROM categories LEFT JOIN carte_categorie ON carte_categorie.categorie_id = categories.id
    GROUP BY categories.id ORDER BY categories.nom'), MYSQLI_ASSOC);

$titre = 'Gestion des catégories';
$racine = '../';
require '../includes/header.php';
?>

<h1>Gestion des catégories</h1>
<a href="index.php">← Retour à l'administration</a>

<?php if ($erreur !== ''): ?>
    <div class="alert alert-danger mt-3"><?= e($erreur) ?></div>
<?php endif; ?>

<form method="post" class="row g-2 my-3" style="max-width: 500px;">
    <input type="hidden" name="action" value="ajouter">
    <div class="col-8"><input class="form-control" type="text" name="nom" placeholder="Nouvelle catégorie" required maxlength="50"></div>
    <div class="col-4 d-grid"><button class="btn btn-success" type="submit">+ Ajouter</button></div>
</form>

<table class="table table-striped align-middle">
    <thead>
        <tr><th>Nom</th><th>Nombre de cartes</th><th>Actions</th></tr>
    </thead>
    <tbody>
    <?php foreach ($categories as $cat): ?>
        <tr>
            <td>
                <form method="post" class="d-flex gap-2">
                    <input type="hidden" name="action" value="modifier">
                    <input type="hidden" name="id" value="<?= $cat['id'] ?>">
                    <input class="form-control form-control-sm" type="text" name="nom" value="<?= e($cat['nom']) ?>" required maxlength="50">
                    <button class="btn btn-sm btn-outline-primary" type="submit">Renommer</button>
                </form>
            </td>
            <td><?= $cat['nb_cartes'] ?></td>
            <td>
                <form method="post" onsubmit="return confirm('Supprimer cette catégorie ?');">
                    <input type="hidden" name="action" value="supprimer">
                    <input type="hidden" name="id" value="<?= $cat['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<?php require '../includes/footer.php'; ?>
