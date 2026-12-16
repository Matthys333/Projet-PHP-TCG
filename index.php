<?php
// index.php : point d'entrée du site, accueil du jeu.
require_once 'includes/fonctions.php';

$titre = 'Accueil';
$cartes_obtenues = [];

// ---------- Ouvrir un booster de la réserve, ou tous d'un coup ----------
$action = $_POST['action'] ?? '';
$nb_ouverts = 0;
if (est_connecte() && $_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'gratuit' || $action === 'tout')) {
    try {
        // Transaction : la ligne du joueur est bloquée, un double clic ne peut pas ouvrir 2 fois les mêmes boosters
        mysqli_begin_transaction($db);
        $reserve = reserve_boosters($db, $_SESSION['user_id']);
        if ($action === 'tout') {
            $nb_ouverts = $reserve['nb'];     // tous les boosters de la réserve
        } elseif ($reserve['nb'] >= 1) {
            $nb_ouverts = 1;                  // un seul booster
        }
        if ($nb_ouverts > 0) {
            $req = mysqli_prepare($db, 'UPDATE users SET boosters_reserve = boosters_reserve - ? WHERE id = ?');
            mysqli_stmt_bind_param($req, 'ii', $nb_ouverts, $_SESSION['user_id']);
            mysqli_stmt_execute($req);
        }
        mysqli_commit($db);
    } catch (mysqli_sql_exception $erreur) {
        mysqli_rollback($db);
        $nb_ouverts = 0;
    }

    if ($nb_ouverts > 0) {
        // On ouvre les boosters un par un et on met toutes les cartes dans le même tableau
        for ($b = 0; $b < $nb_ouverts; $b++) {
            $cartes = ouvrir_booster($db, $_SESSION['user_id'], CARTES_PAR_BOOSTER, 0, 'Vulgaris');
            $cartes_obtenues = array_merge($cartes_obtenues, $cartes);
        }
    } else {
        message_flash('Ta réserve est vide, attends le prochain booster.', 'warning');
        rediriger('index.php');
    }
}

// ---------- Infos du joueur connecté ----------
$secondes_restantes = 0;
$mes_boosters = 0;
$ma_place = 0;
$mon_score = 0;
$mes_cartes = 0;
$nb_joueurs = 0;

$nb_total_cartes = (int) mysqli_fetch_assoc(mysqli_query($db, 'SELECT COUNT(*) AS nb FROM cartes'))['nb'];

if (est_connecte()) {
    $reserve = reserve_boosters($db, $_SESSION['user_id']);
    $mes_boosters = $reserve['nb'];
    $pity = compteurs_pity($db, $_SESSION['user_id']);
    $secondes_restantes = $reserve['secondes'];

    // Ma place au classement
    $classement = classement_joueurs($db);
    $nb_joueurs = count($classement);
    foreach ($classement as $position => $joueur) {
        if ((int) $joueur['id'] === (int) $_SESSION['user_id']) {
            $ma_place = $position + 1;
            $mon_score = $joueur['points'];
            $mes_cartes = $joueur['nb_cartes'];
        }
    }
}

// ---------- Les beaux tirages (cartes rares tirées récemment par tous les joueurs) ----------
$beaux_tirages = mysqli_fetch_all(mysqli_query($db, "SELECT cartes.id, cartes.nom, cartes.image, cartes.rarete, users.pseudo, tirages.date_tirage
    FROM tirages
    INNER JOIN cartes ON cartes.id = tirages.carte_id
    INNER JOIN users ON users.id = tirages.user_id
    WHERE cartes.rarete IN ('Rarus', 'Eximius', 'Legendarius', 'Mythicus', 'Arcanus')
    ORDER BY tirages.date_tirage DESC, tirages.id DESC
    LIMIT 8"), MYSQLI_ASSOC);

// Pour les visiteurs : nombre de cartes de chaque rareté (on ne montre pas les cartes elles-mêmes)
$cartes_par_rarete = [];
$resultat = mysqli_query($db, 'SELECT rarete, COUNT(*) AS nb FROM cartes GROUP BY rarete');
while ($ligne = mysqli_fetch_assoc($resultat)) {
    $cartes_par_rarete[$ligne['rarete']] = (int) $ligne['nb'];
}

require 'includes/header.php';
?>

<?php if (!est_connecte()): ?>
    <!-- ================= Visiteur non connecté ================= -->
    <p class="sur-titre">Jeu de cartes à collectionner</p>
    <?= grand_titre('Le jeu de', 'la promo') ?>
    <p class="intro"><?= $nb_total_cartes ?> cartes à collectionner. Ouvre des boosters, complète ta collection, échange avec les autres joueurs, vends au marché et grimpe au classement.</p>
    <div class="d-flex gap-2 flex-wrap mb-5">
        <a href="inscription.php" class="btn-bleu">Commencer à jouer</a>
        <a href="connexion.php" class="btn-sombre">J'ai déjà un compte</a>
    </div>

    <!-- Les visiteurs ne voient pas les cartes, seulement les raretés : la surprise est gardée pour les joueurs -->
    <div class="bloc">
        <p class="sur-titre">Du moins rare au plus rare</p>
        <h2 class="titre-bloc mb-2">Les 7 raretés</h2>
        <p class="petit-label mb-4">Les cartes restent cachées : inscris-toi et ouvre tes premiers boosters pour les découvrir.</p>
        <div class="grille-raretes">
            <?php $chances = chances_booster(); ?>
            <?php foreach (points_rarete() as $rarete => $points): ?>
                <div class="carte-mystere brille-<?= e(strtolower($rarete)) ?>">
                    <div class="dos"><span>?</span></div>
                    <div class="infos">
                        <?= badge_rarete($rarete) ?>
                        <div class="petit-label mt-2"><?= $cartes_par_rarete[$rarete] ?? 0 ?> cartes · <?= $chances[$rarete] ?> % de chance</div>
                        <div class="petit-label"><?= $points ?> pts au classement</div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

<?php else: ?>
    <!-- ================= Joueur connecté ================= -->
    <?php require 'includes/cartes_obtenues.php'; ?>

    <div class="bloc text-center">
        <p class="sur-titre">Boosters offerts</p>
        <h2 class="titre-bloc mb-4">Tes boosters</h2>

        <div class="booster mb-4">
            <span class="marque">TCG L2 INFO</span>
            <span class="nom-booster">Booster<br>gratuit</span>
            <span class="detail"><?= CARTES_PAR_BOOSTER ?> cartes · toutes raretés</span>
        </div>

        <!-- Réserve : une case allumée par booster disponible -->
        <p class="petit-label mb-2">Réserve : <strong><?= $mes_boosters ?> / <?= RESERVE_BOOSTERS_MAX ?></strong></p>
        <div class="reserve mb-4">
            <?php for ($i = 1; $i <= RESERVE_BOOSTERS_MAX; $i++): ?>
                <span class="<?= $i <= $mes_boosters ? 'plein' : '' ?>"></span>
            <?php endfor; ?>
        </div>

        <div class="d-flex gap-2 justify-content-center flex-wrap">
            <form method="post">
                <input type="hidden" name="action" value="gratuit">
                <button class="btn-bleu" type="submit" <?= $mes_boosters === 0 ? 'disabled' : '' ?>>Ouvrir</button>
            </form>
            <form method="post">
                <input type="hidden" name="action" value="tout">
                <button class="btn-blanc" type="submit" <?= $mes_boosters < 2 ? 'disabled' : '' ?>>Tout ouvrir (<?= $mes_boosters ?>)</button>
            </form>
            <a href="boutique.php" class="btn-sombre">Acheter des boosters</a>
        </div>

        <p class="petit-label mt-3 mb-0">
            <?php if ($secondes_restantes === 0): ?>
                Ta réserve est pleine ! Ouvre un booster pour relancer la recharge (1 toutes les <?= MINUTES_RECHARGE_BOOSTER ?> min).
            <?php else: ?>
                Prochain booster dans <strong id="compte-a-rebours" data-secondes="<?= $secondes_restantes ?>"><?= floor($secondes_restantes / 60) ?> min <?= sprintf('%02d', $secondes_restantes % 60) ?> s</strong>
            <?php endif; ?>
        </p>

        <!-- Anti-malchance : combien de boosters avant la garantie -->
        <div class="pity mt-4">
            <p class="sur-titre mb-2">Anti-malchance</p>
            <div class="d-flex justify-content-center gap-4 flex-wrap">
                <div>
                    <?= badge_rarete('Legendarius') ?>
                    <div class="petit-label mt-1">
                        <?php if ($pity['legendarius'] === 1): ?>
                            <strong>garantie au prochain booster</strong>
                        <?php else: ?>
                            garantie dans <strong><?= $pity['legendarius'] ?></strong> boosters
                        <?php endif; ?>
                    </div>
                    <div class="barre jaune mb-0"><div style="width: <?= round((PITY_LEGENDARIUS - $pity['legendarius']) * 100 / PITY_LEGENDARIUS) ?>%"></div></div>
                </div>
                <div>
                    <?= badge_rarete('Mythicus') ?>
                    <div class="petit-label mt-1">
                        <?php if ($pity['mythicus'] === 1): ?>
                            <strong>garantie au prochain booster</strong>
                        <?php else: ?>
                            garantie dans <strong><?= $pity['mythicus'] ?></strong> boosters
                        <?php endif; ?>
                    </div>
                    <div class="barre rouge mb-0"><div style="width: <?= round((PITY_MYTHICUS - $pity['mythicus']) * 100 / PITY_MYTHICUS) ?>%"></div></div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Compte à rebours en direct (simple JavaScript, sans bibliothèque)
        var compteur = document.getElementById('compte-a-rebours');
        if (compteur) {
            var secondes = parseInt(compteur.dataset.secondes, 10);
            setInterval(function () {
                secondes = secondes - 1;
                if (secondes <= 0) {
                    window.location.reload(); // un booster de plus : on recharge la page
                    return;
                }
                var s = secondes % 60;
                compteur.textContent = Math.floor(secondes / 60) + ' min ' + (s < 10 ? '0' : '') + s + ' s';
            }, 1000);
        }
    </script>

    <div class="row g-4 mb-4">
        <div class="col-md-6">
            <div class="bloc h-100 mb-0">
                <p class="sur-titre">Ta collection</p>
                <div class="gros-chiffre"><?= $mes_cartes ?> <span class="petit-label">/ <?= $nb_total_cartes ?> cartes</span></div>
                <div class="barre"><div style="width: <?= $nb_total_cartes > 0 ? round($mes_cartes * 100 / $nb_total_cartes) : 0 ?>%"></div></div>
                <p class="petit-label">Il te manque <?= $nb_total_cartes - $mes_cartes ?> cartes pour tout avoir.</p>
                <a href="collection.php" class="btn-sombre petit">Voir ma collection</a>
            </div>
        </div>
        <div class="col-md-6">
            <div class="bloc h-100 mb-0">
                <p class="sur-titre">Classement</p>
                <div class="gros-chiffre"><?= $ma_place ?><sup>e</sup> <span class="petit-label">sur <?= $nb_joueurs ?> joueurs</span></div>
                <p class="petit-label mt-2">Ton score : <strong><?= nombre($mon_score) ?> pts</strong>. Chaque nouvelle carte rare te fait monter.</p>
                <a href="classement.php" class="btn-sombre petit">Voir le classement</a>
            </div>
        </div>
    </div>

    <div class="bloc">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <p class="sur-titre mb-1">En vedette</p>
                <h2 class="titre-bloc mb-0">La boutique</h2>
            </div>
            <a href="boutique.php" class="btn-sombre petit">Toute la boutique →</a>
        </div>
        <div class="d-flex gap-4 flex-wrap justify-content-center">
            <a href="boutique.php" class="text-decoration-none"><div class="booster petit-booster"><span class="marque">TCG L2</span><span class="nom-booster">Classique</span><span class="detail">100 octets</span></div></a>
            <a href="boutique.php" class="text-decoration-none"><div class="booster petit-booster violet"><span class="marque">TCG L2</span><span class="nom-booster">À thème</span><span class="detail">250 octets</span></div></a>
            <a href="boutique.php" class="text-decoration-none"><div class="booster petit-booster or"><span class="marque">TCG L2</span><span class="nom-booster">Prestige</span><span class="detail">1 000 octets</span></div></a>
        </div>
    </div>
<?php endif; ?>

<?php if (est_connecte()): ?>
<div class="bloc">
    <p class="sur-titre">En direct</p>
    <h2 class="titre-bloc mb-3">Les beaux tirages</h2>
    <?php if (count($beaux_tirages) === 0): ?>
        <p class="petit-label mb-0">Personne n'a encore tiré de carte rare. Et si c'était toi ?</p>
    <?php endif; ?>
    <?php foreach ($beaux_tirages as $tirage): ?>
        <div class="ligne">
            <img src="images/cartes/<?= e($tirage['image']) ?>" alt="">
            <div class="flex-grow-1">
                <?= badge_rarete($tirage['rarete']) ?>
                <div class="fw-bold"><a href="carte.php?id=<?= $tirage['id'] ?>" class="text-reset text-decoration-none"><?= e($tirage['nom']) ?></a></div>
                <div class="petit-label"><?= e($tirage['pseudo']) ?> · <?= il_y_a($tirage['date_tirage']) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
