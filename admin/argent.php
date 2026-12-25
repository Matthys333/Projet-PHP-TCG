<?php
// Gestion de l'argent (les Octets) des participants.
// Tous les comptes sont concernés, les admins aussi : ils jouent comme les autres.
require_once '../includes/fonctions.php';
admin_obligatoire();

$erreur = '';
$solde_max = 2000000000; // la colonne octets est un INT : on reste en dessous de sa limite

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $operation = $_POST['operation'] ?? '';
    $montant = filter_var($_POST['montant'] ?? '', FILTER_VALIDATE_INT);

    if ($montant === false || $montant < 0 || $montant > $solde_max) {
        $erreur = 'Le montant doit être un nombre entier entre 0 et ' . nombre($solde_max) . '.';
    } elseif ($operation === 'tout_le_monde') {
        // Ajouter le même montant à tous les participants
        $req = mysqli_prepare($db, "UPDATE users SET octets = LEAST(octets + ?, ?) WHERE role <> 'reserve'");
        mysqli_stmt_bind_param($req, 'ii', $montant, $solde_max);
        mysqli_stmt_execute($req);
        message_flash('+' . nombre($montant) . ' Octets donnés à tous les participants.');
        rediriger('argent.php');
    } else {
        $id = (int) ($_POST['id'] ?? 0);
        $req = mysqli_prepare($db, 'SELECT pseudo FROM users WHERE id = ?');
        mysqli_stmt_bind_param($req, 'i', $id);
        mysqli_stmt_execute($req);
        $joueur = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

        if (!$joueur) {
            $erreur = 'Ce participant n\'existe pas.';
        } elseif ($operation === 'ajouter') {
            $req = mysqli_prepare($db, 'UPDATE users SET octets = LEAST(octets + ?, ?) WHERE id = ?');
            mysqli_stmt_bind_param($req, 'iii', $montant, $solde_max, $id);
            mysqli_stmt_execute($req);
            message_flash('+' . nombre($montant) . ' Octets pour ' . $joueur['pseudo'] . '.');
            rediriger('argent.php');
        } elseif ($operation === 'retirer') {
            // Le solde ne descend jamais sous 0
            $req = mysqli_prepare($db, 'UPDATE users SET octets = GREATEST(octets - ?, 0) WHERE id = ?');
            mysqli_stmt_bind_param($req, 'ii', $montant, $id);
            mysqli_stmt_execute($req);
            message_flash('-' . nombre($montant) . ' Octets pour ' . $joueur['pseudo'] . '.');
            rediriger('argent.php');
        } elseif ($operation === 'definir') {
            $req = mysqli_prepare($db, 'UPDATE users SET octets = ? WHERE id = ?');
            mysqli_stmt_bind_param($req, 'ii', $montant, $id);
            mysqli_stmt_execute($req);
            message_flash('Le solde de ' . $joueur['pseudo'] . ' est maintenant de ' . nombre($montant) . ' Octets.');
            rediriger('argent.php');
        } else {
            $erreur = 'Opération inconnue.';
        }
    }
}

// Recherche d'un participant par pseudo
$recherche = trim($_GET['recherche'] ?? '');
// La Réserve est affichée aussi, mais elle ne compte pas parmi les participants (total, don à tout le monde)
$sql = 'SELECT id, pseudo, role, octets FROM users';
if ($recherche !== '') {
    $sql .= ' WHERE pseudo LIKE ?';
}
$sql .= ' ORDER BY octets DESC, pseudo';
$req = mysqli_prepare($db, $sql);
if ($recherche !== '') {
    $motif = '%' . $recherche . '%';
    mysqli_stmt_bind_param($req, 's', $motif);
}
mysqli_stmt_execute($req);
$joueurs = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);

$stats = mysqli_fetch_assoc(mysqli_query($db, "SELECT COUNT(*) AS nb, COALESCE(SUM(octets), 0) AS total FROM users WHERE role <> 'reserve'"));

$titre = 'Gestion de l\'argent';
$racine = '../';
require '../includes/header.php';
?>

<h1>Gestion de l'argent</h1>
<?php require '../includes/admin_onglets.php'; ?>

<?php if ($erreur !== ''): ?>
    <div class="alert alert-danger mt-3"><?= e($erreur) ?></div>
<?php endif; ?>

<p class="mt-3">
    <strong><?= nombre($stats['total']) ?></strong> Octets en circulation chez
    <strong><?= $stats['nb'] ?></strong> participants (admins compris).
</p>

<h2 class="h5 mt-4">Donner des Octets à tout le monde</h2>
<form method="post" class="row g-2 mb-4" onsubmit="return confirm('Donner ce montant à tous les participants ?');">
    <input type="hidden" name="operation" value="tout_le_monde">
    <div class="col-md-3">
        <input class="form-control" type="number" name="montant" min="0" max="<?= $solde_max ?>" step="1" placeholder="Montant" required>
    </div>
    <div class="col-md-3 d-grid">
        <button class="btn btn-success" type="submit">+ Donner à tous</button>
    </div>
</form>

<h2 class="h5">Solde de chaque participant</h2>
<form method="get" class="row g-2 mb-3">
    <div class="col-md-4">
        <input class="form-control" type="text" name="recherche" value="<?= e($recherche) ?>" placeholder="Chercher un pseudo">
    </div>
    <div class="col-md-2 d-grid"><button class="btn btn-outline-primary" type="submit">Chercher</button></div>
</form>

<?php if (count($joueurs) === 0): ?>
    <p class="text-body-secondary">Aucun participant trouvé.</p>
<?php else: ?>
<div class="table-responsive">
<table class="table table-striped align-middle">
    <thead>
        <tr><th>Pseudo</th><th>Rôle</th><th class="text-end">Solde</th><th>Modifier le solde</th></tr>
    </thead>
    <tbody>
    <?php foreach ($joueurs as $j): ?>
        <tr>
            <td>
                <?= e($j['pseudo']) ?>
                <?php if ((int) $j['id'] === (int) $_SESSION['user_id']): ?>
                    <span class="badge text-bg-secondary">vous</span>
                <?php endif; ?>
            </td>
            <td>
                <?php if ($j['role'] === 'admin'): ?>
                    <span class="badge text-bg-warning">Admin</span>
                <?php elseif ($j['role'] === 'reserve'): ?>
                    <span class="badge text-bg-info">Réserve</span>
                <?php else: ?>
                    Joueur
                <?php endif; ?>
            </td>
            <td class="text-end"><strong><?= nombre($j['octets']) ?></strong> Octets</td>
            <td>
                <form method="post" class="d-flex flex-wrap gap-2">
                    <input type="hidden" name="id" value="<?= $j['id'] ?>">
                    <input class="form-control form-control-sm" style="width: 120px;" type="number" name="montant"
                           min="0" max="<?= $solde_max ?>" step="1" placeholder="Montant" required>
                    <button class="btn btn-sm btn-outline-success" type="submit" name="operation" value="ajouter">+ Ajouter</button>
                    <button class="btn btn-sm btn-outline-danger" type="submit" name="operation" value="retirer">− Retirer</button>
                    <button class="btn btn-sm btn-outline-primary" type="submit" name="operation" value="definir">= Définir</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
