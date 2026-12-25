<?php
// Modération des collections : ajouter des cartes à un joueur, en transférer d'un compte
// à un autre, ou en retirer. Tous les comptes sont concernés, les admins aussi.
require_once '../includes/fonctions.php';
admin_obligatoire();

$erreur = '';
$quantite_max = 100;

// Le joueur dont on regarde la collection
$joueur_id = (int) ($_GET['joueur'] ?? $_POST['joueur'] ?? 0);

// Pseudo d'un joueur, ou null s'il n'existe pas
function pseudo_joueur($db, $id)
{
    $req = mysqli_prepare($db, 'SELECT pseudo FROM users WHERE id = ?');
    mysqli_stmt_bind_param($req, 'i', $id);
    mysqli_stmt_execute($req);
    $ligne = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    return $ligne ? $ligne['pseudo'] : null;
}

// Nom d'une carte, ou null si elle n'existe pas
function nom_carte($db, $id)
{
    $req = mysqli_prepare($db, 'SELECT nom FROM cartes WHERE id = ?');
    mysqli_stmt_bind_param($req, 'i', $id);
    mysqli_stmt_execute($req);
    $ligne = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    return $ligne ? $ligne['nom'] : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $quantite = filter_var($_POST['quantite'] ?? '', FILTER_VALIDATE_INT);
    $pseudo = pseudo_joueur($db, $joueur_id);

    // La carte : soit un numéro, soit le texte choisi dans la liste ("Nom — Rareté [#12]")
    $carte_id = (int) ($_POST['carte_id'] ?? 0);
    if ($carte_id === 0 && preg_match('/\[#(\d+)\]\s*$/', $_POST['carte'] ?? '', $m)) {
        $carte_id = (int) $m[1];
    }
    $nom = nom_carte($db, $carte_id);

    if ($pseudo === null) {
        $erreur = 'Ce joueur n\'existe pas.';
    } elseif ($nom === null) {
        $erreur = 'Carte introuvable : choisissez-la dans la liste proposée.';
    } elseif ($quantite === false || $quantite < 1 || $quantite > $quantite_max) {
        $erreur = 'La quantité doit être un nombre entier entre 1 et ' . $quantite_max . '.';
    } elseif ($action === 'ajouter') {
        // Ce sont de nouveaux exemplaires : chacun reçoit le prochain numéro de la carte
        $numeros = [];
        for ($i = 0; $i < $quantite; $i++) {
            $numeros[] = 'n°' . ajouter_carte($db, $joueur_id, $carte_id);
        }
        message_flash($quantite . ' × « ' . $nom . ' » ajoutée(s) à ' . $pseudo . ' (' . implode(', ', $numeros) . ').');
        rediriger('cartes_joueurs.php?joueur=' . $joueur_id);
    } elseif ($action === 'transferer' || $action === 'retirer') {
        $destinataire_id = (int) ($_POST['destinataire'] ?? 0);
        $destinataire = $action === 'transferer' ? pseudo_joueur($db, $destinataire_id) : '';

        if ($action === 'transferer' && $destinataire === null) {
            $erreur = 'Choisissez le compte qui reçoit les cartes.';
        } elseif ($action === 'transferer' && $destinataire_id === $joueur_id) {
            $erreur = 'Le compte qui reçoit doit être différent.';
        } else {
            // Transaction : on retire puis on ajoute, tout ou rien.
            // Les exemplaires transférés gardent leur numéro, les exemplaires retirés sont détruits.
            mysqli_begin_transaction($db);
            if (quantite_possedee($db, $joueur_id, $carte_id) < $quantite) {
                mysqli_rollback($db);
                $erreur = $pseudo . ' n\'a pas ' . $quantite . ' exemplaire(s) de « ' . $nom . ' ».';
            } else {
                $numeros = [];
                for ($i = 0; $i < $quantite; $i++) {
                    $exemplaire_id = retirer_carte($db, $joueur_id, $carte_id);
                    if ($action === 'transferer') {
                        $numeros[] = 'n°' . ajouter_carte($db, $destinataire_id, $carte_id, (int) $exemplaire_id);
                    } elseif ($joueur_id !== id_reserve($db)) {
                        envoyer_en_reserve($db, $carte_id, (int) $exemplaire_id); // retirés à un joueur → Réserve
                    } elseif ($exemplaire_id) {
                        // retirés à la Réserve elle-même : l'exemplaire est détruit
                        $req = mysqli_prepare($db, 'DELETE FROM exemplaires WHERE id = ?');
                        mysqli_stmt_bind_param($req, 'i', $exemplaire_id);
                        mysqli_stmt_execute($req);
                    }
                }
                mysqli_commit($db);
                if ($action === 'transferer') {
                    message_flash($quantite . ' × « ' . $nom . ' » transférée(s) de ' . $pseudo . ' à ' . $destinataire
                        . ' (' . implode(', ', $numeros) . ').');
                } else {
                    message_flash($quantite . ' × « ' . $nom . ' » retirée(s) à ' . $pseudo
                        . ($joueur_id !== id_reserve($db) ? ' (placée(s) dans la Réserve).' : ' (détruite(s)).'));
                }
                rediriger('cartes_joueurs.php?joueur=' . $joueur_id);
            }
        }
    } else {
        $erreur = 'Action inconnue.';
    }
}

// Tous les comptes (pour les listes de choix)
$joueurs = mysqli_fetch_all(mysqli_query($db, "SELECT id, pseudo, role FROM users ORDER BY role = 'reserve' DESC, pseudo"), MYSQLI_ASSOC);

// Toutes les cartes, pour la liste de recherche du formulaire d'ajout
$toutes_cartes = mysqli_fetch_all(mysqli_query($db, 'SELECT cartes.id, cartes.nom, cartes.rarete,
        GROUP_CONCAT(categories.nom ORDER BY categories.nom SEPARATOR ", ") AS univers
    FROM cartes
    LEFT JOIN carte_categorie ON carte_categorie.carte_id = cartes.id
    LEFT JOIN categories ON categories.id = carte_categorie.categorie_id
    GROUP BY cartes.id ORDER BY cartes.nom'), MYSQLI_ASSOC);

// Collection du joueur choisi, de la carte la plus rare à la moins rare
$pseudo_choisi = $joueur_id > 0 ? pseudo_joueur($db, $joueur_id) : null;
$collection = [];
if ($pseudo_choisi !== null) {
    $req = mysqli_prepare($db, 'SELECT cartes.id, cartes.nom, cartes.rarete, collection.quantite,
            FIELD(cartes.rarete, "Arcanus", "Mythicus", "Legendarius", "Eximius", "Rarus", "Insolitus", "Vulgaris") AS rang_rarete
        FROM collection INNER JOIN cartes ON cartes.id = collection.carte_id
        WHERE collection.user_id = ? ORDER BY rang_rarete, cartes.nom');
    mysqli_stmt_bind_param($req, 'i', $joueur_id);
    mysqli_stmt_execute($req);
    $collection = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);
}

$titre = 'Cartes des joueurs';
$racine = '../';
require '../includes/header.php';
?>

<h1>Cartes des joueurs</h1>
<?php require '../includes/admin_onglets.php'; ?>

<?php if ($erreur !== ''): ?>
    <div class="alert alert-danger mt-3"><?= e($erreur) ?></div>
<?php endif; ?>

<form method="get" class="row g-2 mb-4">
    <div class="col-md-4">
        <select class="form-select" name="joueur" onchange="this.form.submit()">
            <option value="0">— Choisir un joueur —</option>
            <?php foreach ($joueurs as $j): ?>
                <option value="<?= $j['id'] ?>" <?= (int) $j['id'] === $joueur_id ? 'selected' : '' ?>>
                    <?= e($j['pseudo']) ?><?= $j['role'] === 'admin' ? ' (admin)' : '' ?><?= $j['role'] === 'reserve' ? ' (cartes recyclées)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2 d-grid"><button class="btn btn-outline-primary" type="submit">Voir</button></div>
</form>

<?php if ($pseudo_choisi !== null): ?>

    <h2 class="h5">Ajouter des cartes à <?= e($pseudo_choisi) ?></h2>
    <form method="post" class="row g-2 mb-4">
        <input type="hidden" name="action" value="ajouter">
        <input type="hidden" name="joueur" value="<?= $joueur_id ?>">
        <div class="col-md-6">
            <input class="form-control" type="text" name="carte" list="liste-cartes" placeholder="Tapez le nom d'une carte" required autocomplete="off">
            <datalist id="liste-cartes">
                <?php foreach ($toutes_cartes as $c): ?>
                    <option value="<?= e($c['nom'] . ' — ' . $c['rarete'] . ($c['univers'] ? ' — ' . $c['univers'] : '') . ' [#' . $c['id'] . ']') ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </div>
        <div class="col-md-2">
            <input class="form-control" type="number" name="quantite" value="1" min="1" max="<?= $quantite_max ?>" required>
        </div>
        <div class="col-md-2 d-grid"><button class="btn btn-success" type="submit">+ Ajouter</button></div>
    </form>

    <h2 class="h5">Collection de <?= e($pseudo_choisi) ?></h2>
    <?php if (count($collection) === 0): ?>
        <p class="text-body-secondary">Ce joueur n'a encore aucune carte.</p>
    <?php else: ?>
        <p><?= count($collection) ?> cartes différentes, <?= array_sum(array_column($collection, 'quantite')) ?> exemplaires.</p>
        <div class="table-responsive">
        <table class="table table-striped align-middle">
            <thead>
                <tr><th>Carte</th><th>Rareté</th><th class="text-end">Quantité</th><th>Transférer ou retirer</th></tr>
            </thead>
            <tbody>
            <?php foreach ($collection as $c): ?>
                <tr>
                    <td><a href="../carte.php?id=<?= $c['id'] ?>"><?= e($c['nom']) ?></a></td>
                    <td><span class="tag-rarete r-<?= e(strtolower($c['rarete'])) ?>"><?= e($c['rarete']) ?></span></td>
                    <td class="text-end">
                        <strong><?= $c['quantite'] ?></strong>
                        <?php $numeros = mes_numeros($db, $joueur_id, $c['id']); ?>
                        <?php if (count($numeros) > 0): ?>
                            <br><small class="text-body-secondary">n°<?= implode(', n°', $numeros) ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="post" class="d-flex flex-wrap gap-2">
                            <input type="hidden" name="joueur" value="<?= $joueur_id ?>">
                            <input type="hidden" name="carte_id" value="<?= $c['id'] ?>">
                            <input class="form-control form-control-sm" style="width: 80px;" type="number" name="quantite"
                                   value="1" min="1" max="<?= $c['quantite'] ?>" required>
                            <select class="form-select form-select-sm" style="width: 170px;" name="destinataire">
                                <option value="0">→ vers…</option>
                                <?php foreach ($joueurs as $j): ?>
                                    <?php if ((int) $j['id'] !== $joueur_id): ?>
                                        <option value="<?= $j['id'] ?>"><?= e($j['pseudo']) ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-sm btn-outline-primary" type="submit" name="action" value="transferer">Transférer</button>
                            <button class="btn btn-sm btn-outline-danger" type="submit" name="action" value="retirer"
                                    onclick="return confirm('Retirer ces cartes de la collection ?');">Retirer</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php require '../includes/footer.php'; ?>
