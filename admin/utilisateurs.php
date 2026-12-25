<?php
// CRUD des utilisateurs : créer un compte, lister, changer le rôle, supprimer.
require_once '../includes/fonctions.php';
admin_obligatoire();

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'ajouter') {
        $pseudo = trim($_POST['pseudo'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $mdp = $_POST['mot_de_passe'] ?? '';
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'user';

        if (!preg_match('/^[a-zA-Z0-9_-]{3,50}$/', $pseudo)) {
            $erreur = 'Pseudo invalide (3 à 50 caractères : lettres, chiffres, _ et -).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreur = 'Email invalide.';
        } elseif (strlen($mdp) < 8) {
            $erreur = 'Le mot de passe doit faire au moins 8 caractères.';
        } else {
            try {
                $hash = password_hash($mdp, PASSWORD_DEFAULT);
                $req = mysqli_prepare($db, 'INSERT INTO users (pseudo, email, mot_de_passe, role) VALUES (?, ?, ?, ?)');
                mysqli_stmt_bind_param($req, 'ssss', $pseudo, $email, $hash, $role);
                mysqli_stmt_execute($req);
                message_flash('Utilisateur créé.');
                rediriger('utilisateurs.php');
            } catch (mysqli_sql_exception $ex) {
                $erreur = 'Ce pseudo ou cet email est déjà utilisé.';
            }
        }
    } elseif ($id === id_reserve($db)) {
        $erreur = 'Le compte Réserve ne peut pas être modifié ni supprimé.';
    } elseif ($id === (int) $_SESSION['user_id']) {
        // On évite qu'un admin se retire ses propres droits ou se supprime ici
        $erreur = 'Vous ne pouvez pas modifier ou supprimer votre propre compte ici (utilisez « Mon compte »).';
    } elseif ($action === 'role') {
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'user';
        $req = mysqli_prepare($db, 'UPDATE users SET role = ? WHERE id = ?');
        mysqli_stmt_bind_param($req, 'si', $role, $id);
        mysqli_stmt_execute($req);
        message_flash('Rôle modifié.');
        rediriger('utilisateurs.php');
    } elseif ($action === 'supprimer') {
        supprimer_compte($db, $id); // ses cartes partent dans la Réserve
        message_flash('Utilisateur supprimé, ses cartes sont dans la Réserve.');
        rediriger('utilisateurs.php');
    }
}

$users = mysqli_fetch_all(mysqli_query($db, 'SELECT users.id, users.pseudo, users.email, users.role, users.date_inscription,
        COALESCE(SUM(collection.quantite), 0) AS nb_cartes
    FROM users LEFT JOIN collection ON collection.user_id = users.id
    GROUP BY users.id ORDER BY users.role = \'reserve\' DESC, users.date_inscription DESC'), MYSQLI_ASSOC);

$titre = 'Gestion des utilisateurs';
$racine = '../';
require '../includes/header.php';
?>

<h1>Gestion des utilisateurs</h1>
<?php require '../includes/admin_onglets.php'; ?>

<?php if ($erreur !== ''): ?>
    <div class="alert alert-danger mt-3"><?= e($erreur) ?></div>
<?php endif; ?>

<h2 class="h5 mt-4">Créer un utilisateur</h2>
<form method="post" class="row g-2 mb-4">
    <input type="hidden" name="action" value="ajouter">
    <div class="col-md-3"><input class="form-control" type="text" name="pseudo" placeholder="Pseudo" required></div>
    <div class="col-md-3"><input class="form-control" type="email" name="email" placeholder="Email" required></div>
    <div class="col-md-2"><input class="form-control" type="password" name="mot_de_passe" placeholder="Mot de passe" required minlength="8"></div>
    <div class="col-md-2">
        <select class="form-select" name="role">
            <option value="user">Joueur</option>
            <option value="admin">Admin</option>
        </select>
    </div>
    <div class="col-md-2 d-grid"><button class="btn btn-success" type="submit">+ Créer</button></div>
</form>

<table class="table table-striped align-middle">
    <thead>
        <tr><th>Pseudo</th><th>Email</th><th>Inscription</th><th>Cartes</th><th>Rôle</th><th>Actions</th></tr>
    </thead>
    <tbody>
    <?php foreach ($users as $u): ?>
        <tr>
            <td><?= e($u['pseudo']) ?></td>
            <td><?= e($u['email']) ?></td>
            <td><?= date('d/m/Y', strtotime($u['date_inscription'])) ?></td>
            <td><?= $u['nb_cartes'] ?></td>
            <?php if ($u['role'] === 'reserve'): ?>
            <!-- Le compte Réserve garde les cartes recyclées : ce n'est pas un joueur, on ne peut ni le modifier ni le supprimer -->
            <td><span class="badge text-bg-info">Réserve</span></td>
            <td><a class="btn btn-sm btn-outline-primary" href="cartes_joueurs.php?joueur=<?= $u['id'] ?>">Voir ses cartes</a></td>
            <?php else: ?>
            <td>
                <form method="post" class="d-flex gap-2">
                    <input type="hidden" name="action" value="role">
                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                    <select class="form-select form-select-sm" name="role">
                        <option value="user" <?= $u['role'] === 'user' ? 'selected' : '' ?>>Joueur</option>
                        <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                    <button class="btn btn-sm btn-outline-primary" type="submit">OK</button>
                </form>
            </td>
            <td>
                <form method="post" onsubmit="return confirm('Supprimer cet utilisateur ?');">
                    <input type="hidden" name="action" value="supprimer">
                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button>
                </form>
            </td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<?php require '../includes/footer.php'; ?>
