<?php
// Catalogue : toutes les cartes du jeu, avec recherche et filtres.
require_once 'includes/fonctions.php';
connexion_obligatoire(); // les visiteurs ne doivent pas voir les cartes

$titre = 'Catalogue';

// Filtres envoyés dans l'URL (méthode GET)
$recherche = trim($_GET['recherche'] ?? '');
$categorie_id = (int) ($_GET['categorie'] ?? 0);
$rarete = $_GET['rarete'] ?? '';
if (!in_array($rarete, liste_raretes(), true)) {
    $rarete = '';
}

// Construction de la requête selon les filtres choisis
$sql = 'SELECT DISTINCT cartes.* FROM cartes
        LEFT JOIN carte_categorie ON carte_categorie.carte_id = cartes.id
        WHERE 1 = 1';
$types = '';
$valeurs = [];

if ($recherche !== '') {
    $sql .= ' AND cartes.nom LIKE ?';
    $types .= 's';
    $valeurs[] = '%' . $recherche . '%';
}
if ($categorie_id > 0) {
    $sql .= ' AND carte_categorie.categorie_id = ?';
    $types .= 'i';
    $valeurs[] = $categorie_id;
}
if ($rarete !== '') {
    $sql .= ' AND cartes.rarete = ?';
    $types .= 's';
    $valeurs[] = $rarete;
}
$sql .= ' ORDER BY cartes.nom';

$req = mysqli_prepare($db, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($req, $types, ...$valeurs);
}
mysqli_stmt_execute($req);
$cartes = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);

// Liste des catégories pour le menu déroulant
$categories = mysqli_fetch_all(mysqli_query($db, 'SELECT * FROM categories ORDER BY nom'), MYSQLI_ASSOC);

$favoris = lire_favoris();

require 'includes/header.php';
?>

<p class="sur-titre">Toutes les cartes de la promo</p>
<?= grand_titre('Le', 'catalogue') ?>
<p class="intro">Les <?= count($cartes) ?> cartes du jeu. Clique sur une carte pour la voir en grand, ou ajoute-la à tes favoris (gardés dans un cookie, même sans compte).</p>

<!-- Formulaire de filtres -->
<form method="get" class="row g-2 mb-4">
    <div class="col-md-6">
        <input type="search" name="recherche" class="recherche" placeholder="Chercher une carte…" value="<?= e($recherche) ?>">
    </div>
    <div class="col-md-2">
        <select name="categorie" class="form-select h-100">
            <option value="0">Catégories</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat['id'] ?>" <?= $cat['id'] == $categorie_id ? 'selected' : '' ?>><?= e($cat['nom']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2">
        <select name="rarete" class="form-select h-100">
            <option value="">Raretés</option>
            <?php foreach (liste_raretes() as $r): ?>
                <option value="<?= $r ?>" <?= $r === $rarete ? 'selected' : '' ?>><?= $r ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2 d-grid">
        <button class="btn-blanc" type="submit">Filtrer</button>
    </div>
</form>

<?php if (count($cartes) === 0): ?>
    <div class="bloc bloc-vide"><strong>Aucune carte</strong>Essaie une autre recherche.</div>
<?php endif; ?>

<div class="grille-cartes">
    <?php foreach ($cartes as $carte): ?>
        <div class="tcg-carte brille-<?= e(strtolower($carte['rarete'])) ?>">
            <a href="carte.php?id=<?= $carte['id'] ?>">
                <img src="images/cartes/<?= e($carte['image']) ?>" alt="<?= e($carte['nom']) ?>" loading="lazy">
            </a>
            <div class="infos">
                <div class="nom"><?= e($carte['nom']) ?></div>
                <?= badge_rarete($carte['rarete']) ?>
            </div>
            <div class="actions">
                <form method="post" action="favoris.php">
                    <input type="hidden" name="carte_id" value="<?= $carte['id'] ?>">
                    <input type="hidden" name="retour" value="catalogue.php">
                    <?php if (in_array((int) $carte['id'], $favoris, true)): ?>
                        <input type="hidden" name="action" value="retirer">
                        <button class="btn-sombre petit texte-or" type="submit">★ Favori</button>
                    <?php else: ?>
                        <input type="hidden" name="action" value="ajouter">
                        <button class="btn-sombre petit" type="submit">☆ Favori</button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require 'includes/footer.php'; ?>
