<?php
// Les échanges : je propose une de mes cartes contre une carte d'un autre joueur.
// À l'acceptation, les deux cartes changent de main en même temps, ou rien ne bouge.
require_once 'includes/fonctions.php';

connexion_obligatoire();

$user_id = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $echange_id = (int) ($_POST['echange_id'] ?? 0);

    if ($action === 'proposer') {
        $destinataire_id = (int) ($_POST['destinataire_id'] ?? 0);
        $carte_offerte_id = (int) ($_POST['carte_offerte_id'] ?? 0);
        $carte_demandee_id = (int) ($_POST['carte_demandee_id'] ?? 0);

        if ($destinataire_id === $user_id || $destinataire_id === id_reserve($db)) {
            message_flash('Tu ne peux pas échanger avec toi-même.', 'danger');
        } elseif (quantite_possedee($db, $user_id, $carte_offerte_id) < 1) {
            message_flash('Tu ne possèdes pas la carte proposée.', 'danger');
        } elseif (quantite_possedee($db, $destinataire_id, $carte_demandee_id) < 1) {
            message_flash('Ce joueur ne possède pas la carte demandée.', 'danger');
        } else {
            $req = mysqli_prepare($db, 'INSERT INTO echanges (proposeur_id, destinataire_id, carte_offerte_id, carte_demandee_id) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($req, 'iiii', $user_id, $destinataire_id, $carte_offerte_id, $carte_demandee_id);
            mysqli_stmt_execute($req);
            message_flash('Proposition envoyée !');
            rediriger('echanges.php?onglet=envoyes');
        }
        rediriger('echanges.php?onglet=proposer&joueur=' . $destinataire_id);
    }

    if ($action === 'accepter') {
        mysqli_begin_transaction($db);
        $req = mysqli_prepare($db, "SELECT * FROM echanges WHERE id = ? AND destinataire_id = ? AND statut = 'en_attente' FOR UPDATE");
        mysqli_stmt_bind_param($req, 'ii', $echange_id, $user_id);
        mysqli_stmt_execute($req);
        $echange = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

        // Chacun doit encore avoir sa carte : sinon on annule tout (rollback).
        // Les exemplaires échangés gardent leur numéro.
        $exemplaire_offert = $echange ? retirer_carte($db, $echange['proposeur_id'], $echange['carte_offerte_id']) : false;
        $exemplaire_demande = $exemplaire_offert !== false ? retirer_carte($db, $user_id, $echange['carte_demandee_id']) : false;
        if ($exemplaire_offert !== false && $exemplaire_demande !== false) {
            ajouter_carte($db, $user_id, $echange['carte_offerte_id'], $exemplaire_offert);
            ajouter_carte($db, $echange['proposeur_id'], $echange['carte_demandee_id'], $exemplaire_demande);
            $req = mysqli_prepare($db, "UPDATE echanges SET statut = 'accepte' WHERE id = ?");
            mysqli_stmt_bind_param($req, 'i', $echange_id);
            mysqli_stmt_execute($req);
            mysqli_commit($db);
            message_flash('Échange réussi ! La nouvelle carte est dans ta collection.');
        } else {
            mysqli_rollback($db);
            message_flash('Échange impossible : une des deux cartes n\'est plus disponible.', 'danger');
        }
        rediriger('echanges.php');
    }

    if ($action === 'refuser' || $action === 'annuler') {
        // Refuser (si je suis le destinataire) ou annuler (si je suis celui qui a proposé)
        if ($action === 'refuser') {
            $req = mysqli_prepare($db, "UPDATE echanges SET statut = 'refuse' WHERE id = ? AND destinataire_id = ? AND statut = 'en_attente'");
        } else {
            $req = mysqli_prepare($db, "UPDATE echanges SET statut = 'annule' WHERE id = ? AND proposeur_id = ? AND statut = 'en_attente'");
        }
        mysqli_stmt_bind_param($req, 'ii', $echange_id, $user_id);
        mysqli_stmt_execute($req);
        message_flash($action === 'refuser' ? 'Échange refusé.' : 'Proposition annulée.', 'info');
        rediriger($action === 'refuser' ? 'echanges.php' : 'echanges.php?onglet=envoyes');
    }
}

// ---------- Affichage ----------
$onglet = $_GET['onglet'] ?? 'recus';
if (!in_array($onglet, ['recus', 'envoyes', 'historique', 'proposer'], true)) {
    $onglet = 'recus';
}

// Requête commune pour lister des échanges avec les noms et images
$sql_echanges = 'SELECT echanges.*,
        p.pseudo AS pseudo_proposeur, d.pseudo AS pseudo_destinataire,
        co.nom AS nom_offerte, co.image AS image_offerte, co.rarete AS rarete_offerte,
        cd.nom AS nom_demandee, cd.image AS image_demandee, cd.rarete AS rarete_demandee
    FROM echanges
    INNER JOIN users p ON p.id = echanges.proposeur_id
    INNER JOIN users d ON d.id = echanges.destinataire_id
    INNER JOIN cartes co ON co.id = echanges.carte_offerte_id
    INNER JOIN cartes cd ON cd.id = echanges.carte_demandee_id ';

$echanges = [];
if ($onglet === 'recus') {
    $req = mysqli_prepare($db, $sql_echanges . "WHERE echanges.destinataire_id = ? AND echanges.statut = 'en_attente' ORDER BY echanges.date_echange DESC");
    mysqli_stmt_bind_param($req, 'i', $user_id);
} elseif ($onglet === 'envoyes') {
    $req = mysqli_prepare($db, $sql_echanges . "WHERE echanges.proposeur_id = ? AND echanges.statut = 'en_attente' ORDER BY echanges.date_echange DESC");
    mysqli_stmt_bind_param($req, 'i', $user_id);
} elseif ($onglet === 'historique') {
    $req = mysqli_prepare($db, $sql_echanges . "WHERE (echanges.proposeur_id = ? OR echanges.destinataire_id = ?) AND echanges.statut <> 'en_attente' ORDER BY echanges.date_echange DESC LIMIT 50");
    mysqli_stmt_bind_param($req, 'ii', $user_id, $user_id);
}
if ($onglet !== 'proposer') {
    mysqli_stmt_execute($req);
    $echanges = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);
}

// Nombre d'échanges reçus en attente (pour la pastille de l'onglet)
$req = mysqli_prepare($db, "SELECT COUNT(*) AS nb FROM echanges WHERE destinataire_id = ? AND statut = 'en_attente'");
mysqli_stmt_bind_param($req, 'i', $user_id);
mysqli_stmt_execute($req);
$nb_recus = mysqli_fetch_assoc(mysqli_stmt_get_result($req))['nb'];

// Onglet "proposer" : liste des joueurs, mes cartes et les cartes du joueur choisi
$joueurs = [];
$mes_cartes = [];
$ses_cartes = [];
$joueur_choisi = (int) ($_GET['joueur'] ?? 0);
if ($onglet === 'proposer') {
    $req = mysqli_prepare($db, "SELECT id, pseudo FROM users WHERE id <> ? AND role <> 'reserve' ORDER BY pseudo");
    mysqli_stmt_bind_param($req, 'i', $user_id);
    mysqli_stmt_execute($req);
    $joueurs = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);

    $sql_cartes = 'SELECT cartes.id, cartes.nom, cartes.rarete, collection.quantite FROM collection
        INNER JOIN cartes ON cartes.id = collection.carte_id
        WHERE collection.user_id = ? ORDER BY cartes.nom';
    $req = mysqli_prepare($db, $sql_cartes);
    mysqli_stmt_bind_param($req, 'i', $user_id);
    mysqli_stmt_execute($req);
    $mes_cartes = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);

    if ($joueur_choisi > 0 && $joueur_choisi !== $user_id) {
        $req = mysqli_prepare($db, $sql_cartes);
        mysqli_stmt_bind_param($req, 'i', $joueur_choisi);
        mysqli_stmt_execute($req);
        $ses_cartes = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);
    }
}

$titre = 'Échanges';
require 'includes/header.php';
?>

<?= grand_titre('Tes', 'échanges') ?>
<p class="intro">Propose tes doublons, demande ce qui te manque. À l'acceptation, tout s'échange d'un bloc, ou rien ne bouge.</p>

<a href="echanges.php?onglet=proposer" class="btn-blanc mb-4">⇄ Proposer un échange</a>

<div>
    <nav class="onglets">
        <a href="echanges.php" class="<?= $onglet === 'recus' ? 'actif' : '' ?>">Reçus<?= $nb_recus > 0 ? ' (' . $nb_recus . ')' : '' ?></a>
        <a href="echanges.php?onglet=envoyes" class="<?= $onglet === 'envoyes' ? 'actif' : '' ?>">Envoyés</a>
        <a href="echanges.php?onglet=historique" class="<?= $onglet === 'historique' ? 'actif' : '' ?>">Historique</a>
        <a href="echanges.php?onglet=proposer" class="<?= $onglet === 'proposer' ? 'actif' : '' ?>">Proposer</a>
    </nav>
</div>

<?php if ($onglet === 'proposer'): ?>

    <div class="bloc">
        <h2 class="titre-bloc mb-3">1. Choisis un joueur</h2>
        <form method="get" class="d-flex gap-2 flex-wrap">
            <input type="hidden" name="onglet" value="proposer">
            <select name="joueur" class="form-select" style="max-width: 320px;" required>
                <option value="">Choisir un joueur…</option>
                <?php foreach ($joueurs as $j): ?>
                    <option value="<?= $j['id'] ?>" <?= (int) $j['id'] === $joueur_choisi ? 'selected' : '' ?>><?= e($j['pseudo']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn-sombre petit" type="submit">Voir ses cartes</button>
        </form>
    </div>

    <?php if ($joueur_choisi > 0): ?>
        <div class="bloc">
            <h2 class="titre-bloc mb-3">2. Choisis les cartes</h2>
            <?php if (count($mes_cartes) === 0 || count($ses_cartes) === 0): ?>
                <p class="petit-label mb-0">Échange impossible : <?= count($mes_cartes) === 0 ? 'tu n\'as aucune carte' : 'ce joueur n\'a aucune carte' ?>.</p>
            <?php else: ?>
                <form method="post">
                    <input type="hidden" name="action" value="proposer">
                    <input type="hidden" name="destinataire_id" value="<?= $joueur_choisi ?>">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label petit-label" for="offerte">Je donne</label>
                            <select name="carte_offerte_id" id="offerte" class="form-select" required>
                                <?php foreach ($mes_cartes as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= e($c['nom']) ?> · <?= e($c['rarete']) ?> (x<?= $c['quantite'] ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-1 text-center fs-3">⇄</div>
                        <div class="col-md-6">
                            <label class="form-label petit-label" for="demandee">Je reçois</label>
                            <select name="carte_demandee_id" id="demandee" class="form-select" required>
                                <?php foreach ($ses_cartes as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= e($c['nom']) ?> · <?= e($c['rarete']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <button class="btn-bleu mt-4" type="submit">Envoyer la proposition</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?php elseif (count($echanges) === 0): ?>

    <div class="bloc bloc-vide">
        <?php if ($onglet === 'recus'): ?>
            <strong>Rien de reçu</strong>Les propositions des autres joueurs arrivent ici.
        <?php elseif ($onglet === 'envoyes'): ?>
            <strong>Aucune proposition en cours</strong>Propose un échange à un autre joueur.
        <?php else: ?>
            <strong>Pas encore d'historique</strong>Tes échanges terminés apparaîtront ici.
        <?php endif; ?>
    </div>

<?php else: ?>

    <?php foreach ($echanges as $ech): ?>
        <div class="bloc">
            <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
                <span class="petit-label">
                    <?php if ($ech['proposeur_id'] == $user_id): ?>
                        Tu proposes à <strong><?= e($ech['pseudo_destinataire']) ?></strong>
                    <?php else: ?>
                        <strong><?= e($ech['pseudo_proposeur']) ?></strong> te propose
                    <?php endif; ?>
                    · <?= il_y_a($ech['date_echange']) ?>
                </span>
                <?php if ($ech['statut'] === 'accepte'): ?><span class="tag-rarete r-insolitus">Accepté</span><?php endif; ?>
                <?php if ($ech['statut'] === 'refuse'): ?><span class="tag-rarete r-mythicus">Refusé</span><?php endif; ?>
                <?php if ($ech['statut'] === 'annule'): ?><span class="tag-rarete r-vulgaris">Annulé</span><?php endif; ?>
            </div>
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <div class="ligne border-0 p-0">
                    <img src="images/cartes/<?= e($ech['image_offerte']) ?>" alt="">
                    <div><div class="fw-bold"><?= e($ech['nom_offerte']) ?></div><?= badge_rarete($ech['rarete_offerte']) ?></div>
                </div>
                <span class="fs-3 px-2">⇄</span>
                <div class="ligne border-0 p-0">
                    <img src="images/cartes/<?= e($ech['image_demandee']) ?>" alt="">
                    <div><div class="fw-bold"><?= e($ech['nom_demandee']) ?></div><?= badge_rarete($ech['rarete_demandee']) ?></div>
                </div>
                <div class="ms-auto d-flex gap-2">
                    <?php if ($onglet === 'recus'): ?>
                        <form method="post"><input type="hidden" name="echange_id" value="<?= $ech['id'] ?>"><input type="hidden" name="action" value="accepter"><button class="btn-bleu petit" type="submit">Accepter</button></form>
                        <form method="post"><input type="hidden" name="echange_id" value="<?= $ech['id'] ?>"><input type="hidden" name="action" value="refuser"><button class="btn-rouge petit" type="submit">Refuser</button></form>
                    <?php elseif ($onglet === 'envoyes'): ?>
                        <form method="post"><input type="hidden" name="echange_id" value="<?= $ech['id'] ?>"><input type="hidden" name="action" value="annuler"><button class="btn-rouge petit" type="submit">Annuler</button></form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

<?php endif; ?>

<?php require 'includes/footer.php'; ?>
