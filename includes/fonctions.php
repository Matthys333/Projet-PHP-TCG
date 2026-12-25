<?php
// Fonctions utiles utilisées sur tout le site.

session_start();

require_once __DIR__ . '/db.php';

// Échapper un texte avant de l'afficher (protection contre le XSS)
function e($texte)
{
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
}

// Rediriger vers une autre page
function rediriger($page)
{
    header('Location: ' . $page);
    exit;
}

// Afficher un message une seule fois (après une redirection)
function message_flash($texte, $type = 'success')
{
    $_SESSION['flash'] = ['texte' => $texte, 'type' => $type];
}

// Est-ce que l'utilisateur est connecté ?
function est_connecte()
{
    return isset($_SESSION['user_id']);
}

// Est-ce que l'utilisateur est administrateur ?
function est_admin()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

// Bloquer la page si on n'est pas connecté
function connexion_obligatoire()
{
    if (!est_connecte()) {
        message_flash('Vous devez être connecté pour accéder à cette page.', 'warning');
        rediriger('connexion.php');
    }
}

// Bloquer la page si on n'est pas admin (pages du dossier admin/)
function admin_obligatoire()
{
    if (!est_admin()) {
        http_response_code(403);
        message_flash('Accès réservé aux administrateurs.', 'danger');
        rediriger('../index.php');
    }
}

// Liste des raretés, de la plus commune à la plus rare
function liste_raretes()
{
    return ['Vulgaris', 'Insolitus', 'Rarus', 'Eximius', 'Legendarius', 'Mythicus', 'Arcanus'];
}

// Petite étiquette colorée pour une rareté (les couleurs sont dans css/style.css)
function badge_rarete($rarete)
{
    $classe = 'r-' . strtolower($rarete);
    return '<span class="tag-rarete ' . e($classe) . '">' . e($rarete) . '</span>';
}

// Code court de chaque rareté, écrit en grand en haut à gauche des cartes
function code_rarete($rarete)
{
    $codes = [
        'Vulgaris' => 'VUL',
        'Insolitus' => 'INS',
        'Rarus' => 'RAR',
        'Eximius' => 'EXI',
        'Legendarius' => 'LEG',
        'Mythicus' => 'MYT',
        'Arcanus' => 'ARC',
    ];
    return isset($codes[$rarete]) ? $codes[$rarete] : '?';
}

// Face d'une carte (image, rareté en haut, nom en bas, reflets holographiques).
// $lien      : adresse ouverte au clic ('' = pas de lien)
// $cachee    : carte pas encore possédée (image grisée, nom remplacé par ???)
// $etiquette : petite ligne au-dessus du nom (par exemple "Anti-malchance")
function face_carte($carte, $lien = '', $cachee = false, $etiquette = '')
{
    $balise = $lien !== '' ? 'a' : 'div';
    $classes = 'carte-face rarete-' . strtolower($carte['rarete']) . ($cachee ? ' cachee' : '');

    $html = '<' . $balise . ' class="' . e($classes) . '"' . ($lien !== '' ? ' href="' . e($lien) . '"' : '') . '>';
    $html .= '<img src="images/cartes/' . e($carte['image']) . '" alt="' . e($cachee ? 'Carte inconnue' : $carte['nom']) . '" loading="lazy">';
    $html .= '<span class="carte-ombre"></span><span class="carte-holo"></span><span class="carte-reflet"></span>';
    $html .= '<span class="carte-haut"><span class="carte-code">' . e(code_rarete($carte['rarete'])) . '</span>';
    $html .= '<span class="carte-rarete">' . e($carte['rarete']) . '</span></span>';
    if (!empty($carte['numero'])) {
        // numéro de l'exemplaire (ex : n°2 = 2e exemplaire de cette carte sorti dans le jeu)
        $html .= '<span class="carte-numero">n°' . (int) $carte['numero'] . '</span>';
    }
    $html .= '<span class="carte-bas">';
    if ($etiquette !== '') {
        $html .= '<span class="carte-etiquette">' . e($etiquette) . '</span>';
    }
    $html .= '<span class="carte-nom">' . e($cachee ? '???' : $carte['nom']) . '</span><span class="carte-trait"></span></span>';
    $html .= '</' . $balise . '>';
    return $html;
}

// Points rapportés au classement par chaque carte DIFFÉRENTE, selon sa rareté
function points_rarete()
{
    return [
        'Vulgaris' => 1,
        'Insolitus' => 3,
        'Rarus' => 10,
        'Eximius' => 25,
        'Legendarius' => 60,
        'Mythicus' => 150,
        'Arcanus' => 500,
    ];
}

// Octets gagnés en recyclant un doublon, selon sa rareté
function valeur_recyclage($rarete)
{
    $valeurs = [
        'Vulgaris' => 5,
        'Insolitus' => 10,
        'Rarus' => 20,
        'Eximius' => 40,
        'Legendarius' => 80,
        'Mythicus' => 150,
        'Arcanus' => 400,
    ];
    if (isset($valeurs[$rarete])) {
        return $valeurs[$rarete];
    }
    return 5;
}

// Afficher un nombre avec un espace pour les milliers (ex : 41 978)
function nombre($n)
{
    return number_format((int) $n, 0, ',', ' ');
}

// Solde d'Octets (monnaie du jeu) de l'utilisateur connecté
function mes_octets($db)
{
    if (!est_connecte()) {
        return 0;
    }
    $req = mysqli_prepare($db, 'SELECT octets FROM users WHERE id = ?');
    mysqli_stmt_bind_param($req, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($req);
    $ligne = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    if ($ligne) {
        return (int) $ligne['octets'];
    }
    return 0;
}

// Retirer des Octets à un joueur. Retourne false s'il n'en a pas assez.
function payer($db, $user_id, $montant)
{
    $req = mysqli_prepare($db, 'UPDATE users SET octets = octets - ? WHERE id = ? AND octets >= ?');
    mysqli_stmt_bind_param($req, 'iii', $montant, $user_id, $montant);
    mysqli_stmt_execute($req);
    return mysqli_stmt_affected_rows($req) === 1;
}

// Donner des Octets à un joueur
function gagner($db, $user_id, $montant)
{
    $req = mysqli_prepare($db, 'UPDATE users SET octets = octets + ? WHERE id = ?');
    mysqli_stmt_bind_param($req, 'ii', $montant, $user_id);
    mysqli_stmt_execute($req);
}

// ---------- Exemplaires numérotés ----------
// Chaque exemplaire d'une carte a un numéro : le 1er exemplaire de la carte X sorti dans le jeu
// (tous joueurs confondus) est le n°1, le suivant le n°2, etc. L'exemplaire garde son numéro
// quand il change de propriétaire (échange, marché, transfert par un admin).
// La table "collection" garde le nombre d'exemplaires de chaque carte par joueur,
// la table "exemplaires" garde le numéro et le propriétaire de chaque exemplaire.

// Prochain numéro d'une carte. LAST_INSERT_ID(valeur) permet de lire le nouveau numéro
// dans la même requête : deux joueurs qui tirent la même carte en même temps
// ne peuvent pas recevoir le même numéro.
function nouveau_numero($db, $carte_id)
{
    $req = mysqli_prepare($db, 'UPDATE cartes SET dernier_numero = LAST_INSERT_ID(dernier_numero + 1) WHERE id = ?');
    mysqli_stmt_bind_param($req, 'i', $carte_id);
    mysqli_stmt_execute($req);
    return (int) mysqli_insert_id($db);
}

// Ajouter un exemplaire d'une carte dans la collection d'un joueur. Retourne son numéro.
//   $exemplaire_id = 0 : c'est un NOUVEL exemplaire (booster, boutique, admin) → il reçoit le prochain numéro
//   $exemplaire_id > 0 : c'est un exemplaire qui existe déjà (échange, marché) → il garde son numéro
function ajouter_carte($db, $user_id, $carte_id, $exemplaire_id = 0)
{
    if ($exemplaire_id > 0) {
        $req = mysqli_prepare($db, 'UPDATE exemplaires SET user_id = ? WHERE id = ?');
        mysqli_stmt_bind_param($req, 'ii', $user_id, $exemplaire_id);
        mysqli_stmt_execute($req);
        $req = mysqli_prepare($db, 'SELECT numero FROM exemplaires WHERE id = ?');
        mysqli_stmt_bind_param($req, 'i', $exemplaire_id);
        mysqli_stmt_execute($req);
        $numero = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($req))['numero'];
    } else {
        $numero = nouveau_numero($db, $carte_id);
        $req = mysqli_prepare($db, 'INSERT INTO exemplaires (carte_id, numero, user_id) VALUES (?, ?, ?)');
        mysqli_stmt_bind_param($req, 'iii', $carte_id, $numero, $user_id);
        mysqli_stmt_execute($req);
    }

    $req = mysqli_prepare($db, 'INSERT INTO collection (user_id, carte_id, quantite) VALUES (?, ?, 1)
                                ON DUPLICATE KEY UPDATE quantite = quantite + 1');
    mysqli_stmt_bind_param($req, 'ii', $user_id, $carte_id);
    mysqli_stmt_execute($req);
    return $numero;
}

// Retirer un exemplaire d'une carte de la collection d'un joueur.
// On retire l'exemplaire qui a le plus grand numéro (le joueur garde ses plus petits numéros).
// Retourne l'id de l'exemplaire retiré (qui n'a plus de propriétaire : on peut le donner
// à quelqu'un d'autre avec ajouter_carte() ou le mettre dans la Réserve avec envoyer_en_reserve()),
// 0 si le joueur avait la carte mais sans exemplaire numéroté (très ancienne carte),
// ou false si le joueur n'a pas la carte. Attention : tester avec !== false, car 0 est possible.
function retirer_carte($db, $user_id, $carte_id)
{
    $req = mysqli_prepare($db, 'UPDATE collection SET quantite = quantite - 1 WHERE user_id = ? AND carte_id = ? AND quantite >= 1');
    mysqli_stmt_bind_param($req, 'ii', $user_id, $carte_id);
    mysqli_stmt_execute($req);
    if (mysqli_stmt_affected_rows($req) !== 1) {
        return false;
    }
    $req = mysqli_prepare($db, 'DELETE FROM collection WHERE user_id = ? AND carte_id = ? AND quantite <= 0');
    mysqli_stmt_bind_param($req, 'ii', $user_id, $carte_id);
    mysqli_stmt_execute($req);

    $req = mysqli_prepare($db, 'SELECT id FROM exemplaires WHERE user_id = ? AND carte_id = ? ORDER BY numero DESC LIMIT 1');
    mysqli_stmt_bind_param($req, 'ii', $user_id, $carte_id);
    mysqli_stmt_execute($req);
    $exemplaire = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    if (!$exemplaire) {
        return 0;
    }
    $req = mysqli_prepare($db, 'UPDATE exemplaires SET user_id = NULL WHERE id = ?');
    mysqli_stmt_bind_param($req, 'i', $exemplaire['id']);
    mysqli_stmt_execute($req);
    return (int) $exemplaire['id'];
}

// Id du compte « Réserve » (créé par install.php), qui garde les exemplaires recyclés
function id_reserve($db)
{
    $ligne = mysqli_fetch_assoc(mysqli_query($db, "SELECT id FROM users WHERE role = 'reserve' LIMIT 1"));
    return $ligne ? (int) $ligne['id'] : 0;
}

// Mettre un exemplaire qui n'a plus de propriétaire dans la Réserve (recyclage, retrait par un admin).
// Le numéro n'est donc jamais perdu.
function envoyer_en_reserve($db, $carte_id, $exemplaire_id)
{
    $id_reserve = id_reserve($db);
    if ($exemplaire_id > 0 && $id_reserve > 0) {
        ajouter_carte($db, $id_reserve, $carte_id, $exemplaire_id);
    }
}

// Supprimer un compte. Avant, toutes ses cartes (collection + cartes en vente au marché)
// partent dans la Réserve avec leur numéro. Le reste (ventes, échanges...) est supprimé
// automatiquement avec le compte (ON DELETE CASCADE).
function supprimer_compte($db, $user_id)
{
    $id_reserve = id_reserve($db);
    mysqli_begin_transaction($db);

    if ($id_reserve > 0 && $id_reserve !== (int) $user_id) {
        // 1. Les cartes de sa collection
        $req = mysqli_prepare($db, 'SELECT carte_id, quantite FROM collection WHERE user_id = ?');
        mysqli_stmt_bind_param($req, 'i', $user_id);
        mysqli_stmt_execute($req);
        $sa_collection = mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC);
        $req = mysqli_prepare($db, 'INSERT INTO collection (user_id, carte_id, quantite) VALUES (?, ?, ?)
                                    ON DUPLICATE KEY UPDATE quantite = quantite + ?');
        foreach ($sa_collection as $ligne) {
            mysqli_stmt_bind_param($req, 'iiii', $id_reserve, $ligne['carte_id'], $ligne['quantite'], $ligne['quantite']);
            mysqli_stmt_execute($req);
        }
        $req = mysqli_prepare($db, 'UPDATE exemplaires SET user_id = ? WHERE user_id = ?');
        mysqli_stmt_bind_param($req, 'ii', $id_reserve, $user_id);
        mysqli_stmt_execute($req);

        // 2. Les cartes qu'il avait mises en vente au marché
        $req = mysqli_prepare($db, 'SELECT carte_id, exemplaire_id FROM ventes WHERE vendeur_id = ?');
        mysqli_stmt_bind_param($req, 'i', $user_id);
        mysqli_stmt_execute($req);
        foreach (mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC) as $vente) {
            if ($vente['exemplaire_id'] !== null) {
                ajouter_carte($db, $id_reserve, $vente['carte_id'], (int) $vente['exemplaire_id']);
            }
        }
    }

    $req = mysqli_prepare($db, 'DELETE FROM users WHERE id = ?');
    mysqli_stmt_bind_param($req, 'i', $user_id);
    mysqli_stmt_execute($req);
    mysqli_commit($db);
}

// Numéros des exemplaires d'une carte que possède un joueur (du plus petit au plus grand)
function mes_numeros($db, $user_id, $carte_id)
{
    $req = mysqli_prepare($db, 'SELECT numero FROM exemplaires WHERE user_id = ? AND carte_id = ? ORDER BY numero');
    mysqli_stmt_bind_param($req, 'ii', $user_id, $carte_id);
    mysqli_stmt_execute($req);
    return array_column(mysqli_fetch_all(mysqli_stmt_get_result($req), MYSQLI_ASSOC), 'numero');
}

// Combien d'exemplaires d'une carte le joueur possède
function quantite_possedee($db, $user_id, $carte_id)
{
    $req = mysqli_prepare($db, 'SELECT quantite FROM collection WHERE user_id = ? AND carte_id = ?');
    mysqli_stmt_bind_param($req, 'ii', $user_id, $carte_id);
    mysqli_stmt_execute($req);
    $ligne = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    if ($ligne) {
        return (int) $ligne['quantite'];
    }
    return 0;
}

// Chance de tomber sur chaque rareté dans un booster (sur 100)
function chances_booster()
{
    return [
        'Vulgaris' => 58,
        'Insolitus' => 24,
        'Rarus' => 12.5,
        'Eximius' => 4.3,
        'Legendarius' => 1.05,
        'Mythicus' => 0.149,
        'Arcanus' => 0.001,
    ];
}

// Choisir une rareté au hasard, au moins égale à $rarete_min
function tirer_rarete($rarete_min)
{
    $chances = chances_booster();
    $raretes = liste_raretes();
    $position_min = array_search($rarete_min, $raretes, true);

    // On garde seulement les raretés autorisées
    $autorisees = [];
    foreach ($chances as $rarete => $chance) {
        if (array_search($rarete, $raretes, true) >= $position_min) {
            $autorisees[$rarete] = $chance;
        }
    }

    // Nombre au hasard entre 0 et le total des chances, avec des décimales
    // (comme ça, on peut mettre des chances à virgule, par exemple 0.001 %)
    $nombre = random_int(0, 999999999) / 1000000000 * array_sum($autorisees);
    foreach ($autorisees as $rarete => $chance) {
        if ($nombre < $chance) {
            return $rarete;
        }
        $nombre -= $chance;
    }
    // Petite erreur d'arrondi possible avec les décimales : on donne la dernière rareté autorisée
    // (array_key_last() n'existe qu'à partir de PHP 7.3, on fait sans pour rester compatible)
    $raretes_autorisees = array_keys($autorisees);
    return end($raretes_autorisees);
}

// Réserve de boosters gratuits de l'accueil.
// On ne stocke que le nombre de boosters et l'heure de départ de la recharge en cours :
// à chaque visite, on ajoute les boosters gagnés depuis (1 toutes les MINUTES_RECHARGE_BOOSTER minutes).
// Retourne ['nb' => boosters disponibles, 'secondes' => temps avant le prochain (0 si la réserve est pleine)].
// À appeler dans une transaction si on veut ensuite retirer un booster (FOR UPDATE bloque la ligne).
function reserve_boosters($db, $user_id)
{
    $req = mysqli_prepare($db, 'SELECT boosters_reserve, boosters_recharge FROM users WHERE id = ? FOR UPDATE');
    mysqli_stmt_bind_param($req, 'i', $user_id);
    mysqli_stmt_execute($req);
    $ligne = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    if (!$ligne) {
        return ['nb' => 0, 'secondes' => 0];
    }

    $duree = MINUTES_RECHARGE_BOOSTER * 60;
    $nb = (int) $ligne['boosters_reserve'];
    $depart = time();
    if ($ligne['boosters_recharge'] !== null) {
        $depart = strtotime($ligne['boosters_recharge']);
    }

    if ($nb < RESERVE_BOOSTERS_MAX) {
        $gagnes = intdiv(max(0, time() - $depart), $duree);
        $nb = $nb + $gagnes;
        $depart = $depart + $gagnes * $duree;
    }
    // Réserve pleine : la recharge est en pause, elle repartira quand on ouvrira un booster
    if ($nb >= RESERVE_BOOSTERS_MAX) {
        $nb = RESERVE_BOOSTERS_MAX;
        $depart = time();
    }

    $date_depart = date('Y-m-d H:i:s', $depart);
    $req = mysqli_prepare($db, 'UPDATE users SET boosters_reserve = ?, boosters_recharge = ? WHERE id = ?');
    mysqli_stmt_bind_param($req, 'isi', $nb, $date_depart, $user_id);
    mysqli_stmt_execute($req);

    $secondes = 0;
    if ($nb < RESERVE_BOOSTERS_MAX) {
        $secondes = $depart + $duree - time();
    }
    return ['nb' => $nb, 'secondes' => $secondes];
}

// Ouvrir un booster pour un joueur : tire $nb cartes, les ajoute à sa collection et les retourne.
//   $categorie_id = 0 : toutes les cartes, sinon seulement les cartes de cette catégorie (booster à thème)
//   La dernière carte du booster est garantie au moins de rareté $rarete_garantie.
//
// Anti-malchance (pity) : chaque joueur a deux compteurs de BOOSTERS ouverts sans chance.
//   - pity_legendarius : boosters ouverts depuis la dernière Legendarius (ou mieux)
//   - pity_mythicus    : boosters ouverts depuis la dernière Mythicus (ou mieux)
//   Dans le PITY_LEGENDARIUS-ième booster sans Legendarius, la dernière carte est forcément Legendarius.
//   Dans le PITY_MYTHICUS-ième booster sans Mythicus, la dernière carte est forcément Mythicus.
//   Les cartes forcées par l'anti-malchance ont $carte['pity'] = true.
function ouvrir_booster($db, $user_id, $nb, $categorie_id, $rarete_garantie)
{
    $raretes = liste_raretes();
    $rang_legendarius = array_search('Legendarius', $raretes, true);
    $rang_mythicus = array_search('Mythicus', $raretes, true);

    // Transaction : les compteurs du joueur sont bloqués pendant l'ouverture (FOR UPDATE)
    mysqli_begin_transaction($db);
    $req = mysqli_prepare($db, 'SELECT pity_legendarius, pity_mythicus FROM users WHERE id = ? FOR UPDATE');
    mysqli_stmt_bind_param($req, 'i', $user_id);
    mysqli_stmt_execute($req);
    $compteurs = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    $pity_legendarius = (int) $compteurs['pity_legendarius'];
    $pity_mythicus = (int) $compteurs['pity_mythicus'];

    // Ce booster est-il celui où l'anti-malchance se déclenche ?
    $rang_garantie = array_search($rarete_garantie, $raretes, true);
    $rarete_forcee = '';
    if ($pity_mythicus + 1 >= PITY_MYTHICUS && $rang_garantie < $rang_mythicus) {
        $rarete_forcee = 'Mythicus';
    } elseif ($pity_legendarius + 1 >= PITY_LEGENDARIUS && $rang_garantie < $rang_legendarius) {
        $rarete_forcee = 'Legendarius';
    }

    $cartes = [];
    $meilleur_rang = 0; // meilleure rareté obtenue dans ce booster
    for ($i = 0; $i < $nb; $i++) {
        $rarete_min = 'Vulgaris';
        if ($i === $nb - 1) {
            $rarete_min = $rarete_garantie;
        }

        // Dernière carte du booster : l'anti-malchance la force si besoin
        // (sauf si une carte aussi rare ou mieux est déjà sortie dans ce booster)
        $force = false;
        if ($i === $nb - 1 && $rarete_forcee !== '' && $meilleur_rang < array_search($rarete_forcee, $raretes, true)) {
            $rarete = $rarete_forcee;
            $force = true;
        } else {
            $rarete = tirer_rarete($rarete_min);
        }

        // On cherche une carte de cette rareté (dans la catégorie si besoin)
        if ($categorie_id > 0) {
            $req = mysqli_prepare($db, 'SELECT cartes.* FROM cartes
                INNER JOIN carte_categorie ON carte_categorie.carte_id = cartes.id
                WHERE carte_categorie.categorie_id = ? AND cartes.rarete = ? ORDER BY RAND() LIMIT 1');
            mysqli_stmt_bind_param($req, 'is', $categorie_id, $rarete);
        } else {
            $req = mysqli_prepare($db, 'SELECT * FROM cartes WHERE rarete = ? ORDER BY RAND() LIMIT 1');
            mysqli_stmt_bind_param($req, 's', $rarete);
        }
        mysqli_stmt_execute($req);
        $carte = mysqli_fetch_assoc(mysqli_stmt_get_result($req));

        // Pas de carte de cette rareté : on prend n'importe quelle carte (de la catégorie)
        if (!$carte) {
            if ($categorie_id > 0) {
                $req = mysqli_prepare($db, 'SELECT cartes.* FROM cartes
                    INNER JOIN carte_categorie ON carte_categorie.carte_id = cartes.id
                    WHERE carte_categorie.categorie_id = ? ORDER BY RAND() LIMIT 1');
                mysqli_stmt_bind_param($req, 'i', $categorie_id);
                mysqli_stmt_execute($req);
                $carte = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
            } else {
                $carte = mysqli_fetch_assoc(mysqli_query($db, 'SELECT * FROM cartes ORDER BY RAND() LIMIT 1'));
            }
        }
        if (!$carte) {
            break; // aucune carte dans la base
        }

        $rang_obtenu = array_search($carte['rarete'], $raretes, true);
        if ($rang_obtenu > $meilleur_rang) {
            $meilleur_rang = $rang_obtenu;
        }

        $carte['numero'] = ajouter_carte($db, $user_id, $carte['id']);

        $req = mysqli_prepare($db, 'INSERT INTO tirages (user_id, carte_id) VALUES (?, ?)');
        mysqli_stmt_bind_param($req, 'ii', $user_id, $carte['id']);
        mysqli_stmt_execute($req);

        $carte['pity'] = $force && $carte['rarete'] === $rarete;
        $cartes[] = $carte;
    }

    // Mise à jour des compteurs selon la meilleure rareté VRAIMENT obtenue dans ce booster
    // (si un booster à thème n'a pas la rareté forcée, le compteur continue jusqu'au prochain booster)
    if (count($cartes) > 0) {
        if ($meilleur_rang >= $rang_legendarius) {
            $pity_legendarius = 0;
        } else {
            $pity_legendarius = $pity_legendarius + 1;
        }
        if ($meilleur_rang >= $rang_mythicus) {
            $pity_mythicus = 0;
        } else {
            $pity_mythicus = $pity_mythicus + 1;
        }
    }

    $req = mysqli_prepare($db, 'UPDATE users SET pity_legendarius = ?, pity_mythicus = ? WHERE id = ?');
    mysqli_stmt_bind_param($req, 'iii', $pity_legendarius, $pity_mythicus, $user_id);
    mysqli_stmt_execute($req);
    mysqli_commit($db);

    return $cartes;
}

// Compteurs anti-malchance d'un joueur : combien de boosters avant la garantie (1 = le prochain)
// Retourne ['legendarius' => boosters restants, 'mythicus' => boosters restants]
function compteurs_pity($db, $user_id)
{
    $req = mysqli_prepare($db, 'SELECT pity_legendarius, pity_mythicus FROM users WHERE id = ?');
    mysqli_stmt_bind_param($req, 'i', $user_id);
    mysqli_stmt_execute($req);
    $ligne = mysqli_fetch_assoc(mysqli_stmt_get_result($req));
    return [
        'legendarius' => max(1, PITY_LEGENDARIUS - (int) $ligne['pity_legendarius']),
        'mythicus' => max(1, PITY_MYTHICUS - (int) $ligne['pity_mythicus']),
    ];
}

// Classement de tous les joueurs : chaque carte DIFFÉRENTE rapporte des points selon sa rareté.
// Retourne la liste triée (le 1er est le meilleur).
function classement_joueurs($db)
{
    // On construit le CASE à partir du tableau points_rarete() (valeurs fixes du code, pas de l'utilisateur)
    $case = 'CASE cartes.rarete';
    foreach (points_rarete() as $rarete => $points) {
        $case .= " WHEN '" . $rarete . "' THEN " . (int) $points;
    }
    $case .= ' ELSE 0 END';

    $sql = "SELECT users.id, users.pseudo,
                COALESCE(SUM($case), 0) AS points,
                COUNT(cartes.id) AS nb_cartes,
                COALESCE(SUM(CASE WHEN cartes.rarete IN ('Mythicus', 'Arcanus') THEN 1 ELSE 0 END), 0) AS nb_tres_rares
            FROM users
            LEFT JOIN collection ON collection.user_id = users.id
            LEFT JOIN cartes ON cartes.id = collection.carte_id
            WHERE users.role <> 'reserve'
            GROUP BY users.id, users.pseudo
            ORDER BY points DESC, nb_cartes DESC, users.id ASC";
    return mysqli_fetch_all(mysqli_query($db, $sql), MYSQLI_ASSOC);
}

// Afficher « il y a 5 min » à partir d'une date
function il_y_a($date)
{
    $secondes = time() - strtotime($date);
    if ($secondes < 60) {
        return 'à l\'instant';
    }
    if ($secondes < 3600) {
        return 'il y a ' . floor($secondes / 60) . ' min';
    }
    if ($secondes < 86400) {
        return 'il y a ' . floor($secondes / 3600) . ' h';
    }
    return 'il y a ' . floor($secondes / 86400) . ' j';
}

// Titre de page dans le style du site : « LA » en blanc et « BOUTIQUE » en bleu
function grand_titre($blanc, $bleu)
{
    return '<h1 class="grand-titre">' . e($blanc) . ' <span>' . e($bleu) . '</span></h1>';
}

// ---------- Cookies ----------

// Lire la liste des favoris (ids de cartes) dans le cookie "favoris"
function lire_favoris()
{
    if (!isset($_COOKIE['favoris']) || $_COOKIE['favoris'] === '') {
        return [];
    }
    $ids = [];
    foreach (explode(',', $_COOKIE['favoris']) as $morceau) {
        $id = (int) $morceau;
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    return array_values(array_unique($ids));
}

// Enregistrer la liste des favoris dans le cookie (valable 30 jours)
function enregistrer_favoris($ids)
{
    $valeur = implode(',', $ids);
    setcookie('favoris', $valeur, time() + 30 * 24 * 3600, '/');
    $_COOKIE['favoris'] = $valeur;
}

// Thème choisi (cookie "theme") : "sombre" (par défaut) ou "clair"
function theme_actuel()
{
    if (isset($_COOKIE['theme']) && $_COOKIE['theme'] === 'clair') {
        return 'clair';
    }
    return 'sombre'; // thème sombre par défaut
}
