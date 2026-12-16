<?php
// Page "Mon compte" : informations et suppression du compte.
require_once 'includes/fonctions.php';
require_once 'includes/mail.php';

connexion_obligatoire();

$erreur = '';

$req = mysqli_prepare($db, 'SELECT * FROM users WHERE id = ?');
mysqli_stmt_bind_param($req, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($req);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

if (!$user) {
    // Le compte a été supprimé entre temps (par un admin par exemple)
    rediriger('deconnexion.php');
}

// Suppression du compte
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'supprimer') {
    $mdp = $_POST['mot_de_passe'] ?? '';

    if (!password_verify($mdp, $user['mot_de_passe'])) {
        $erreur = 'Mot de passe incorrect, le compte n\'a pas été supprimé.';
    } else {
        // La collection est supprimée automatiquement (ON DELETE CASCADE)
        $req = mysqli_prepare($db, 'DELETE FROM users WHERE id = ?');
        mysqli_stmt_bind_param($req, 'i', $user['id']);
        mysqli_stmt_execute($req);

        envoyer_mail($user['email'], 'Compte supprimé', "Bonjour {$user['pseudo']},\n\nVotre compte sur " . NOM_SITE . " a bien été supprimé.\n\nAu revoir !");

        $_SESSION = [];
        session_destroy();
        session_start();
        message_flash('Votre compte a été supprimé.', 'info');
        rediriger('index.php');
    }
}

// Quelques statistiques
$req = mysqli_prepare($db, 'SELECT COUNT(*) AS differentes, COALESCE(SUM(quantite), 0) AS total FROM collection WHERE user_id = ?');
mysqli_stmt_bind_param($req, 'i', $user['id']);
mysqli_stmt_execute($req);
$stats = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

$titre = 'Mon compte';
require 'includes/header.php';
?>

<h1>Mon compte</h1>

<div class="row g-4">
    <div class="col-md-6">
        <div class="card card-body">
            <p><strong>Pseudo :</strong> <?= e($user['pseudo']) ?></p>
            <p><strong>Email :</strong> <?= e($user['email']) ?></p>
            <p><strong>Rôle :</strong> <?= $user['role'] === 'admin' ? 'Administrateur' : 'Joueur' ?></p>
            <p><strong>Inscrit le :</strong> <?= date('d/m/Y', strtotime($user['date_inscription'])) ?></p>
            <p class="mb-0"><strong>Collection :</strong> <?= $stats['differentes'] ?> cartes différentes, <?= $stats['total'] ?> au total</p>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card card-body border-danger">
            <h2 class="h5 text-danger">Supprimer mon compte</h2>
            <p>Cette action est définitive : votre compte et votre collection seront effacés.</p>
            <?php if ($erreur !== ''): ?>
                <div class="alert alert-danger"><?= e($erreur) ?></div>
            <?php endif; ?>
            <form method="post">
                <input type="hidden" name="action" value="supprimer">
                <div class="mb-3">
                    <label class="form-label" for="mot_de_passe">Confirmez avec votre mot de passe</label>
                    <input class="form-control" type="password" id="mot_de_passe" name="mot_de_passe" required>
                </div>
                <button class="btn btn-danger" type="submit">Supprimer définitivement mon compte</button>
            </form>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
