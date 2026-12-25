<?php
// Connexion d'un utilisateur. Le pseudo est retenu dans un cookie si on coche la case.
require_once 'includes/fonctions.php';

if (est_connecte()) {
    rediriger('index.php');
}

$erreur = '';
// Pseudo pré-rempli grâce au cookie "dernier_pseudo"
$pseudo = $_COOKIE['dernier_pseudo'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pseudo = trim($_POST['pseudo'] ?? '');
    $mdp = $_POST['mot_de_passe'] ?? '';

    $req = mysqli_prepare($db, 'SELECT * FROM users WHERE pseudo = ?');
    mysqli_stmt_bind_param($req, 's', $pseudo);
    mysqli_stmt_execute($req);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

    if ($user && $user['role'] !== 'reserve' && password_verify($mdp, $user['mot_de_passe'])) {
        // Nouvel identifiant de session (évite le vol de session)
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['pseudo'] = $user['pseudo'];
        $_SESSION['role'] = $user['role'];

        // Cookie "se souvenir de mon pseudo"
        if (isset($_POST['retenir'])) {
            setcookie('dernier_pseudo', $user['pseudo'], time() + 30 * 24 * 3600, '/');
        } else {
            setcookie('dernier_pseudo', '', time() - 3600, '/');
        }

        message_flash('Bonjour ' . $user['pseudo'] . ' !');
        rediriger('index.php');
    } else {
        $erreur = 'Pseudo ou mot de passe incorrect.';
    }
}

$titre = 'Connexion';
require 'includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <h1>Connexion</h1>

        <?php if ($erreur !== ''): ?>
            <div class="alert alert-danger"><?= e($erreur) ?></div>
        <?php endif; ?>

        <form method="post" class="card card-body">
            <div class="mb-3">
                <label class="form-label" for="pseudo">Pseudo</label>
                <input class="form-control" type="text" id="pseudo" name="pseudo" required value="<?= e($pseudo) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="mot_de_passe">Mot de passe</label>
                <input class="form-control" type="password" id="mot_de_passe" name="mot_de_passe" required>
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="retenir" name="retenir" <?= isset($_COOKIE['dernier_pseudo']) ? 'checked' : '' ?>>
                <label class="form-check-label" for="retenir">Se souvenir de mon pseudo</label>
            </div>
            <button class="btn btn-primary" type="submit">Se connecter</button>
        </form>
        <p class="mt-3">Pas encore de compte ? <a href="inscription.php">S'inscrire</a></p>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
