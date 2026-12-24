<?php
// Formulaire de création (Create) ou de modification (Update) d'une carte.
//   carte_form.php        -> nouvelle carte
//   carte_form.php?id=12  -> modifier la carte 12
require_once '../includes/fonctions.php';
admin_obligatoire();

$id = (int) ($_GET['id'] ?? 0);
$erreurs = [];

// Valeurs par défaut (nouvelle carte)
$carte = ['nom' => '', 'description' => '', 'rarete' => 'Vulgaris', 'image' => ''];
$categories_cochees = [];

// Si on modifie, on charge la carte existante
if ($id > 0) {
    $req = mysqli_prepare($db, 'SELECT * FROM cartes WHERE id = ?');
    mysqli_stmt_bind_param($req, 'i', $id);
    mysqli_stmt_execute($req);
    $carte = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    if (!$carte) {
        message_flash('Carte introuvable.', 'danger');
        rediriger('cartes.php');
    }

    $req = mysqli_prepare($db, 'SELECT categorie_id FROM carte_categorie WHERE carte_id = ?');
    mysqli_stmt_bind_param($req, 'i', $id);
    mysqli_stmt_execute($req);
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC) as $ligne) {
        $categories_cochees[] = (int) $ligne['categorie_id'];
    }
}

$toutes_categories = mysqli_fetch_all(mysqli_query($db, 'SELECT * FROM categories ORDER BY nom'), MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $carte['nom'] = trim($_POST['nom'] ?? '');
    $carte['description'] = trim($_POST['description'] ?? '');
    $carte['rarete'] = $_POST['rarete'] ?? '';
    $categories_cochees = [];
    foreach ($_POST['categories'] ?? [] as $cat_id) {
        $categories_cochees[] = (int) $cat_id;
    }

    if ($carte['nom'] === '' || strlen($carte['nom']) > 100) {
        $erreurs[] = 'Le nom est obligatoire (100 caractères maximum).';
    }
    if (!in_array($carte['rarete'], liste_raretes(), true)) {
        $erreurs[] = 'Rareté invalide.';
    }

    // Envoi de l'image (obligatoire pour une nouvelle carte)
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $extension = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        $extensions_ok = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (!in_array($extension, $extensions_ok, true) || getimagesize($_FILES['image']['tmp_name']) === false) {
            $erreurs[] = 'Le fichier doit être une image (jpg, jpeg, png, webp, gif).';
        } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
            $erreurs[] = 'L\'image ne doit pas dépasser 5 Mo.';
        } else {
            // Nom de fichier unique pour ne pas écraser une autre image
            $nom_fichier = 'carte_' . uniqid() . '.' . $extension;
            if (move_uploaded_file($_FILES['image']['tmp_name'], __DIR__ . '/../images/cartes/' . $nom_fichier)) {
                $carte['image'] = $nom_fichier;
            } else {
                $erreurs[] = 'Impossible d\'enregistrer l\'image.';
            }
        }
    } elseif ($carte['image'] === '') {
        $erreurs[] = 'Une image est obligatoire.';
    }

    if (count($erreurs) === 0) {
        if ($id > 0) {
            $req = mysqli_prepare($db, 'UPDATE cartes SET nom = ?, description = ?, rarete = ?, image = ? WHERE id = ?');
            mysqli_stmt_bind_param($req, 'ssssi', $carte['nom'], $carte['description'], $carte['rarete'], $carte['image'], $id);
            mysqli_stmt_execute($req);
        } else {
            $req = mysqli_prepare($db, 'INSERT INTO cartes (nom, description, rarete, image) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($req, 'ssss', $carte['nom'], $carte['description'], $carte['rarete'], $carte['image']);
            mysqli_stmt_execute($req);
            $id = mysqli_insert_id($db);
        }

        // Catégories (many-to-many) : on supprime les anciens liens puis on remet ceux cochés
        $req = mysqli_prepare($db, 'DELETE FROM carte_categorie WHERE carte_id = ?');
        mysqli_stmt_bind_param($req, 'i', $id);
        mysqli_stmt_execute($req);

        $req = mysqli_prepare($db, 'INSERT IGNORE INTO carte_categorie (carte_id, categorie_id)
                                    SELECT ?, id FROM categories WHERE id = ?');
        foreach ($categories_cochees as $cat_id) {
            mysqli_stmt_bind_param($req, 'ii', $id, $cat_id);
            mysqli_stmt_execute($req);
        }

        message_flash('Carte enregistrée.');
        rediriger('cartes.php');
    }
}

$titre = $id > 0 ? 'Modifier une carte' : 'Nouvelle carte';
$racine = '../';
require '../includes/header.php';
?>

<h1><?= e($titre) ?></h1>
<?php require '../includes/admin_onglets.php'; ?>
<a href="cartes.php">← Retour à la liste</a>

<?php foreach ($erreurs as $erreur): ?>
    <div class="alert alert-danger mt-3"><?= e($erreur) ?></div>
<?php endforeach; ?>

<form method="post" enctype="multipart/form-data" class="card card-body mt-3" style="max-width: 700px;">
    <div class="mb-3">
        <label class="form-label" for="nom">Nom</label>
        <input class="form-control" type="text" id="nom" name="nom" required maxlength="100" value="<?= e($carte['nom']) ?>">
    </div>
    <div class="mb-3">
        <label class="form-label" for="description">Description</label>
        <textarea class="form-control" id="description" name="description" rows="3"><?= e($carte['description']) ?></textarea>
    </div>
    <div class="mb-3">
        <label class="form-label" for="rarete">Rareté</label>
        <select class="form-select" id="rarete" name="rarete">
            <?php foreach (liste_raretes() as $r): ?>
                <option value="<?= $r ?>" <?= $r === $carte['rarete'] ? 'selected' : '' ?>><?= $r ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="mb-3">
        <span class="form-label d-block">Catégories</span>
        <?php foreach ($toutes_categories as $cat): ?>
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" name="categories[]" id="cat<?= $cat['id'] ?>" value="<?= $cat['id'] ?>"
                    <?= in_array((int) $cat['id'], $categories_cochees, true) ? 'checked' : '' ?>>
                <label class="form-check-label" for="cat<?= $cat['id'] ?>"><?= e($cat['nom']) ?></label>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="mb-3">
        <label class="form-label" for="image">Image <?= $id > 0 ? '(laisser vide pour garder l\'image actuelle)' : '' ?></label>
        <?php if ($carte['image'] !== ''): ?>
            <div class="mb-2"><img src="../images/cartes/<?= e($carte['image']) ?>" class="miniature" alt=""></div>
        <?php endif; ?>
        <input class="form-control" type="file" id="image" name="image" accept="image/*">
    </div>
    <button class="btn btn-success" type="submit">Enregistrer</button>
</form>

<?php require '../includes/footer.php'; ?>
