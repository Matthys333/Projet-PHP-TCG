<?php
// Le classement : chaque carte DIFFÉRENTE rapporte des points selon sa rareté (les doublons ne comptent pas).
require_once 'includes/fonctions.php';

$classement = classement_joueurs($db);

// Tri par nombre de cartes si demandé
$tri = $_GET['tri'] ?? 'points';
if ($tri === 'cartes') {
    usort($classement, function ($a, $b) {
        if ($a['nb_cartes'] == $b['nb_cartes']) {
            return $b['points'] - $a['points'];
        }
        return $b['nb_cartes'] - $a['nb_cartes'];
    });
} else {
    $tri = 'points';
}

// Ma place et le joueur juste devant moi
$ma_place = 0;
$moi = null;
$devant = null;
if (est_connecte()) {
    foreach ($classement as $position => $joueur) {
        if ((int) $joueur['id'] === (int) $_SESSION['user_id']) {
            $ma_place = $position + 1;
            $moi = $joueur;
            if ($position > 0) {
                $devant = $classement[$position - 1];
            }
        }
    }
}
$nb_joueurs = count($classement);
$top = array_slice($classement, 0, 100);

$titre = 'Classement';
require 'includes/header.php';
?>

<div class="text-center">
    <?= grand_titre('Le', 'classement') ?>
    <p class="intro mx-auto">Les plus belles collections du jeu. Chaque carte différente rapporte des points selon sa rareté ; les doublons ne comptent pas.</p>
    <nav class="onglets">
        <a href="classement.php" class="<?= $tri === 'points' ? 'actif' : '' ?>">✦ Points</a>
        <a href="classement.php?tri=cartes" class="<?= $tri === 'cartes' ? 'actif' : '' ?>">▤ Cartes</a>
    </nav>
</div>

<?php if ($moi !== null): ?>
    <div class="bloc">
        <div class="row g-4 align-items-center">
            <div class="col-md-4">
                <p class="sur-titre">Ma place
                    <?php if ($nb_joueurs > 1 && $ma_place <= max(1, ceil($nb_joueurs * 0.1))): ?>
                        <span class="tag-rarete r-legendarius ms-1">Top 10 %</span>
                    <?php endif; ?>
                </p>
                <div class="gros-chiffre"><?= $ma_place ?><sup>e</sup></div>
                <div class="petit-label">sur <?= nombre($nb_joueurs) ?> collectionneurs</div>
            </div>
            <div class="col-md-4">
                <p class="sur-titre">Mon score</p>
                <div class="gros-chiffre"><?= nombre($moi['points']) ?> <span class="petit-label">pts</span></div>
                <div class="petit-label"><?= $moi['nb_cartes'] ?> cartes · <?= $moi['nb_tres_rares'] ?> très rares</div>
            </div>
            <div class="col-md-4">
                <?php if ($devant !== null): ?>
                    <?php $ecart = ($tri === 'points') ? $devant['points'] - $moi['points'] + 1 : $devant['nb_cartes'] - $moi['nb_cartes'] + 1; ?>
                    <p class="mb-0">Plus que <strong><?= nombre($ecart) ?> <?= $tri === 'points' ? 'points' : 'cartes' ?></strong> pour dépasser <strong><?= e($devant['pseudo']) ?></strong> (<?= $ma_place - 1 ?>e).</p>
                <?php else: ?>
                    <p class="mb-0 texte-or fw-bold">Tu es premier ! 👑</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="bloc">
    <p class="sur-titre">Chaque carte différente rapporte</p>
    <div class="d-flex flex-wrap gap-3">
        <?php foreach (points_rarete() as $rarete => $points): ?>
            <div class="text-center">
                <?= badge_rarete($rarete) ?>
                <div class="fw-bold mt-1"><?= $points ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="bloc">
    <h2 class="titre-bloc mb-3">Le top 100</h2>
    <?php foreach ($top as $position => $joueur): ?>
        <?php
        $classe = '';
        if ($position < 3) {
            $classe = 'podium-' . ($position + 1);
        }
        if (est_connecte() && (int) $joueur['id'] === (int) $_SESSION['user_id']) {
            $classe .= ' moi';
        }
        ?>
        <div class="ligne <?= $classe ?>">
            <div class="rang"><?= $position + 1 ?></div>
            <div class="avatar"><?= e(strtoupper(substr($joueur['pseudo'], 0, 1))) ?></div>
            <div class="flex-grow-1">
                <div class="fw-bold"><?= e($joueur['pseudo']) ?></div>
                <div class="petit-label"><?= $joueur['nb_cartes'] ?> cartes · <?= $joueur['nb_tres_rares'] ?> très rares</div>
            </div>
            <div class="text-end">
                <div class="fw-bold"><?= nombre($tri === 'points' ? $joueur['points'] : $joueur['nb_cartes']) ?></div>
                <div class="petit-label"><?= $tri === 'points' ? 'pts' : 'cartes' ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require 'includes/footer.php'; ?>
