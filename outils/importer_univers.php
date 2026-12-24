<?php
// Outil : crée automatiquement des cartes à partir d'univers (animes, jeux, séries).
//
// Ce n'est PAS une page du site : on le lance une fois, dans un terminal, depuis le dossier du projet :
//     php outils/importer_univers.php                      (tous les univers)
//     php outils/importer_univers.php "One Piece"          (un seul univers)
//
// Pour chaque univers, le script :
//   1. récupère les personnages les plus populaires (API AniList ou wiki Fandom) ;
//   2. télécharge leur image dans images/cartes/ ;
//   3. choisit la rareté selon la popularité (le plus populaire = le plus rare) ;
//   4. ajoute les cartes dans data/cartes.json, avec une catégorie au nom de l'univers.
// Ensuite, il suffit d'ouvrir install.php : il ajoute à la base les cartes qui n'y sont pas encore.
//
// On peut relancer le script : les cartes déjà présentes dans data/cartes.json ne sont pas ajoutées deux fois.

// Sécurité : interdit de lancer ce fichier depuis le navigateur
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script se lance uniquement dans un terminal.');
}

// ---------------------------------------------------------------------------
// Réglages
// ---------------------------------------------------------------------------

// Nombre de cartes par univers
$nb_cartes_par_univers = 15;

// Raretés données dans l'ordre de popularité, pour 15 cartes :
// le personnage le plus populaire est Arcanus, les 3 derniers sont Vulgaris.
// (avec un autre nombre de cartes, l'échelle est étirée ou resserrée automatiquement)
$echelle_raretes = [
    'Arcanus',
    'Mythicus',
    'Legendarius', 'Legendarius',
    'Eximius', 'Eximius',
    'Rarus', 'Rarus', 'Rarus',
    'Insolitus', 'Insolitus', 'Insolitus',
    'Vulgaris', 'Vulgaris', 'Vulgaris',
];

// Les univers.
// - source "anilist" : animes et mangas. "id" est le numéro de l'œuvre sur anilist.co
//   (on le voit dans l'adresse : https://anilist.co/manga/30013 → 30013).
//   Les personnages sont triés automatiquement par nombre de fans. Ceux qui viennent surtout
//   d'une autre œuvre (caméos, narrateur...) sont écartés automatiquement.
//   Options : 'ordre_nom' => 'asiatique' pour écrire le nom de famille en premier, comme en japonais
//             et en coréen (Monkey D. Luffy, Cheon Yeo-Un),
//             'renommer' => ['Nom AniList' => 'Nom sur la carte'] pour corriger un nom.
// - source "fandom" : wiki Fandom (https://NOM.fandom.com). On donne la liste des personnages,
//   du plus important au moins important, avec le titre exact de leur page sur le wiki.
//   Pour afficher un autre nom sur la carte : 'Titre de la page' => 'Nom sur la carte'.
$univers = [
    ['nom' => 'Gravity Falls', 'source' => 'fandom', 'wiki' => 'gravityfalls', 'personnages' => [
        'Bill Cipher', 'Ford Pines', 'Stan Pines', 'Dipper Pines', 'Mabel Pines', 'Soos Ramirez',
        'Wendy Corduroy', 'Gideon Gleeful', 'Pacifica Northwest', 'Old Man McGucket', 'Waddles',
        'Robbie Valentino', 'Blendin Blandin', 'Candy Chiu', 'Grenda Grendinator' => 'Grenda',
    ]],
    ['nom' => 'Nano Machine', 'source' => 'anilist', 'id' => 120980, 'ordre_nom' => 'asiatique', 'renommer' => ['Agui' => 'Ark Wui']],
    ['nom' => 'Kaiju N°8', 'source' => 'anilist', 'id' => 153288, 'renommer' => [
        'Kaijuu Kyuu-gou' => 'Kaiju n°9', 'Kaijuu 10-gou' => 'Kaiju n°10',
    ]],
    ['nom' => 'Overlord', 'source' => 'anilist', 'id' => 20832],
    ['nom' => 'Gachiakuta', 'source' => 'anilist', 'id' => 144946],
    ['nom' => 'Gurren Lagann', 'source' => 'anilist', 'id' => 2001],
    ['nom' => 'Horimiya', 'source' => 'anilist', 'id' => 72451],
    ['nom' => "Les carnets de l'apothicaire", 'source' => 'anilist', 'id' => 99022, 'renommer' => ['Aaduo' => 'Ah-Duo']],
    ['nom' => 'Sonic', 'source' => 'fandom', 'wiki' => 'sonic', 'personnages' => [
        'Sonic the Hedgehog', 'Shadow the Hedgehog', 'Doctor Eggman', 'Miles "Tails" Prower' => 'Tails',
        'Knuckles the Echidna', 'Metal Sonic', 'Silver the Hedgehog', 'Amy Rose', 'Rouge the Bat',
        'Blaze the Cat', 'Chaos', 'E-123 Omega', 'Cream the Rabbit', 'Espio the Chameleon', 'Big the Cat',
    ]],
    ['nom' => 'One Piece', 'source' => 'anilist', 'id' => 30013, 'ordre_nom' => 'asiatique'],
    ['nom' => 'Elden Ring', 'source' => 'fandom', 'wiki' => 'eldenring', 'personnages' => [
        'Malenia, Blade of Miquella' => 'Malenia', 'Starscourge Radahn' => 'Radahn', 'Ranni the Witch' => 'Ranni',
        'Melina', 'Queen Marika the Eternal' => 'Marika', 'Morgott, the Omen King' => 'Morgott',
        'Messmer the Impaler' => 'Messmer', 'Rennala, Queen of the Full Moon' => 'Rennala',
        'Mohg, Lord of Blood' => 'Mohg', 'Godrick the Grafted' => 'Godrick', 'Blaidd the Half-Wolf' => 'Blaidd',
        'Rykard, Lord of Blasphemy' => 'Rykard', 'Alexander, Warrior Jar' => 'Alexander', 'Patches',
        'Sorceress Sellen' => 'Sellen',
    ]],
    ['nom' => 'Bleach', 'source' => 'anilist', 'id' => 30012, 'renommer' => [
        'Jirou Sakuranosuke Shunsui Kyouraku' => 'Shunsui Kyouraku',
    ]],
    ['nom' => 'The Last Of Us', 'source' => 'fandom', 'wiki' => 'thelastofus', 'personnages' => [
        'Ellie Williams' => 'Ellie', 'Joel Miller' => 'Joel', 'Abby Anderson' => 'Abby', 'Tommy Miller' => 'Tommy',
        'Tess Servopoulos' => 'Tess', 'Marlene', 'Riley Abel' => 'Riley', 'Dina', 'Lev', 'Bill', 'Henry', 'Sam',
        'Jesse', 'Yara', 'Owen Moore' => 'Owen',
    ]],
    // Tower Of God : la plupart des noms de la Tour s'écrivent à l'occidentale (Endorsi Jahad, Rak Wraithraiser),
    // on inverse seulement ceux qui suivent l'ordre coréen
    ['nom' => 'Tower Of God', 'source' => 'anilist', 'id' => 85143, 'renommer' => [
        'Aguero Agnis Khun' => 'Khun Aguero Agnis', 'Jin-Seong Ha' => 'Ha Jin-Seong', 'Wangnan Ja' => 'Ja Wangnan',
    ]],
    ['nom' => 'Wakfu', 'source' => 'fandom', 'wiki' => 'wakfu', 'personnages' => [
        'Yugo', 'Qilby', 'Adamaï', 'Amalia Sheran Sharm' => 'Amalia', 'Evangelyne',
        'Sir Percedal of Sadlygrove' => 'Tristepin Percedal', 'Ruel Stroud', 'Nox', 'Master Goultard' => 'Goultard',
        'Rubilax', 'Grougaloragran', 'Master Joris' => 'Joris', 'Az', 'Phaeris', 'Chibi',
    ]],
];

// ---------------------------------------------------------------------------
// Fonctions
// ---------------------------------------------------------------------------

// Télécharger une adresse (GET, ou POST si $contenu_json est donné). Renvoie le contenu, ou false.
function telecharger($adresse, $contenu_json = null)
{
    $options = [
        'method' => 'GET',
        'header' => "User-Agent: tcg-l2-importer\r\n",
        'timeout' => 30,
        'ignore_errors' => true,
    ];
    if ($contenu_json !== null) {
        $options['method'] = 'POST';
        $options['header'] .= "Content-Type: application/json\r\nAccept: application/json\r\n";
        $options['content'] = $contenu_json;
    }

    // On essaie jusqu'à 5 fois, en attendant de plus en plus longtemps entre deux essais :
    // AniList et les images de Fandom refusent les requêtes trop rapprochées (codes 429 et 403).
    for ($essai = 1; $essai <= 5; $essai++) {
        $contenu = @file_get_contents($adresse, false, stream_context_create(['http' => $options]));
        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s?/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }
        if ($contenu !== false && $code === 200) {
            return $contenu;
        }
        if ($code === 404) {
            return false; // inutile de réessayer
        }
        if ($code === 429) {
            echo "    (trop de requêtes, on attend une minute...)\n";
            sleep(60);
        } else {
            sleep(5 * $essai);
        }
    }
    return false;
}

// Personnages d'une œuvre AniList, du plus populaire au moins populaire
function personnages_anilist($id, $nombre, $ordre_nom = '', $renommer = [])
{
    // On demande plus de personnages que nécessaire, car certains seront écartés.
    // "relations" : les œuvres liées (anime, suites, films...) et leurs propres œuvres liées,
    // pour savoir quelles œuvres font partie du même univers.
    $requete = 'query ($id: Int) {
        Media(id: $id) {
            relations { nodes { id relations { nodes { id } } } }
            characters(sort: FAVOURITES_DESC, perPage: 40) {
                edges {
                    role
                    node {
                        name { full first middle last }
                        image { large }
                        media(sort: POPULARITY_DESC, perPage: 1) { nodes { id } }
                    }
                }
            }
        }
    }';
    $reponse = telecharger('https://graphql.anilist.co', json_encode(['query' => $requete, 'variables' => ['id' => $id]]));
    sleep(2); // on reste poli avec l'API

    $donnees = json_decode((string) $reponse, true);
    if (!isset($donnees['data']['Media']['characters']['edges'])) {
        return [];
    }
    $media = $donnees['data']['Media'];

    // Toutes les œuvres du même univers
    $univers = [$id];
    foreach ($media['relations']['nodes'] as $liee) {
        $univers[] = $liee['id'];
        foreach ($liee['relations']['nodes'] as $liee2) {
            $univers[] = $liee2['id'];
        }
    }

    $roles = ['MAIN' => 'Personnage principal', 'SUPPORTING' => 'Personnage secondaire', 'BACKGROUND' => 'Personnage'];
    $personnages = [];
    foreach ($media['characters']['edges'] as $lien) {
        $perso = $lien['node'];

        // L'œuvre où le personnage est le plus connu doit faire partie de l'univers
        // (sinon c'est un caméo, comme un personnage d'une autre série qui apparaît une fois)
        $oeuvre_principale = isset($perso['media']['nodes'][0]['id']) ? $perso['media']['nodes'][0]['id'] : 0;
        if (!in_array($oeuvre_principale, $univers, true)) {
            echo "    - écarté (vient d'une autre œuvre) : {$perso['name']['full']}\n";
            continue;
        }

        $nom = $perso['name']['full'];
        // Ordre asiatique (japonais, coréen) : nom de famille, deuxième prénom, prénom (Monkey D. Luffy)
        if ($ordre_nom === 'asiatique' && $perso['name']['last'] !== null && $perso['name']['last'] !== '') {
            $morceaux = [$perso['name']['last'], $perso['name']['middle'], $perso['name']['first']];
            $nom = trim(implode(' ', array_filter($morceaux, function ($m) {
                return $m !== null && $m !== '';
            })));
        }
        if (isset($renommer[$perso['name']['full']])) {
            $nom = $renommer[$perso['name']['full']];
        }

        $personnages[] = [
            'nom' => $nom,
            'image' => $perso['image']['large'],
            'role' => isset($roles[$lien['role']]) ? $roles[$lien['role']] : 'Personnage',
        ];
        if (count($personnages) >= $nombre) {
            break;
        }
    }
    return $personnages;
}

// Personnages d'un wiki Fandom, dans l'ordre de la liste donnée
function personnages_fandom($wiki, $liste)
{
    // On sépare les titres des pages et les noms à afficher
    $noms = [];
    foreach ($liste as $cle => $valeur) {
        if (is_int($cle)) {
            $noms[$valeur] = $valeur;
        } else {
            $noms[$cle] = $valeur;
        }
    }

    $adresse = 'https://' . $wiki . '.fandom.com/api.php?action=query&format=json&redirects=1'
        . '&prop=pageimages&piprop=thumbnail&pithumbsize=600&titles=' . urlencode(implode('|', array_keys($noms)));
    $donnees = json_decode((string) telecharger($adresse), true);
    if (!isset($donnees['query']['pages'])) {
        return [];
    }

    // Les redirections : si on a demandé "Blaidd", le wiki répond "Blaidd the Half-Wolf"
    $titre_demande = [];
    foreach ($donnees['query']['normalized'] ?? [] as $r) {
        $titre_demande[$r['to']] = $r['from'];
    }
    foreach ($donnees['query']['redirects'] ?? [] as $r) {
        $titre_demande[$r['to']] = $titre_demande[$r['from']] ?? $r['from'];
    }

    $images = [];
    foreach ($donnees['query']['pages'] as $page) {
        $demande = $titre_demande[$page['title']] ?? $page['title'];
        if (isset($page['missing'])) {
            echo "    ! page introuvable sur le wiki : $demande\n";
        } elseif (!isset($page['thumbnail']['source'])) {
            echo "    ! pas d'image pour : $demande\n";
        } else {
            $images[$demande] = $page['thumbnail']['source'];
        }
    }

    // On garde l'ordre de la liste (= ordre de rareté)
    $personnages = [];
    foreach ($noms as $titre => $nom) {
        if (isset($images[$titre])) {
            $personnages[] = ['nom' => $nom, 'image' => $images[$titre], 'role' => 'Personnage'];
        }
    }
    return $personnages;
}

// Transformer un texte en nom de fichier simple : "Kaiju N°8 - Kafka Hibino" → "kaiju-n-8-kafka-hibino"
function nom_fichier($texte)
{
    $accents = ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'À' => 'a', 'É' => 'e', 'È' => 'e'];
    $texte = strtolower(strtr($texte, $accents));
    $texte = preg_replace('/[^a-z0-9]+/', '-', $texte);
    return trim($texte, '-');
}

// ---------------------------------------------------------------------------
// Programme principal
// ---------------------------------------------------------------------------

$fichier_json = __DIR__ . '/../data/cartes.json';
$dossier_images = __DIR__ . '/../images/cartes/';

$cartes = json_decode(file_get_contents($fichier_json), true);
if (!is_array($cartes)) {
    exit("Erreur : impossible de lire data/cartes.json\n");
}

// Les cartes déjà présentes, pour ne pas les ajouter deux fois (clé = univers + nom)
$deja_la = [];
foreach ($cartes as $carte) {
    foreach ($carte['categories'] as $categorie) {
        $deja_la[$categorie . '|' . $carte['nom']] = true;
    }
}

// Un seul univers demandé ?
$filtre = $argv[1] ?? '';
$total_ajoutees = 0;

foreach ($univers as $u) {
    if ($filtre !== '' && strcasecmp($filtre, $u['nom']) !== 0) {
        continue;
    }
    echo "== {$u['nom']}\n";

    if ($u['source'] === 'anilist') {
        $personnages = personnages_anilist($u['id'], $nb_cartes_par_univers,
            $u['ordre_nom'] ?? '', $u['renommer'] ?? []);
    } else {
        $personnages = personnages_fandom($u['wiki'], array_slice($u['personnages'], 0, $nb_cartes_par_univers, true));
    }
    if (count($personnages) === 0) {
        echo "    ! aucun personnage récupéré (problème de connexion ou mauvais réglage)\n";
        continue;
    }

    $nb = count($personnages);
    foreach ($personnages as $rang => $perso) {
        // Rareté selon le rang : on étire l'échelle si le nombre de personnages est différent
        $position = (int) floor($rang * count($echelle_raretes) / $nb);
        $rarete = $echelle_raretes[$position];

        if (isset($deja_la[$u['nom'] . '|' . $perso['nom']])) {
            echo "    = {$perso['nom']} (déjà présente)\n";
            continue;
        }

        $image = telecharger($perso['image']);
        sleep(1); // une petite pause entre deux images
        $infos = $image !== false ? @getimagesizefromstring($image) : false;
        $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
        if ($infos === false || !isset($extensions[$infos[2]])) {
            echo "    ! image impossible à télécharger : {$perso['nom']} (relancer le script plus tard pour réessayer)\n";
            continue;
        }
        $fichier = nom_fichier($u['nom'] . ' ' . $perso['nom']) . '.' . $extensions[$infos[2]];
        file_put_contents($dossier_images . $fichier, $image);

        $cartes[] = [
            'nom' => $perso['nom'],
            'description' => $perso['role'] . ' de ' . $u['nom'],
            'rarete' => $rarete,
            'image' => $fichier,
            'categories' => [$u['nom']],
        ];
        $deja_la[$u['nom'] . '|' . $perso['nom']] = true;
        $total_ajoutees++;
        echo "    + {$perso['nom']} ($rarete)\n";
    }

    // On enregistre après chaque univers (si le script s'arrête, rien n'est perdu)
    // (même mise en forme que le fichier d'origine : 1 espace d'indentation au lieu de 4)
    $json = json_encode($cartes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $json = preg_replace_callback('/^( {4})+/m', function ($m) {
        return str_repeat(' ', strlen($m[0]) / 4);
    }, $json);
    file_put_contents($fichier_json, $json . "\n");
}

echo "\n$total_ajoutees carte(s) ajoutée(s) dans data/cartes.json.\n";
echo "Pour les mettre dans la base : ouvrir install.php (les nouvelles cartes y sont ajoutées).\n";
