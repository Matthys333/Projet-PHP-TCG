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
//             'renommer' => ['Nom AniList' => 'Nom sur la carte'] pour corriger un nom,
//             'exclure_oeuvres' => [numéros AniList] pour écarter une œuvre liée qui n'est pas le même univers
//             (exemple : Fire Force est relié à Soul Eater sur AniList).
// - source "fandom" : wiki Fandom (https://NOM.fandom.com). On donne la liste des personnages,
//   du plus important au moins important, avec le titre exact de leur page sur le wiki.
//   Pour afficher un autre nom sur la carte : 'Titre de la page' => 'Nom sur la carte'.
//   Si une page n'existe pas ou n'a pas d'image, le personnage suivant de la liste prend sa place
//   (on peut donc donner plus de 15 personnages, en réserve).
//   Pour un wiki qui n'a pas une adresse en NOM.fandom.com (wiki en français, autre site),
//   on donne 'site' à la place de 'wiki' : 'site' => 'leslegendaires.fandom.com/fr'.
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

    // ----- Univers ajoutés depuis le tableau Univers.ods -----
    ['nom' => 'Phineas & Ferb', 'source' => 'fandom', 'wiki' => 'phineasandferb', 'personnages' => [
        'Phineas Flynn', 'Ferb Fletcher', "Perry the Platypus" => "Perry l'ornithorynque", 'Heinz Doofenshmirtz' => 'Dr Doofenshmirtz',
        'Candace Flynn', 'Isabella Garcia-Shapiro', 'Major Monogram', 'Buford Van Stomm', 'Baljeet Tjinder',
        'Vanessa Doofenshmirtz', 'Jeremy Johnson', 'Linda Flynn-Fletcher', 'Lawrence Fletcher', 'Carl Karl',
        'Stacy Hirano', 'Norm', 'Irving Du Bois', 'Suzy Johnson',
    ]],
    ['nom' => 'Winx', 'source' => 'fandom', 'wiki' => 'winx', 'personnages' => [
        'Bloom', 'Stella', 'Flora', 'Musa', 'Tecna', 'Aisha', 'Icy', 'Darcy', 'Stormy', 'Sky', 'Valtor', 'Roxy',
        'Brandon', 'Daphne', 'Faragonda', 'Riven', 'Helia', 'Timmy', 'Nabu',
    ]],
    ['nom' => 'Umamusume', 'source' => 'anilist', 'id' => 98514],
    ['nom' => "Avatar : Le dernier maître de l'air", 'source' => 'fandom', 'wiki' => 'avatar', 'personnages' => [
        'Aang', 'Zuko', 'Katara', 'Sokka', 'Toph Beifong', 'Iroh', 'Azula', 'Appa', 'Ozai', 'Momo', 'Suki', 'Ty Lee',
        'Mai', 'Roku', 'Jet', 'Zhao', 'Kyoshi', 'Bumi (King of Omashu)' => 'Bumi',
    ]],
    ['nom' => 'Arrête de me chauffer Nagatoro', 'source' => 'anilist', 'id' => 100664, 'renommer' => [
        'Hachiouji' => 'Mme Hachiouji', 'Fuuki Iinchou' => 'Présidente du comité de discipline',
    ]],
    ['nom' => 'Hellsing', 'source' => 'anilist', 'id' => 30267, 'renommer' => [
        'Integra Fairbrook Wingates Hellsing' => 'Integra Hellsing', 'Taii' => 'Le Capitaine', 'The Major' => 'Le Major',
    ]],
    ['nom' => 'Avatar (film)', 'source' => 'fandom', 'wiki' => 'james-camerons-avatar', 'personnages' => [
        'Jake Sully', 'Neytiri', 'Miles Quaritch', 'Kiri', 'Grace Augustine', 'Neteyam', "Lo'ak", 'Spider',
        'Tuktirey', 'Tonowari', 'Ronal', "Tsu'tey", "Mo'at", 'Eytukan', 'Payakan', 'Norm Spellman', 'Trudy Chacón',
    ]],
    ['nom' => 'Centuria', 'source' => 'anilist', 'id' => 176740],
    ['nom' => 'Black Clover', 'source' => 'anilist', 'id' => 86123],
    ['nom' => 'Dan Da Dan', 'source' => 'anilist', 'id' => 132029],
    ['nom' => 'Call The Night', 'source' => 'anilist', 'id' => 111233],
    ['nom' => 'Les Légendaires', 'source' => 'fandom', 'site' => 'leslegendaires.fandom.com/fr', 'personnages' => [
        'Danaël', 'Jadina', 'Gryf', 'Shimy', 'Razzia', 'Darkhell', 'Ténébris', 'Halan', 'Abyss', 'Kalandre',
        'Artémus', 'Élysio', 'Anathos', 'Toopie', 'Kalisto Vangelis' => 'Vangelis',
    ]],
    // Fire Force est relié à Soul Eater (même auteur, même monde) : on écarte les personnages de Soul Eater
    ['nom' => 'Fire Force', 'source' => 'anilist', 'id' => 86310, 'exclure_oeuvres' => [30908, 3588, 53661, 20547]],
    ['nom' => 'Attack On Titans', 'source' => 'anilist', 'id' => 53390, 'renommer' => ['Zeke' => 'Zeke Yeager']],
    ['nom' => 'Saint Seiya', 'source' => 'anilist', 'id' => 1254],
    // Dragon Ball : les noms connus en France
    ['nom' => 'Dragon Ball', 'source' => 'anilist', 'id' => 30042, 'renommer' => [
        'Gokuu Son' => 'Son Goku', 'Gohan Son' => 'Son Gohan', 'Goten Son' => 'Son Goten', 'Freeza' => 'Freezer',
        'Jinzouningen 18-gou' => 'C-18', 'Kuririn' => 'Krilin', 'Muten Roushi' => 'Tortue Géniale', 'Majin Boo' => 'Boo',
    ]],
    ['nom' => 'Hunter X Hunter', 'source' => 'anilist', 'id' => 30026],
    // JoJo : sur AniList chaque partie est une œuvre à part, le wiki permet de mélanger toutes les parties
    ["nom" => "JoJo's Bizarre Adventure", 'source' => 'fandom', 'wiki' => 'jojo', 'personnages' => [
        'Jotaro Kujo', 'Dio Brando', 'Giorno Giovanna', 'Joseph Joestar', 'Josuke Higashikata', 'Jonathan Joestar',
        'Yoshikage Kira', 'Bruno Bucciarati', 'Jolyne Cujoh', 'Rohan Kishibe', 'Caesar Anthonio Zeppeli', 'Diavolo',
        'Enrico Pucci', 'Guido Mista', 'Johnny Joestar', 'Jean Pierre Polnareff', 'Noriaki Kakyoin', 'Gyro Zeppeli',
    ]],
    ['nom' => 'Marvel', 'source' => 'fandom', 'wiki' => 'marvelcinematicuniverse', 'personnages' => [
        'Iron Man', 'Spider-Man', 'Thanos', 'Captain America', 'Thor', 'Loki', 'Hulk', 'Black Widow', 'Doctor Strange',
        'Deadpool', 'Black Panther', 'Scarlet Witch', 'Wolverine', 'Star-Lord', 'Groot', 'Rocket Raccoon',
        'Captain Marvel', 'Hawkeye', 'Ant-Man',
    ]],
    // Kaeloo est une série française : on prend le wiki en français
    ['nom' => 'Kaeloo', 'source' => 'fandom', 'site' => 'kaeloo.fandom.com/fr', 'personnages' => [
        'Kaeloo', 'Mr Chat', 'Coin-Coin', 'Moignon', 'Pretty', 'Eugly', 'Olaf', 'Ursula',
    ]],
    ['nom' => 'Transformers', 'source' => 'fandom', 'wiki' => 'transformers', 'personnages' => [
        'Optimus Prime (G1)' => 'Optimus Prime', 'Megatron (G1)' => 'Megatron', 'Bumblebee (G1)' => 'Bumblebee',
        'Starscream (G1)' => 'Starscream', 'Unicron', 'Soundwave (G1)' => 'Soundwave', 'Grimlock (G1)' => 'Grimlock',
        'Shockwave (G1)' => 'Shockwave', 'Galvatron (G1)' => 'Galvatron', 'Jazz (G1)' => 'Jazz',
        'Ultra Magnus (G1)' => 'Ultra Magnus', 'Hot Rod (G1)' => 'Hot Rod', 'Ratchet (G1)' => 'Ratchet',
        'Ironhide (G1)' => 'Ironhide', 'Arcee (G1)' => 'Arcee', 'Wheeljack (G1)' => 'Wheeljack',
    ]],
    ['nom' => 'Slugterra', 'source' => 'fandom', 'wiki' => 'slugterra', 'personnages' => [
        'Eli Shane', 'Burpy', 'Dr. Blakk', 'Trixie Sting' => 'Trixie', 'Kord Zane', 'Pronto', 'Will Shane', 'Twist',
        'Junjie', 'Joules', 'Mario Bravado', 'Goon Doc',
    ]],
    ['nom' => 'Crash Bandicoot', 'source' => 'fandom', 'wiki' => 'crashbandicoot', 'personnages' => [
        'Crash Bandicoot', 'Neo Cortex', 'Coco Bandicoot', 'Aku Aku', 'Uka Uka', 'N. Tropy', 'Dingodile',
        'Tiny Tiger', 'N. Gin', 'Crunch Bandicoot', 'Nina Cortex', 'Tawna Bandicoot', 'Ripper Roo', 'Koala Kong',
        'Pinstripe Potoroo', 'Papu Papu', 'N. Brio', 'Fake Crash',
    ]],
    ['nom' => 'Zelda', 'source' => 'fandom', 'wiki' => 'zelda', 'personnages' => [
        'Link', 'Princess Zelda' => 'Zelda', 'Ganondorf', 'Midna', 'Ganon', 'Sheik', 'Impa', 'Skull Kid', 'Navi',
        'Mipha', 'Urbosa', 'Revali', 'Daruk', 'Ghirahim', 'Fi', 'Zant', 'Tingle', 'Groose', 'Ravio',
    ]],
    ['nom' => 'Devil May Cry', 'source' => 'fandom', 'wiki' => 'devilmaycry', 'personnages' => [
        'Dante', 'Vergil', 'Nero', 'Sparda', 'Lady', 'Trish', 'V', 'Mundus', 'Nico', 'Urizen', 'Arkham', 'Eva',
        'Kyrie', 'Lucia', 'Credo', 'Agnus', 'Sanctus', 'Griffon',
    ]],
    ['nom' => 'Fairy Tail', 'source' => 'anilist', 'id' => 6702],
    ['nom' => 'Sekiro', 'source' => 'fandom', 'wiki' => 'sekiro-shadows-die-twice', 'personnages' => [
        'Wolf', 'Isshin Ashina', 'Genichiro Ashina', 'Owl (Father)' => 'Owl', 'Lady Butterfly', 'Kuro, The Divine Heir' => 'Kuro',
        'Emma', 'Sculptor', 'Guardian Ape', 'Divine Dragon', 'Corrupted Monk', 'Gyoubu Masataka Oniwa' => 'Gyoubu Oniwa',
        'Hanbei the Undying', 'Divine Child of Rejuvenation' => 'Divine Child',
    ]],
    ['nom' => 'Beyblade Metal Fusion', 'source' => 'anilist', 'id' => 5962, 'renommer' => [
        'Ryuuga' => 'Ryuga', 'Ginga Hagane' => 'Gingka Hagane', 'Kyouya Tategami' => 'Kyoya Tategami',
        'Tsubasa Ootori' => 'Tsubasa Otori', 'Yuu Tendou' => 'Yu Tendo',
    ]],
    ["nom" => "Bob l'éponge", 'source' => 'fandom', 'wiki' => 'spongebob', 'personnages' => [
        "SpongeBob SquarePants (character)" => "Bob l'éponge", 'Patrick Star' => 'Patrick Étoile',
        'Squidward Tentacles' => 'Carlo Tentacule', 'Eugene H. Krabs' => 'M. Krabs', 'Sandy Cheeks' => 'Sandy Écureuil',
        'Sheldon J. Plankton' => 'Plankton', 'Gary the Snail' => 'Gary', 'Karen Plankton' => 'Karen', 'Mrs. Puff' => 'Mme Puff',
        'Pearl Krabs' => 'Perle Krabs', 'Mermaid Man', 'Barnacle Boy', 'Flying Dutchman' => 'Le Hollandais volant',
        'Larry the Lobster' => 'Larry le homard', 'King Neptune' => 'Le Roi Neptune', 'Squilliam Fancyson', 'Bubble Bass',
    ]],
    ['nom' => 'League Of Legends', 'source' => 'fandom', 'wiki' => 'leagueoflegends', 'personnages' => [
        'Ahri', 'Jinx', 'Yasuo', 'Lux', 'Teemo', 'Thresh', 'Lee Sin', 'Ezreal', 'Vi', 'Zed', 'Ekko', 'Caitlyn',
        'Viego', "Kai'Sa", 'Darius', 'Garen', 'Katarina', 'Aatrox', 'Yone',
    ]],
    // Deadlock (le jeu de Valve) : le wiki Fandom du jeu
    ['nom' => 'Deadlock', 'source' => 'fandom', 'wiki' => 'playdeadlock', 'personnages' => [
        'Haze', 'Lady Geist', 'Abrams', 'Seven', 'Infernus', 'Paradox', 'Lash', 'Dynamo', 'Grey Talon', 'McGinnis',
        'Viscous', 'Yamato', 'Shiv', 'Ivy',
    ]],
    ['nom' => 'Dr Stone', 'source' => 'anilist', 'id' => 98416],
    ['nom' => 'Soul Eater', 'source' => 'anilist', 'id' => 30908],
    ['nom' => 'Naruto', 'source' => 'anilist', 'id' => 30011, 'renommer' => ['Guy Might' => 'Might Guy']],
    ['nom' => 'Promised Neverland', 'source' => 'anilist', 'id' => 87423, 'renommer' => ['Ojisan' => 'Yugo']],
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
function personnages_anilist($id, $nombre, $ordre_nom = '', $renommer = [], $exclure_oeuvres = [])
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

    // On retire les œuvres liées qui ne font pas partie de l'univers
    $univers = array_values(array_diff($univers, $exclure_oeuvres));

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
function personnages_fandom($site, $liste, $nombre)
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

    $adresse = 'https://' . $site . '/api.php?action=query&format=json&redirects=1'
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

    // On garde l'ordre de la liste (= ordre de rareté), et les $nombre premiers trouvés
    $personnages = [];
    foreach ($noms as $titre => $nom) {
        if (isset($images[$titre]) && count($personnages) < $nombre) {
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
            $u['ordre_nom'] ?? '', $u['renommer'] ?? [], $u['exclure_oeuvres'] ?? []);
    } else {
        // Adresse du wiki : 'site' si elle est donnée, sinon NOM.fandom.com
        $site = isset($u['site']) ? $u['site'] : $u['wiki'] . '.fandom.com';
        $personnages = personnages_fandom($site, $u['personnages'], $nb_cartes_par_univers);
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
