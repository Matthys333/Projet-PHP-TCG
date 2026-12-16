<?php
// Ma collection : les cartes que je possède (table "collection", relation many-to-many users <-> cartes).
// Les doublons peuvent être recyclés en Octets.
require_once 'includes/fonctions.php';

connexion_obligatoire();

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'recycler_un') {
        // Recycler UN doublon d'une carte (on garde toujours au moins 1 exemplaire)
        $carte_id = (int) ($_POST['carte_id'] ?? 0);
        $req = mysqli_prepare($db, 'SELECT cartes.rarete FROM collection
            INNER JOIN cartes ON cartes.id = collection.carte_id
            WHERE collection.user_id = ? AND collection.carte_id = ? AND collection.quantite >= 2');
        mysqli_stmt_bind_param($req, 'ii', $user_id, $carte_id);
        mysqli_stmt_execute($req);
        $ligne = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

        if ($ligne && retirer_carte($db, $user_id, $carte_id)) {
            $gain = valeur_recyclage($ligne['rarete']);
            gagner($db, $user_id, $gain);
            message_flash('Doublon recyclé : +' . $gain . ' Octets.');
        } else {
            message_flash('Tu n\'as pas de doublon de cette carte.', 'warning');
        }
    } elseif ($action === 'recycler_tout') {
        // Recycler tous les doublons d'un coup
        $req = mysqli_prepare($db, 'SELECT collection.carte_id, collection.quantite, cartes.rarete FROM collection
            INNER JOIN cartes ON cartes.id = collection.carte_id
            WHERE collection.user_id = ? AND collection.quantite >= 2');
        mysqli_stmt_bind_param($req, 'i', $user_id);
        mysqli_stmt_execute($req);
        $doublons = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);

        $total = 0;
        $req_maj = mysqli_prepare($db, 'UPDATE collection SET quantite = 1 WHERE user_id = ? AND carte_id = ?');
        foreach ($doublons as $d) {
            mysqli_stmt_bind_param($req_maj, 'ii', $user_id, $d['carte_id']);
            mysqli_stmt_execute($req_maj);
            $total += valeur_recyclage($d['rarete']) * ($d['quantite'] - 1);
        }
        gagner($db, $user_id, $total);

        if ($total > 0) {
            message_flash('Tous tes doublons ont été recyclés : +' . nombre($total) . ' Octets.');
        } else {
            message_flash('Tu n\'as aucun doublon à recycler.', 'info');
        }
    }
    rediriger('collection.php');
}

// Filtres
$recherche = trim($_GET['recherche'] ?? '');
$categorie_id = (int) ($_GET['categorie'] ?? 0);
$voir_manquantes = isset($_GET['manquantes']);

// Progression par catégorie : nombre de cartes possédées / nombre total
$req = mysqli_prepare($db, 'SELECT categories.id, categories.nom,
        COUNT(carte_categorie.carte_id) AS total,
        COUNT(collection.carte_id) AS possedees
    FROM categories
    INNER JOIN carte_categorie ON carte_categorie.categorie_id = categories.id
    LEFT JOIN collection ON collection.carte_id = carte_categorie.carte_id AND collection.user_id = ?
    GROUP BY categories.id, categories.nom
    ORDER BY possedees DESC, categories.nom');
mysqli_stmt_bind_param($req, 'i', $user_id);
mysqli_stmt_execute($req);
$progression = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);

// Liste des cartes : toutes (avec quantité 0 si manquante) ou seulement celles possédées
$sql = 'SELECT DISTINCT cartes.*, COALESCE(collection.quantite, 0) AS quantite,
        (collection.quantite IS NULL) AS manque
    FROM cartes
    LEFT JOIN collection ON collection.carte_id = cartes.id AND collection.user_id = ?
    LEFT JOIN carte_categorie ON carte_categorie.carte_id = cartes.id
    WHERE 1 = 1';
$types = 'i';
$valeurs = [$user_id];
if (!$voir_manquantes) {
    $sql .= ' AND collection.quantite >= 1';
}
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
$sql .= ' ORDER BY manque, cartes.nom';
$req = mysqli_prepare($db, $sql);
mysqli_stmt_bind_param($req, $types, ...$valeurs);
mysqli_stmt_execute($req);
$cartes = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);

// Statistiques générales
$req = mysqli_prepare($db, 'SELECT COUNT(*) AS differentes, COALESCE(SUM(quantite - 1), 0) AS doublons FROM collection WHERE user_id = ?');
mysqli_stmt_bind_param($req, 'i', $user_id);
mysqli_stmt_execute($req);
$stats = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
$nb_total_cartes = (int) mysqli_fetch_assoc(mysqli_query($db, 'SELECT COUNT(*) AS nb FROM cartes'))['nb'];

// Pour garder les filtres dans les liens
function lien_collection($categorie, $manquantes, $recherche)
{
    $parametres = [];
    if ($categorie > 0) {
        $parametres['categorie'] = $categorie;
    }
    if ($manquantes) {
        $parametres['manquantes'] = 1;
    }
    if ($recherche !== '') {
        $parametres['recherche'] = $recherche;
    }
    if (count($parametres) === 0) {
        return 'collection.php';
    }
    return 'collection.php?' . http_build_query($parametres);
}

$titre = 'Ma collection';
require 'includes/header.php';
?>

<?= grand_titre('Ta', 'collection') ?>
<p class="intro">Tu as <strong><?= $stats['differentes'] ?></strong> cartes différentes sur <?= $nb_total_cartes ?> et <strong><?= $stats['doublons'] ?></strong> doublons. Tes doublons s'échangent, se vendent au marché ou se recyclent en Octets.</p>

<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="<?= e(lien_collection($categorie_id, !$voir_manquantes, $recherche)) ?>" class="btn-sombre petit"><?= $voir_manquantes ? 'Masquer' : 'Afficher' ?> les cartes manquantes</a>
    <a href="marche.php?onglet=vendre" class="btn-sombre petit">Vendre mes doublons</a>
    <a href="echanges.php?onglet=proposer" class="btn-sombre petit">Proposer un échange</a>
    <form method="post" onsubmit="return confirm('Recycler tous tes doublons en Octets ?');">
        <input type="hidden" name="action" value="recycler_tout">
        <button class="btn-sombre petit" type="submit">♻ Recycler mes doublons</button>
    </form>
</div>

<form method="get" class="mb-3">
    <?php if ($categorie_id > 0): ?><input type="hidden" name="categorie" value="<?= $categorie_id ?>"><?php endif; ?>
    <?php if ($voir_manquantes): ?><input type="hidden" name="manquantes" value="1"><?php endif; ?>
    <input type="search" name="recherche" class="recherche" placeholder="Chercher une carte…" value="<?= e($recherche) ?>">
</form>

<!-- Progression par catégorie -->
<div class="row g-2 mb-4">
    <div class="col-6 col-md-3">
        <a href="<?= e(lien_collection(0, $voir_manquantes, $recherche)) ?>" class="bloc d-block p-3 mb-0 text-decoration-none text-reset <?= $categorie_id === 0 ? 'border-primary' : '' ?>">
            <div class="fw-bold small">Toutes les cartes</div>
            <div class="petit-label"><?= $stats['differentes'] ?>/<?= $nb_total_cartes ?></div>
            <div class="barre"><div style="width: <?= $nb_total_cartes > 0 ? round($stats['differentes'] * 100 / $nb_total_cartes) : 0 ?>%"></div></div>
        </a>
    </div>
    <?php foreach ($progression as $p): ?>
        <div class="col-6 col-md-3">
            <a href="<?= e(lien_collection($p['id'], $voir_manquantes, $recherche)) ?>" class="bloc d-block p-3 mb-0 text-decoration-none text-reset <?= (int) $p['id'] === $categorie_id ? 'border-primary' : '' ?>">
                <div class="fw-bold small"><?= e($p['nom']) ?></div>
                <div class="petit-label"><?= $p['possedees'] ?>/<?= $p['total'] ?></div>
                <div class="barre <?= $p['possedees'] == $p['total'] ? 'jaune' : '' ?>"><div style="width: <?= round($p['possedees'] * 100 / $p['total']) ?>%"></div></div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<?php if (count($cartes) === 0): ?>
    <div class="bloc bloc-vide">
        <strong>Rien ici pour l'instant</strong>
        Ouvre ton <a href="index.php">booster gratuit</a> ou passe à la <a href="boutique.php">boutique</a>.
    </div>
<?php endif; ?>

<div class="grille-cartes">
    <?php foreach ($cartes as $carte): ?>
        <div class="tcg-carte <?= $carte['quantite'] == 0 ? 'manquante' : 'brille-' . e(strtolower($carte['rarete'])) ?>">
            <?php if ($carte['quantite'] > 0): ?>
                <span class="quantite">x<?= $carte['quantite'] ?></span>
            <?php endif; ?>
            <a href="carte.php?id=<?= $carte['id'] ?>">
                <img src="images/cartes/<?= e($carte['image']) ?>" alt="<?= e($carte['nom']) ?>" loading="lazy">
            </a>
            <div class="infos">
                <div class="nom"><?= $carte['quantite'] == 0 ? '???' : e($carte['nom']) ?></div>
                <?= badge_rarete($carte['rarete']) ?>
            </div>
            <?php if ($carte['quantite'] >= 2): ?>
                <div class="actions">
                    <form method="post">
                        <input type="hidden" name="action" value="recycler_un">
                        <input type="hidden" name="carte_id" value="<?= $carte['id'] ?>">
                        <button class="btn-sombre petit" type="submit">♻ +<?= valeur_recyclage($carte['rarete']) ?></button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<?php require 'includes/footer.php'; ?>
