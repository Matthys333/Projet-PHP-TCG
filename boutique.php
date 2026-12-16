<?php
// La boutique : on dépense ses Octets pour des boosters ou des cartes du jour.
require_once 'includes/fonctions.php';

connexion_obligatoire();

// Les boosters vendus : prix, nombre de cartes, rareté garantie pour la dernière carte
$boosters = [
    'classique' => ['nom' => 'Classique', 'prix' => 100, 'cartes' => 3, 'garantie' => 'Vulgaris', 'couleur' => ''],
    'prestige' => ['nom' => 'Prestige', 'prix' => 1000, 'cartes' => 5, 'garantie' => 'Mythicus', 'couleur' => 'or'],
];
$booster_theme = ['prix' => 250, 'cartes' => 3, 'garantie' => 'Rarus'];

// Les cartes du jour changent chaque jour : RAND(nombre) donne toujours le même ordre pour le même nombre
$graine = (int) date('Ymd');
$req = mysqli_prepare($db, 'SELECT * FROM cartes ORDER BY RAND(?) LIMIT 4');
mysqli_stmt_bind_param($req, 'i', $graine);
mysqli_stmt_execute($req);
$cartes_du_jour = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);

// Prix d'une carte du jour = 4 fois sa valeur de recyclage
function prix_carte_du_jour($rarete)
{
    return valeur_recyclage($rarete) * 4;
}

$categories = mysqli_fetch_all(mysqli_query($db, 'SELECT categories.*, COUNT(carte_categorie.carte_id) AS nb
    FROM categories INNER JOIN carte_categorie ON carte_categorie.categorie_id = categories.id
    GROUP BY categories.id ORDER BY categories.nom'), MYSQLI_ASSOC);

$cartes_obtenues = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $user_id = $_SESSION['user_id'];

    if ($action === 'booster' && isset($boosters[$_POST['type'] ?? ''])) {
        // Booster classique ou prestige
        $b = $boosters[$_POST['type']];
        if (payer($db, $user_id, $b['prix'])) {
            $cartes_obtenues = ouvrir_booster($db, $user_id, $b['cartes'], 0, $b['garantie']);
        } else {
            message_flash('Tu n\'as pas assez d\'Octets.', 'danger');
            rediriger('boutique.php');
        }
    } elseif ($action === 'theme') {
        // Booster à thème : seulement les cartes d'une catégorie
        $categorie_id = (int) ($_POST['categorie_id'] ?? 0);
        if (payer($db, $user_id, $booster_theme['prix'])) {
            $cartes_obtenues = ouvrir_booster($db, $user_id, $booster_theme['cartes'], $categorie_id, $booster_theme['garantie']);
            if (count($cartes_obtenues) === 0) {
                // Catégorie vide ou inexistante : on rembourse
                gagner($db, $user_id, $booster_theme['prix']);
                message_flash('Ce booster n\'est pas disponible, tu as été remboursé.', 'warning');
                rediriger('boutique.php?rayon=themes');
            }
        } else {
            message_flash('Tu n\'as pas assez d\'Octets.', 'danger');
            rediriger('boutique.php?rayon=themes');
        }
    } elseif ($action === 'carte_du_jour') {
        // On vérifie que la carte fait bien partie des cartes du jour
        $carte_id = (int) ($_POST['carte_id'] ?? 0);
        $carte_achetee = null;
        foreach ($cartes_du_jour as $carte) {
            if ((int) $carte['id'] === $carte_id) {
                $carte_achetee = $carte;
            }
        }
        if ($carte_achetee === null) {
            message_flash('Cette carte n\'est pas en vente aujourd\'hui.', 'danger');
        } elseif (payer($db, $user_id, prix_carte_du_jour($carte_achetee['rarete']))) {
            ajouter_carte($db, $user_id, $carte_achetee['id']);
            message_flash('Tu as acheté « ' . $carte_achetee['nom'] . ' » !');
        } else {
            message_flash('Tu n\'as pas assez d\'Octets.', 'danger');
        }
        rediriger('boutique.php?rayon=jour');
    }
}

$rayon = $_GET['rayon'] ?? 'boosters';
if (!in_array($rayon, ['boosters', 'themes', 'jour'], true)) {
    $rayon = 'boosters';
}
$solde = mes_octets($db);

$titre = 'Boutique';
require 'includes/header.php';
?>

<p class="sur-titre">Tout se paie en Octets</p>
<?= grand_titre('La', 'boutique') ?>
<p class="intro">Des boosters, des boosters à thème et des cartes du jour. Les Octets ne s'achètent pas : tu en gagnes en recyclant tes doublons et en vendant au marché. Tu as <strong><?= nombre($solde) ?> Octets</strong>.</p>

<?php require 'includes/cartes_obtenues.php'; ?>

<nav class="onglets">
    <a href="boutique.php?rayon=boosters" class="<?= $rayon === 'boosters' ? 'actif' : '' ?>">Boosters</a>
    <a href="boutique.php?rayon=themes" class="<?= $rayon === 'themes' ? 'actif' : '' ?>">Boosters à thème</a>
    <a href="boutique.php?rayon=jour" class="<?= $rayon === 'jour' ? 'actif' : '' ?>">Cartes du jour</a>
</nav>

<?php if ($rayon === 'boosters'): ?>

    <p class="sur-titre">Événement</p>
    <div class="bloc bloc-vedette">
        <div class="row align-items-center g-4">
            <div class="col-md-7">
                <span class="tag-rarete r-legendarius mb-3">★ Collection prestige</span>
                <h2 class="grand-titre" style="font-size: clamp(2.5rem, 6vw, 4.5rem);">Booster <span>prestige</span></h2>
                <p class="intro mb-3"><?= $boosters['prestige']['cartes'] ?> cartes, et la dernière est <strong class="texte-or">Mythicus ou Arcanus garantie</strong>. Le meilleur moyen de grimper au classement.</p>
                <form method="post" class="d-flex align-items-center gap-3 flex-wrap">
                    <input type="hidden" name="action" value="booster">
                    <input type="hidden" name="type" value="prestige">
                    <button class="btn-blanc" type="submit" <?= $solde < $boosters['prestige']['prix'] ? 'disabled' : '' ?>>Acheter</button>
                    <span class="prix"><span class="piece"></span><?= nombre($boosters['prestige']['prix']) ?></span>
                </form>
            </div>
            <div class="col-md-5">
                <div class="booster or">
                    <span class="marque">TCG L2 INFO</span>
                    <span class="nom-booster">Prestige</span>
                    <span class="detail">5 cartes · Mythicus garantie</span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-md-6">
            <div class="bloc text-center h-100">
                <div class="booster mb-4">
                    <span class="marque">TCG L2 INFO</span>
                    <span class="nom-booster">Classique</span>
                    <span class="detail"><?= $boosters['classique']['cartes'] ?> cartes · toutes raretés</span>
                </div>
                <h3 class="titre-bloc">Booster classique</h3>
                <p class="petit-label"><?= $boosters['classique']['cartes'] ?> cartes de toutes les raretés.</p>
                <form method="post">
                    <input type="hidden" name="action" value="booster">
                    <input type="hidden" name="type" value="classique">
                    <button class="btn-bleu" type="submit" <?= $solde < $boosters['classique']['prix'] ? 'disabled' : '' ?>>
                        <span class="piece"></span> <?= $boosters['classique']['prix'] ?>
                    </button>
                </form>
            </div>
        </div>
        <div class="col-md-6">
            <div class="bloc h-100">
                <h3 class="titre-bloc mb-3">Chances d'obtention</h3>
                <?php foreach (chances_booster() as $rarete => $chance): ?>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <?= badge_rarete($rarete) ?>
                        <span class="petit-label"><?= $chance ?> %</span>
                    </div>
                    <div class="barre mt-0 mb-2"><div style="width: <?= $chance * 2 ?>%"></div></div>
                <?php endforeach; ?>
                <p class="petit-label mt-3 mb-0">Anti-malchance : une Legendarius est garantie si tu ouvres <?= PITY_LEGENDARIUS ?> boosters sans en avoir eu, et une Mythicus après <?= PITY_MYTHICUS ?> boosters sans Mythicus. Tous les boosters comptent (accueil et boutique).</p>
            </div>
        </div>
    </div>

<?php elseif ($rayon === 'themes'): ?>

    <div class="row g-4">
        <?php foreach ($categories as $i => $cat): ?>
            <?php $couleurs = ['', 'violet', 'vert', 'or']; ?>
            <div class="col-md-6 col-lg-4">
                <div class="bloc text-center h-100">
                    <div class="booster petit-booster mb-3 <?= $couleurs[$i % 4] ?>">
                        <span class="marque">À THÈME</span>
                        <span class="nom-booster"><?= e($cat['nom']) ?></span>
                        <span class="detail"><?= $booster_theme['cartes'] ?> cartes</span>
                    </div>
                    <h3 class="titre-bloc"><?= e($cat['nom']) ?></h3>
                    <p class="petit-label"><?= $booster_theme['cartes'] ?> cartes parmi les <?= $cat['nb'] ?> de la catégorie · <?= $booster_theme['garantie'] ?> ou mieux garantie</p>
                    <form method="post">
                        <input type="hidden" name="action" value="theme">
                        <input type="hidden" name="categorie_id" value="<?= $cat['id'] ?>">
                        <button class="btn-bleu" type="submit" <?= $solde < $booster_theme['prix'] ? 'disabled' : '' ?>>
                            <span class="piece"></span> <?= $booster_theme['prix'] ?>
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>

    <p class="petit-label">Nouvelles cartes demain à minuit.</p>
    <div class="grille-cartes">
        <?php foreach ($cartes_du_jour as $carte): ?>
            <?php $prix = prix_carte_du_jour($carte['rarete']); ?>
            <div class="tcg-carte brille-<?= e(strtolower($carte['rarete'])) ?>">
                <span class="quantite">x<?= quantite_possedee($db, $_SESSION['user_id'], $carte['id']) ?></span>
                <a href="carte.php?id=<?= $carte['id'] ?>"><img src="images/cartes/<?= e($carte['image']) ?>" alt="<?= e($carte['nom']) ?>"></a>
                <div class="infos">
                    <div class="nom"><?= e($carte['nom']) ?></div>
                    <?= badge_rarete($carte['rarete']) ?>
                </div>
                <div class="actions">
                    <form method="post">
                        <input type="hidden" name="action" value="carte_du_jour">
                        <input type="hidden" name="carte_id" value="<?= $carte['id'] ?>">
                        <button class="btn-bleu petit" type="submit" <?= $solde < $prix ? 'disabled' : '' ?>><span class="piece"></span> <?= nombre($prix) ?></button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php endif; ?>

<?php require 'includes/footer.php'; ?>
