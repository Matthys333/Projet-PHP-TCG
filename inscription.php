<?php
// Création d'un compte utilisateur + envoi d'un mail de bienvenue (SMTP).
require_once 'includes/fonctions.php';
require_once 'includes/mail.php';

if (est_connecte()) {
    rediriger('index.php');
}

$erreurs = [];
$pseudo = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pseudo = trim($_POST['pseudo'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mdp = $_POST['mot_de_passe'] ?? '';
    $mdp2 = $_POST['mot_de_passe2'] ?? '';

    // Vérifications
    if (!preg_match('/^[a-zA-Z0-9_-]{3,50}$/', $pseudo)) {
        $erreurs[] = 'Le pseudo doit faire 3 à 50 caractères (lettres, chiffres, _ et -).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreurs[] = 'L\'adresse email n\'est pas valide.';
    }
    if (strlen($mdp) < 8) {
        $erreurs[] = 'Le mot de passe doit faire au moins 8 caractères.';
    }
    if ($mdp !== $mdp2) {
        $erreurs[] = 'Les deux mots de passe ne sont pas identiques.';
    }

    // Pseudo ou email déjà utilisé ?
    if (count($erreurs) === 0) {
        $req = mysqli_prepare($db, 'SELECT id FROM users WHERE pseudo = ? OR email = ?');
        mysqli_stmt_bind_param($req, 'ss', $pseudo, $email);
        mysqli_stmt_execute($req);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($req))) {
            $erreurs[] = 'Ce pseudo ou cet email est déjà utilisé.';
        }
    }

    if (count($erreurs) === 0) {
        // Le mot de passe est haché, jamais stocké en clair
        $hash = password_hash($mdp, PASSWORD_DEFAULT);
        $req = mysqli_prepare($db, 'INSERT INTO users (pseudo, email, mot_de_passe) VALUES (?, ?, ?)');
        mysqli_stmt_bind_param($req, 'sss', $pseudo, $email, $hash);
        mysqli_stmt_execute($req);

        // Connexion automatique après l'inscription
        session_regenerate_id(true);
        $_SESSION['user_id'] = mysqli_insert_id($db);
        $_SESSION['pseudo'] = $pseudo;
        $_SESSION['role'] = 'user';

        // Mail automatique de bienvenue
        $message = "Bonjour $pseudo,\n\n"
            . "Bienvenue sur " . NOM_SITE . " !\n"
            . "Votre compte a bien été créé. Ouvrez vite votre premier booster pour commencer votre collection.\n\n"
            . "À bientôt !";
        if (envoyer_mail($email, 'Bienvenue sur ' . NOM_SITE, $message)) {
            message_flash('Compte créé ! Un email de bienvenue vous a été envoyé.');
        } else {
            message_flash('Compte créé ! (l\'email de bienvenue n\'a pas pu être envoyé)', 'warning');
        }
        rediriger('index.php');
    }
}

$titre = 'Inscription';
require 'includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <h1>Créer un compte</h1>

        <?php foreach ($erreurs as $erreur): ?>
            <div class="alert alert-danger"><?= e($erreur) ?></div>
        <?php endforeach; ?>

        <form method="post" class="card card-body">
            <div class="mb-3">
                <label class="form-label" for="pseudo">Pseudo</label>
                <input class="form-control" type="text" id="pseudo" name="pseudo" required value="<?= e($pseudo) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" required value="<?= e($email) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="mot_de_passe">Mot de passe (8 caractères minimum)</label>
                <input class="form-control" type="password" id="mot_de_passe" name="mot_de_passe" required minlength="8">
            </div>
            <div class="mb-3">
                <label class="form-label" for="mot_de_passe2">Confirmer le mot de passe</label>
                <input class="form-control" type="password" id="mot_de_passe2" name="mot_de_passe2" required minlength="8">
            </div>
            <button class="btn btn-primary" type="submit">S'inscrire</button>
        </form>
        <p class="mt-3">Déjà un compte ? <a href="connexion.php">Se connecter</a></p>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
