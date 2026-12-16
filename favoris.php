<?php
// Gestion des cartes favorites, stockées dans un COOKIE (réservé aux joueurs connectés, car on y voit les cartes).
//   - ajout      : action=ajouter   (ajoute un id dans le cookie)
//   - modification : action=monter (change l'ordre des favoris dans le cookie)
//   - suppression : action=retirer (retire un id) ou action=vider (supprime le cookie)
require_once 'includes/fonctions.php';
connexion_obligatoire();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $carte_id = (int) ($_POST['carte_id'] ?? 0);
    $favoris = lire_favoris();

    if ($action === 'ajouter' && $carte_id > 0) {
        if (!in_array($carte_id, $favoris, true) && count($favoris) < 50) {
            $favoris[] = $carte_id;
        }
        enregistrer_favoris($favoris);
        message_flash('Carte ajoutée aux favoris.');
    } elseif ($action === 'retirer') {
        $favoris = array_values(array_diff($favoris, [$carte_id]));
        enregistrer_favoris($favoris);
        message_flash('Carte retirée des favoris.');
    } elseif ($action === 'monter') {
        // On échange la carte avec celle juste avant elle
        $position = array_search($carte_id, $favoris, true);
        if ($position !== false && $position > 0) {
            $temp = $favoris[$position - 1];
            $favoris[$position - 1] = $favoris[$position];
            $favoris[$position] = $temp;
            enregistrer_favoris($favoris);
        }
    } elseif ($action === 'vider') {
        // Suppression du cookie : on lui donne une date d'expiration passée
        setcookie('favoris', '', time() - 3600, '/');
        message_flash('Tous les favoris ont été supprimés.');
    }

    // Retour à la page d'où on vient (seulement des pages de notre site)
    $retour = $_POST['retour'] ?? 'catalogue.php';
    if (!preg_match('/^[a-z_]+\.php(\?id=\d+)?$/', $retour)) {
        $retour = 'catalogue.php';
    }
    rediriger($retour);
}

// Affichage de la liste des favoris
$favoris = lire_favoris();
$cartes = [];
foreach ($favoris as $id) {
    $req = mysqli_prepare($db, 'SELECT * FROM cartes WHERE id = ?');
    mysqli_stmt_bind_param($req, 'i', $id);
    mysqli_stmt_execute($req);
    $carte = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    if ($carte) {
        $cartes[] = $carte;
    }
}

$titre = 'Mes favoris';
require 'includes/header.php';
?>

<p class="sur-titre">Gardées dans un cookie</p>
<?= grand_titre('Mes', 'favoris') ?>
<p class="intro">Vos favoris sont enregistrés dans un cookie de votre navigateur pendant 30 jours, même sans compte.</p>

<?php if (count($cartes) === 0): ?>
    <div class="alert alert-info">Vous n'avez pas encore de favoris. Clique sur « ☆ Favori » dans le <a href="catalogue.php">catalogue</a>.</div>
<?php else: ?>
    <div class="bloc"><table class="table align-middle mb-0">
        <thead>
            <tr><th>Ordre</th><th>Carte</th><th>Nom</th><th>Rareté</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($cartes as $i => $carte): ?>
            <tr>
                <td><?= $i + 1 ?></td>
                <td><img src="images/cartes/<?= e($carte['image']) ?>" class="miniature" alt=""></td>
                <td><a href="carte.php?id=<?= $carte['id'] ?>"><?= e($carte['nom']) ?></a></td>
                <td><?= badge_rarete($carte['rarete']) ?></td>
                <td>
                    <form method="post" class="d-inline">
                        <input type="hidden" name="carte_id" value="<?= $carte['id'] ?>">
                        <input type="hidden" name="retour" value="favoris.php">
                        <button class="btn-sombre petit" name="action" value="monter" <?= $i === 0 ? 'disabled' : '' ?>>↑ Monter</button>
                        <button class="btn-rouge petit" name="action" value="retirer">Retirer</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>

    <form method="post">
        <input type="hidden" name="retour" value="favoris.php">
        <button class="btn-rouge" name="action" value="vider">Supprimer tous les favoris</button>
    </form>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
