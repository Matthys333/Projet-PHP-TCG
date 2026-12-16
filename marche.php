<?php
// Le marché : les joueurs vendent leurs cartes à prix fixe et en achètent avec leurs Octets.
require_once 'includes/fonctions.php';

connexion_obligatoire();

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'vendre') {
        // Mettre une carte en vente : elle quitte la collection tout de suite
        $carte_id = (int) ($_POST['carte_id'] ?? 0);
        $prix = (int) ($_POST['prix'] ?? 0);

        if ($prix < 1 || $prix > 100000) {
            message_flash('Le prix doit être entre 1 et 100 000 Octets.', 'danger');
            rediriger('marche.php?onglet=vendre');
        }
        if (retirer_carte($db, $user_id, $carte_id)) {
            $req = mysqli_prepare($db, 'INSERT INTO ventes (vendeur_id, carte_id, prix) VALUES (?, ?, ?)');
            mysqli_stmt_bind_param($req, 'iii', $user_id, $carte_id, $prix);
            mysqli_stmt_execute($req);
            message_flash('Ta carte est en vente.');
            rediriger('marche.php?onglet=mes_ventes');
        }
        message_flash('Tu ne possèdes pas cette carte.', 'danger');
        rediriger('marche.php?onglet=vendre');
    }

    if ($action === 'acheter') {
        $vente_id = (int) ($_POST['vente_id'] ?? 0);

        // Transaction : soit tout se fait (paiement + carte), soit rien
        mysqli_begin_transaction($db);
        $req = mysqli_prepare($db, 'SELECT ventes.*, cartes.nom FROM ventes
            INNER JOIN cartes ON cartes.id = ventes.carte_id
            WHERE ventes.id = ? FOR UPDATE');
        mysqli_stmt_bind_param($req, 'i', $vente_id);
        mysqli_stmt_execute($req);
        $vente = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

        if (!$vente) {
            mysqli_rollback($db);
            message_flash('Cette carte a déjà été vendue.', 'warning');
        } elseif ((int) $vente['vendeur_id'] === (int) $user_id) {
            mysqli_rollback($db);
            message_flash('Tu ne peux pas acheter ta propre carte.', 'warning');
        } elseif (!payer($db, $user_id, $vente['prix'])) {
            mysqli_rollback($db);
            message_flash('Tu n\'as pas assez d\'Octets.', 'danger');
        } else {
            gagner($db, $vente['vendeur_id'], $vente['prix']);
            ajouter_carte($db, $user_id, $vente['carte_id']);
            $req = mysqli_prepare($db, 'DELETE FROM ventes WHERE id = ?');
            mysqli_stmt_bind_param($req, 'i', $vente_id);
            mysqli_stmt_execute($req);
            mysqli_commit($db);
            message_flash('Tu as acheté « ' . $vente['nom'] . ' » pour ' . nombre($vente['prix']) . ' Octets.');
        }
        rediriger('marche.php');
    }

    if ($action === 'retirer') {
        // Retirer sa propre vente : la carte revient dans la collection
        $vente_id = (int) ($_POST['vente_id'] ?? 0);
        $req = mysqli_prepare($db, 'SELECT * FROM ventes WHERE id = ? AND vendeur_id = ?');
        mysqli_stmt_bind_param($req, 'ii', $vente_id, $user_id);
        mysqli_stmt_execute($req);
        $vente = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

        if ($vente) {
            $req = mysqli_prepare($db, 'DELETE FROM ventes WHERE id = ? AND vendeur_id = ?');
            mysqli_stmt_bind_param($req, 'ii', $vente_id, $user_id);
            mysqli_stmt_execute($req);
            if (mysqli_stmt_affected_rows($req) === 1) {
                ajouter_carte($db, $user_id, $vente['carte_id']);
                message_flash('Vente retirée, la carte est revenue dans ta collection.');
            }
        }
        rediriger('marche.php?onglet=mes_ventes');
    }
}

// ---------- Affichage ----------
$onglet = $_GET['onglet'] ?? 'a_vendre';
if (!in_array($onglet, ['a_vendre', 'mes_ventes', 'vendre'], true)) {
    $onglet = 'a_vendre';
}
$tri = $_GET['tri'] ?? 'recentes';
$recherche = trim($_GET['recherche'] ?? '');
$rarete = $_GET['rarete'] ?? '';
if (!in_array($rarete, liste_raretes(), true)) {
    $rarete = '';
}

// Les tris possibles (le texte SQL vient de ce tableau, jamais de l'utilisateur)
$tris = [
    'recentes' => ['Récentes', 'ventes.date_vente DESC'],
    'moins_cheres' => ['Les moins chères', 'ventes.prix ASC'],
    'plus_cheres' => ['Les plus chères', 'ventes.prix DESC'],
    'plus_rares' => ['Les plus rares', "FIELD(cartes.rarete, 'Arcanus', 'Mythicus', 'Legendarius', 'Eximius', 'Rarus', 'Insolitus', 'Vulgaris')"],
];
if (!isset($tris[$tri])) {
    $tri = 'recentes';
}

$ventes = [];
$mes_cartes = [];

if ($onglet === 'a_vendre' || $onglet === 'mes_ventes') {
    $sql = 'SELECT ventes.*, cartes.nom, cartes.image, cartes.rarete, users.pseudo
        FROM ventes
        INNER JOIN cartes ON cartes.id = ventes.carte_id
        INNER JOIN users ON users.id = ventes.vendeur_id
        WHERE ';
    if ($onglet === 'mes_ventes') {
        $sql .= 'ventes.vendeur_id = ?';
    } else {
        $sql .= 'ventes.vendeur_id <> ?';
    }
    $types = 'i';
    $valeurs = [$user_id];
    if ($recherche !== '') {
        $sql .= ' AND cartes.nom LIKE ?';
        $types .= 's';
        $valeurs[] = '%' . $recherche . '%';
    }
    if ($rarete !== '') {
        $sql .= ' AND cartes.rarete = ?';
        $types .= 's';
        $valeurs[] = $rarete;
    }
    $sql .= ' ORDER BY ' . $tris[$tri][1];
    $req = mysqli_prepare($db, $sql);
    mysqli_stmt_bind_param($req, $types, ...$valeurs);
    mysqli_stmt_execute($req);
    $ventes = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);
} else {
    // Onglet "vendre" : mes cartes
    $req = mysqli_prepare($db, 'SELECT cartes.*, collection.quantite FROM collection
        INNER JOIN cartes ON cartes.id = collection.carte_id
        WHERE collection.user_id = ? ORDER BY collection.quantite DESC, cartes.nom');
    mysqli_stmt_bind_param($req, 'i', $user_id);
    mysqli_stmt_execute($req);
    $mes_cartes = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);
}

$solde = mes_octets($db);

// Lien qui garde les filtres actuels en changeant un seul paramètre
function lien_marche($changements)
{
    $parametres = array_merge($_GET, $changements);
    foreach ($parametres as $cle => $valeur) {
        if ($valeur === '' || $valeur === null) {
            unset($parametres[$cle]);
        }
    }
    return 'marche.php?' . http_build_query($parametres);
}

$titre = 'Marché';
require 'includes/header.php';
?>

<?= grand_titre('Le', 'marché') ?>
<p class="intro">Achète les cartes qui te manquent et vends tes doublons à prix fixe. L'argent de la vente arrive tout de suite chez le vendeur.</p>

<a href="marche.php?onglet=vendre" class="btn-blanc mb-4">🏷 Vendre une carte</a>

<div>
    <nav class="onglets">
        <a href="marche.php" class="<?= $onglet === 'a_vendre' ? 'actif' : '' ?>">À vendre</a>
        <a href="marche.php?onglet=mes_ventes" class="<?= $onglet === 'mes_ventes' ? 'actif' : '' ?>">Mes ventes</a>
        <a href="marche.php?onglet=vendre" class="<?= $onglet === 'vendre' ? 'actif' : '' ?>">Vendre</a>
    </nav>
</div>

<?php if ($onglet !== 'vendre'): ?>

    <nav class="onglets">
        <?php foreach ($tris as $cle => $infos): ?>
            <a href="<?= e(lien_marche(['tri' => $cle])) ?>" class="<?= $tri === $cle ? 'actif' : '' ?>"><?= $infos[0] ?></a>
        <?php endforeach; ?>
    </nav>

    <form method="get" class="mb-3">
        <input type="hidden" name="onglet" value="<?= e($onglet) ?>">
        <input type="hidden" name="tri" value="<?= e($tri) ?>">
        <?php if ($rarete !== ''): ?><input type="hidden" name="rarete" value="<?= e($rarete) ?>"><?php endif; ?>
        <input type="search" name="recherche" class="recherche" placeholder="Une carte…" value="<?= e($recherche) ?>">
    </form>

    <div class="puces">
        <a href="<?= e(lien_marche(['rarete' => ''])) ?>" class="<?= $rarete === '' ? 'actif' : '' ?>">Toutes</a>
        <?php foreach (liste_raretes() as $r): ?>
            <a href="<?= e(lien_marche(['rarete' => $r])) ?>" class="<?= $rarete === $r ? 'actif' : '' ?>"><?= $r ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (count($ventes) === 0): ?>
        <div class="bloc bloc-vide">
            <strong><?= $onglet === 'mes_ventes' ? 'Aucune vente en cours' : 'Rien à vendre' ?></strong>
            <?= $onglet === 'mes_ventes' ? 'Mets une carte en vente depuis l\'onglet « Vendre ».' : 'Aucune carte ne correspond pour le moment.' ?>
        </div>
    <?php endif; ?>

    <div class="grille-cartes">
        <?php foreach ($ventes as $vente): ?>
            <div class="tcg-carte brille-<?= e(strtolower($vente['rarete'])) ?>">
                <a href="carte.php?id=<?= $vente['carte_id'] ?>"><img src="images/cartes/<?= e($vente['image']) ?>" alt="<?= e($vente['nom']) ?>" loading="lazy"></a>
                <div class="infos">
                    <div class="nom"><?= e($vente['nom']) ?></div>
                    <?= badge_rarete($vente['rarete']) ?>
                    <div class="petit-label mt-1">par <?= e($vente['pseudo']) ?> · <?= il_y_a($vente['date_vente']) ?></div>
                </div>
                <div class="actions">
                    <form method="post">
                        <input type="hidden" name="vente_id" value="<?= $vente['id'] ?>">
                        <?php if ($onglet === 'mes_ventes'): ?>
                            <input type="hidden" name="action" value="retirer">
                            <div class="prix mb-2"><span class="piece"></span><?= nombre($vente['prix']) ?></div>
                            <button class="btn-rouge petit" type="submit">Retirer</button>
                        <?php else: ?>
                            <input type="hidden" name="action" value="acheter">
                            <button class="btn-bleu petit" type="submit" <?= $solde < $vente['prix'] ? 'disabled' : '' ?>><span class="piece"></span> <?= nombre($vente['prix']) ?></button>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>

    <p class="petit-label">Choisis une carte de ta collection et fixe son prix. Conseil : vends plutôt tes doublons (x2 et plus).</p>
    <?php if (count($mes_cartes) === 0): ?>
        <div class="bloc bloc-vide"><strong>Ta collection est vide</strong>Ouvre des boosters pour avoir des cartes à vendre.</div>
    <?php endif; ?>
    <div class="grille-cartes">
        <?php foreach ($mes_cartes as $carte): ?>
            <div class="tcg-carte brille-<?= e(strtolower($carte['rarete'])) ?>">
                <span class="quantite">x<?= $carte['quantite'] ?></span>
                <img src="images/cartes/<?= e($carte['image']) ?>" alt="<?= e($carte['nom']) ?>" loading="lazy">
                <div class="infos">
                    <div class="nom"><?= e($carte['nom']) ?></div>
                    <?= badge_rarete($carte['rarete']) ?>
                </div>
                <div class="actions">
                    <form method="post" class="d-flex gap-1">
                        <input type="hidden" name="action" value="vendre">
                        <input type="hidden" name="carte_id" value="<?= $carte['id'] ?>">
                        <input type="number" name="prix" class="form-control form-control-sm" min="1" max="100000" required
                               value="<?= valeur_recyclage($carte['rarete']) * 3 ?>" title="Prix en Octets">
                        <button class="btn-blanc petit" type="submit" style="width: auto;">Vendre</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php endif; ?>

<?php require 'includes/footer.php'; ?>
