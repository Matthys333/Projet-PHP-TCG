<?php
// Affiche les cartes qu'on vient d'obtenir dans un booster.
// Il faut que la variable $cartes_obtenues existe avant d'inclure ce fichier.
if (isset($cartes_obtenues) && count($cartes_obtenues) > 0):
?>
<div class="bloc text-center">
    <?php if (isset($nb_ouverts) && $nb_ouverts > 1): ?>
        <p class="sur-titre"><?= $nb_ouverts ?> boosters ouverts</p>
    <?php else: ?>
        <p class="sur-titre">Booster ouvert</p>
    <?php endif; ?>
    <h2 class="titre-bloc mb-4">Tu as obtenu <?= count($cartes_obtenues) ?> cartes</h2>
    <div class="grille-cartes" style="max-width: 1000px; margin: 0 auto;">
        <?php foreach ($cartes_obtenues as $carte): ?>
            <div class="tcg-carte apparition brille-<?= e(strtolower($carte['rarete'])) ?>">
                <a href="carte.php?id=<?= $carte['id'] ?>">
                    <img src="images/cartes/<?= e($carte['image']) ?>" alt="<?= e($carte['nom']) ?>">
                </a>
                <div class="infos">
                    <div class="nom"><?= e($carte['nom']) ?></div>
                    <?= badge_rarete($carte['rarete']) ?>
                    <?php if (!empty($carte['pity'])): ?>
                        <div class="petit-label mt-1">🍀 Anti-malchance</div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
