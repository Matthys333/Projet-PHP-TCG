<?php
// Memory game : retrouver les paires avec les cartes que le joueur possède en au moins 2 exemplaires.
// Chaque partie gagnée rapporte MEMORY_GAIN_PAR_PARTIE Octets,
// dans la limite de MEMORY_QUOTA Octets toutes les MEMORY_HEURES_QUOTA heures.
// Tant que le quota n'est pas atteint, on peut rejouer autant qu'on veut.
require_once 'includes/fonctions.php';
connexion_obligatoire();

$titre = 'Memory';
$user_id = $_SESSION['user_id'];

// Lire le quota du joueur. Si la période de X heures est finie, on repart à zéro.
// Retourne ['gains' => Octets déjà gagnés dans la période, 'secondes' => temps avant la remise à zéro]
function quota_memory($db, $user_id)
{
    $req = mysqli_prepare($db, 'SELECT memory_gains, memory_debut FROM users WHERE id = ? FOR UPDATE');
    mysqli_stmt_bind_param($req, 'i', $user_id);
    mysqli_stmt_execute($req);
    $ligne = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

    $duree = MEMORY_HEURES_QUOTA * 3600;
    if (!$ligne || $ligne['memory_debut'] === null || time() >= strtotime($ligne['memory_debut']) + $duree) {
        return ['gains' => 0, 'secondes' => 0, 'debut' => null];
    }
    return [
        'gains' => (int) $ligne['memory_gains'],
        'secondes' => strtotime($ligne['memory_debut']) + $duree - time(),
        'debut' => $ligne['memory_debut'],
    ];
}

// ---------- Partie gagnée : le JavaScript envoie le formulaire caché ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'victoire') {
    $partie = $_SESSION['memory'] ?? null;
    unset($_SESSION['memory']); // une partie ne peut être validée qu'une seule fois

    // On vérifie qu'une partie a bien été lancée, et qu'elle n'a pas été finie trop vite (triche)
    if ($partie === null || time() - $partie['debut'] < $partie['paires']) {
        message_flash('Partie non valide.', 'danger');
        rediriger('memory.php');
    }

    $gain = 0;
    try {
        // Transaction : deux victoires envoyées en même temps ne peuvent pas dépasser le quota
        mysqli_begin_transaction($db);
        $quota = quota_memory($db, $user_id);
        $gain = min(MEMORY_GAIN_PAR_PARTIE, MEMORY_QUOTA - $quota['gains']);

        if ($gain > 0) {
            $debut = $quota['debut'];
            if ($debut === null) {
                $debut = date('Y-m-d H:i:s'); // première victoire : la période de X heures commence
            }
            $nouveau_total = $quota['gains'] + $gain;
            $req = mysqli_prepare($db, 'UPDATE users SET memory_gains = ?, memory_debut = ? WHERE id = ?');
            mysqli_stmt_bind_param($req, 'isi', $nouveau_total, $debut, $user_id);
            mysqli_stmt_execute($req);
            gagner($db, $user_id, $gain);
        }
        mysqli_commit($db);
    } catch (mysqli_sql_exception $erreur) {
        mysqli_rollback($db);
        $gain = 0;
    }

    $coups = (int) ($_POST['coups'] ?? 0);
    if ($gain > 0) {
        message_flash('Bravo, toutes les paires trouvées en ' . $coups . ' coups ! +' . $gain . ' Octets.', 'success');
    } else {
        message_flash('Bravo ! Mais tu as déjà atteint ton quota d\'Octets pour le moment.', 'warning');
    }
    rediriger('memory.php');
}

// ---------- Préparer l'affichage ----------
mysqli_begin_transaction($db);
$quota = quota_memory($db, $user_id);
mysqli_commit($db);
$quota_atteint = $quota['gains'] >= MEMORY_QUOTA;

// Les cartes que le joueur a en au moins 2 exemplaires (on en prend quelques-unes au hasard)
$nb_max = MEMORY_PAIRES_MAX;
$req = mysqli_prepare($db, 'SELECT cartes.id, cartes.nom, cartes.image, cartes.rarete FROM collection
    INNER JOIN cartes ON cartes.id = collection.carte_id
    WHERE collection.user_id = ? AND collection.quantite >= 2
    ORDER BY RAND() LIMIT ?');
mysqli_stmt_bind_param($req, 'ii', $user_id, $nb_max);
mysqli_stmt_execute($req);
$cartes = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);

// Le plateau : chaque carte deux fois, puis on mélange
$plateau = [];
if (!$quota_atteint && count($cartes) >= 2) {
    foreach ($cartes as $carte) {
        $plateau[] = $carte;
        $plateau[] = $carte;
    }
    shuffle($plateau);
    // On retient dans la session qu'une partie a commencé (pour valider la victoire)
    $_SESSION['memory'] = ['paires' => count($cartes), 'debut' => time()];
}

require 'includes/header.php';
?>

<p class="sur-titre">Mini-jeu</p>
<?= grand_titre('Memory', 'game') ?>
<p class="intro">Retrouve les paires avec tes cartes en double. Chaque partie gagnée rapporte <strong><?= MEMORY_GAIN_PAR_PARTIE ?> Octets</strong>, jusqu'à <?= MEMORY_QUOTA ?> Octets toutes les <?= MEMORY_HEURES_QUOTA ?> h. Avant d'atteindre ce quota, tu peux rejouer autant que tu veux.</p>

<div class="bloc">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <p class="sur-titre mb-1">Ton quota</p>
            <div class="gros-chiffre"><?= $quota['gains'] ?> <span class="petit-label">/ <?= MEMORY_QUOTA ?> Octets gagnés</span></div>
        </div>
        <?php if ($quota['secondes'] > 0): ?>
            <p class="petit-label mb-0">Remise à zéro dans <strong id="compte-a-rebours" data-secondes="<?= $quota['secondes'] ?>"><?= floor($quota['secondes'] / 3600) ?> h <?= floor(($quota['secondes'] % 3600) / 60) ?> min</strong></p>
        <?php endif; ?>
    </div>
    <div class="barre jaune mb-0"><div style="width: <?= round($quota['gains'] * 100 / MEMORY_QUOTA) ?>%"></div></div>
</div>

<?php if ($quota_atteint): ?>
    <div class="bloc bloc-vide text-center">
        <h2 class="titre-bloc">Quota atteint</h2>
        <p class="petit-label mb-0">Tu as gagné tes <?= MEMORY_QUOTA ?> Octets. Reviens quand le compteur sera remis à zéro pour rejouer.</p>
    </div>

<?php elseif (count($cartes) < 2): ?>
    <div class="bloc bloc-vide text-center">
        <h2 class="titre-bloc">Pas assez de doubles</h2>
        <p class="petit-label">Il te faut au moins 2 cartes différentes en 2 exemplaires pour jouer (tu en as <?= count($cartes) ?>).</p>
        <a href="index.php" class="btn-bleu">Ouvrir des boosters</a>
    </div>

<?php else: ?>
    <div class="bloc">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <p class="petit-label mb-0"><?= count($cartes) ?> paires à trouver · Coups : <strong id="coups">0</strong> · Paires : <strong id="paires-trouvees">0</strong> / <?= count($cartes) ?></p>
            <a href="memory.php" class="btn-sombre petit">Nouvelle partie</a>
        </div>

        <div class="plateau-memory">
            <?php foreach ($plateau as $carte): ?>
                <button type="button" class="tuile" data-carte="<?= $carte['id'] ?>">
                    <span class="face dos">?</span>
                    <span class="face recto brille-<?= e(strtolower($carte['rarete'])) ?>">
                        <img src="images/cartes/<?= e($carte['image']) ?>" alt="<?= e($carte['nom']) ?>">
                    </span>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Formulaire caché envoyé automatiquement quand toutes les paires sont trouvées -->
    <form method="post" id="form-victoire">
        <input type="hidden" name="action" value="victoire">
        <input type="hidden" name="coups" id="champ-coups" value="0">
    </form>

    <script>
        // Le jeu en JavaScript simple (sans bibliothèque)
        var tuiles = document.querySelectorAll('.tuile');
        var premiere = null;      // première carte retournée
        var bloque = false;       // pendant qu'on retourne deux cartes ratées
        var coups = 0;
        var trouvees = 0;
        var totalPaires = tuiles.length / 2;

        tuiles.forEach(function (tuile) {
            tuile.addEventListener('click', function () {
                if (bloque || tuile.classList.contains('retournee')) {
                    return;
                }
                tuile.classList.add('retournee');

                if (premiere === null) {
                    premiere = tuile;
                    return;
                }

                // Deuxième carte : on compare
                coups = coups + 1;
                document.getElementById('coups').textContent = coups;

                if (premiere.dataset.carte === tuile.dataset.carte) {
                    premiere.classList.add('trouvee');
                    tuile.classList.add('trouvee');
                    premiere = null;
                    trouvees = trouvees + 1;
                    document.getElementById('paires-trouvees').textContent = trouvees;

                    if (trouvees === totalPaires) {
                        document.getElementById('champ-coups').value = coups;
                        setTimeout(function () {
                            document.getElementById('form-victoire').submit();
                        }, 800);
                    }
                } else {
                    var autre = premiere;
                    premiere = null;
                    bloque = true;
                    setTimeout(function () {
                        autre.classList.remove('retournee');
                        tuile.classList.remove('retournee');
                        bloque = false;
                    }, 900);
                }
            });
        });
    </script>
<?php endif; ?>

<script>
    // Compte à rebours avant la remise à zéro du quota
    var compteur = document.getElementById('compte-a-rebours');
    if (compteur) {
        var secondes = parseInt(compteur.dataset.secondes, 10);
        setInterval(function () {
            secondes = secondes - 1;
            if (secondes <= 0) {
                window.location.reload();
                return;
            }
            compteur.textContent = Math.floor(secondes / 3600) + ' h ' + Math.floor((secondes % 3600) / 60) + ' min ' + (secondes % 60) + ' s';
        }, 1000);
    }
</script>

<?php require 'includes/footer.php'; ?>
