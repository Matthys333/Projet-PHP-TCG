<?php
// Affiche les cartes qu'on vient d'obtenir dans un booster.
// Il faut que la variable $cartes_obtenues existe avant d'inclure ce fichier.
if (isset($cartes_obtenues) && count($cartes_obtenues) > 0):

    $raretes = liste_raretes();

    // Les cartes sont affichées de la moins rare à la plus rare (pour tous les boosters).
    // À rareté égale, elles gardent l'ordre du tirage.
    foreach ($cartes_obtenues as $i => $carte) {
        $cartes_obtenues[$i]['ordre_tirage'] = $i;
    }
    usort($cartes_obtenues, function ($a, $b) use ($raretes) {
        $ecart = array_search($a['rarete'], $raretes, true) - array_search($b['rarete'], $raretes, true);
        return $ecart !== 0 ? $ecart : $a['ordre_tirage'] - $b['ordre_tirage'];
    });

    // Cartes Legendarius ou plus : elles sont d'abord révélées une par une avec une animation.
    // Niveau 1 = Legendarius, 2 = Mythicus, 3 = Arcanus (l'animation est plus forte à chaque niveau).
    $rang_legendarius = array_search('Legendarius', $raretes, true);
    $revelations = [];
    foreach ($cartes_obtenues as $carte) {
        $rang = array_search($carte['rarete'], $raretes, true);
        if ($rang >= $rang_legendarius) {
            $carte['niveau'] = $rang - $rang_legendarius + 1;
            $revelations[] = $carte;
        }
    }
?>

<?php if (count($revelations) > 0): ?>
<?php
// Une main dessinée en SVG (la main droite est la même, retournée en CSS)
$main_svg = '<svg viewBox="0 0 100 130" aria-hidden="true">
    <path class="manche" d="M0 92 L30 80 L46 130 L0 130 Z"/>
    <g class="peau">
        <rect x="36" y="16" width="44" height="13" rx="6.5"/>
        <rect x="36" y="31" width="49" height="13" rx="6.5"/>
        <rect x="36" y="46" width="47" height="13" rx="6.5"/>
        <rect x="36" y="61" width="40" height="12" rx="6"/>
        <path d="M14 98 C5 78 9 40 23 21 C30 12 44 13 47 25 L50 76 C50 90 42 99 31 101 Z"/>
        <path d="M33 93 C43 81 60 81 77 85 C85 87 85 97 77 98 C64 99 50 101 40 105 Z"/>
    </g>
</svg>';
?>
<div class="ecran-revelation" id="ecran-revelation">
    <div class="revelation-fond"></div>
    <button type="button" class="btn-sombre petit revelation-passer" id="revelation-passer">Passer ⏭</button>

    <!-- Le paquet de cartes tenu par deux mains, en bas de l'écran -->
    <div class="revelation-paquet" id="revelation-paquet">
        <?php for ($i = 0; $i < 12; $i++): ?>
            <div class="paquet-carte"></div>
        <?php endfor; ?>
        <div class="main main-gauche"><?= $main_svg ?></div>
        <div class="main main-droite"><?= $main_svg ?></div>
    </div>

    <?php foreach ($revelations as $numero => $carte): ?>
        <div class="revelation-etape niveau-<?= $carte['niveau'] ?>" data-niveau="<?= $carte['niveau'] ?>">
            <div class="revelation-rayons"></div>
            <div class="revelation-onde"></div>
            <div class="revelation-particules"></div>

            <div class="revelation-carte">
                <div class="revelation-tremble">
                    <div class="revelation-aura"></div>
                    <div class="revelation-dos">
                        <img src="images/logo.svg" alt="">
                    </div>
                    <div class="revelation-face">
                        <?= face_carte($carte, '', false, !empty($carte['pity']) ? '🍀 Anti-malchance' : '') ?>
                    </div>
                </div>
            </div>

            <div class="revelation-texte">
                <p class="revelation-rarete r-<?= e(strtolower($carte['rarete'])) ?>"><?= e($carte['rarete']) ?> !</p>
                <p class="revelation-nom"><?= e($carte['nom']) ?></p>
                <button type="button" class="btn-blanc revelation-suivant">
                    <?= $numero < count($revelations) - 1 ? 'Carte suivante' : 'Voir toutes mes cartes' ?>
                </button>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="revelation-flash"></div>
</div>
<?php endif; ?>

<div class="bloc text-center">
    <?php if (isset($nb_ouverts) && $nb_ouverts > 1): ?>
        <p class="sur-titre"><?= $nb_ouverts ?> boosters ouverts</p>
    <?php else: ?>
        <p class="sur-titre">Booster ouvert</p>
    <?php endif; ?>
    <h2 class="titre-bloc mb-4">Tu as obtenu <?= count($cartes_obtenues) ?> cartes</h2>
    <div class="grille-cartes" style="max-width: 1000px; margin: 0 auto;">
        <?php foreach ($cartes_obtenues as $carte): ?>
            <div class="tcg-carte apparition brille-<?= e(strtolower($carte['rarete'])) ?>">
                <?= face_carte($carte, 'carte.php?id=' . $carte['id'], false, !empty($carte['pity']) ? '🍀 Anti-malchance' : '') ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php if (count($revelations) > 0): ?>
<script>
// Révélation des cartes rares, comme une petite vidéo :
// 1. deux mains battent le paquet, 2. une carte est envoyée face cachée au centre,
// 3. une aura de la couleur de la rareté apparaît, 4. la carte tremble (plus fort selon la rareté),
// 5. la carte se retourne.
(function () {
    var ecran = document.getElementById('ecran-revelation');
    var paquet = document.getElementById('revelation-paquet');
    var cartesPaquet = paquet.querySelectorAll('.paquet-carte');
    var mainGauche = paquet.querySelector('.main-gauche');
    var mainDroite = paquet.querySelector('.main-droite');
    var etapes = ecran.querySelectorAll('.revelation-etape');
    var flash = ecran.querySelector('.revelation-flash');
    var position = 0;
    var minuteurs = [];
    var moinsDeMouvements = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // setTimeout qu'on peut tous annuler d'un coup (bouton Passer, clic sur la carte)
    function plusTard(fonction, delai) {
        minuteurs.push(setTimeout(fonction, delai));
    }
    function annulerTout() {
        minuteurs.forEach(clearTimeout);
        minuteurs = [];
    }

    // Petit raccourci pour animer un élément (Web Animations, intégré au navigateur)
    function animer(element, transformation, duree, delai) {
        element.animate([{ transform: transformation }], {
            duration: duree, delay: delai || 0, fill: 'forwards', easing: 'ease-in-out'
        });
    }

    // Remet le paquet bien en tas
    function empiler() {
        cartesPaquet.forEach(function (carte, i) {
            carte.style.zIndex = i;
            animer(carte, 'translate(0, ' + (-i) + 'px)', 120);
        });
    }

    // Un battage "à l'américaine" : on coupe le paquet en deux, puis les cartes
    // retombent au centre une par une, en alternant main gauche et main droite.
    // Renvoie la durée totale en millisecondes.
    function battre(debut) {
        var moitie = cartesPaquet.length / 2;
        var ecart = 58;
        var t = debut;
        // Couper en deux
        plusTard(function () {
            cartesPaquet.forEach(function (carte, i) {
                var gauche = i < moitie;
                animer(carte, 'translate(' + (gauche ? -ecart : ecart) + 'px, ' + (-(i % moitie)) + 'px) rotate(' + (gauche ? -10 : 10) + 'deg)', 260);
            });
            animer(mainGauche, 'translateX(' + (-ecart) + 'px) rotate(-8deg)', 260);
            animer(mainDroite, 'translateX(' + ecart + 'px) rotate(8deg)', 260);
        }, t);
        t += 300;
        // Les cartes retombent en alternant
        for (var j = 0; j < moitie; j++) {
            [j, j + moitie].forEach(function (indice, k) {
                var rang = j * 2 + k;
                plusTard(function () {
                    var carte = cartesPaquet[indice];
                    carte.style.zIndex = 20 + rang;
                    animer(carte, 'translate(0, ' + (-rang) + 'px) rotate(' + (Math.random() * 6 - 3) + 'deg)', 140);
                }, t + rang * 40);
            });
        }
        t += cartesPaquet.length * 40 + 140;
        // Les mains reviennent et resserrent le paquet
        plusTard(function () {
            animer(mainGauche, 'none', 200);
            animer(mainDroite, 'none', 200);
            empiler();
        }, t);
        return t + 220 - debut;
    }

    // La carte part du haut du paquet et arrive au centre, face cachée
    function distribuer(etape) {
        var carte = etape.querySelector('.revelation-carte');
        var depart = paquet.getBoundingClientRect();
        var arrivee = carte.getBoundingClientRect();
        var dx = (depart.left + depart.width / 2) - (arrivee.left + arrivee.width / 2);
        var dy = (depart.top + depart.height / 2) - (arrivee.top + arrivee.height / 2);
        var echelle = depart.width / arrivee.width;
        // la main droite pousse la carte
        mainDroite.animate([{ transform: 'none' }, { transform: 'translate(-14px, -10px) rotate(-12deg)' }, { transform: 'none' }], { duration: 350 });
        carte.animate([
            { transform: 'translate(' + dx + 'px, ' + dy + 'px) scale(' + echelle + ') rotate(-30deg)', opacity: 1 },
            { transform: 'translate(0, 0) scale(1) rotate(0deg)', opacity: 1 }
        ], { duration: 650, easing: 'cubic-bezier(0.2, 0.8, 0.3, 1)', fill: 'both' });
        etape.classList.add('distribuee');
    }

    // Petites étincelles qui partent dans toutes les directions
    function lancerParticules(etape, niveau) {
        var zone = etape.querySelector('.revelation-particules');
        var nombre = [0, 18, 36, 70][niveau];
        for (var i = 0; i < nombre; i++) {
            var p = document.createElement('span');
            var angle = Math.random() * 2 * Math.PI;
            var distance = 120 + Math.random() * (140 + niveau * 90);
            p.style.setProperty('--x', Math.cos(angle) * distance + 'px');
            p.style.setProperty('--y', Math.sin(angle) * distance + 'px');
            p.style.setProperty('--taille', (3 + Math.random() * (3 + niveau * 2)) + 'px');
            p.style.animationDelay = (Math.random() * 0.25) + 's';
            zone.appendChild(p);
        }
    }

    function retourner(etape) {
        var niveau = parseInt(etape.dataset.niveau, 10);
        annulerTout();
        etape.classList.remove('tremble-1', 'tremble-2', 'tremble-3');
        etape.classList.add('distribuee', 'aura', 'revelee');
        paquet.classList.add('cache');
        lancerParticules(etape, niveau);
        if (niveau === 3) {
            // Arcanus : grand flash blanc et bleu
            flash.classList.remove('actif');
            void flash.offsetWidth; // relance l'animation
            flash.classList.add('actif');
        }
    }

    function montrer(index) {
        annulerTout();
        etapes.forEach(function (etape) {
            etape.classList.remove('active');
        });
        if (index >= etapes.length) {
            fermer();
            return;
        }
        var etape = etapes[index];
        var niveau = parseInt(etape.dataset.niveau, 10);
        etape.classList.add('active');
        paquet.classList.remove('cache');

        var t = 300;
        if (!moinsDeMouvements) {
            // Deux battages pour la première carte, un seul pour les suivantes
            t += battre(t);
            if (index === 0) {
                t += battre(t);
            }
        }
        plusTard(function () { distribuer(etape); }, t);
        t += 750;
        plusTard(function () { paquet.classList.add('cache'); }, t);

        // L'aura apparaît...
        plusTard(function () { etape.classList.add('aura'); }, t);
        t += 700;
        // ... puis la carte tremble : un palier de plus à chaque rareté
        // (Legendarius : léger, Mythicus : léger puis moyen, Arcanus : léger, moyen puis fort)
        if (!moinsDeMouvements) {
            for (var palier = 1; palier <= niveau; palier++) {
                (function (p) {
                    plusTard(function () {
                        etape.classList.remove('tremble-1', 'tremble-2', 'tremble-3');
                        etape.classList.add('tremble-' + p);
                    }, t);
                })(palier);
                t += 750;
            }
        }
        plusTard(function () { retourner(etape); }, t);
    }

    function fermer() {
        annulerTout();
        ecran.classList.add('fermeture');
        setTimeout(function () {
            ecran.remove();
            document.body.classList.remove('sans-defilement');
        }, 400);
    }

    ecran.querySelectorAll('.revelation-suivant').forEach(function (bouton) {
        bouton.addEventListener('click', function () {
            position++;
            montrer(position);
        });
    });
    // Un clic sur la carte (ou sur le paquet) retourne la carte tout de suite
    etapes.forEach(function (etape) {
        etape.querySelector('.revelation-carte').addEventListener('click', function () {
            if (etape.classList.contains('active') && !etape.classList.contains('revelee')) {
                retourner(etape);
            }
        });
    });
    paquet.addEventListener('click', function () {
        var etape = etapes[position];
        if (etape && !etape.classList.contains('revelee')) {
            retourner(etape);
        }
    });
    document.getElementById('revelation-passer').addEventListener('click', fermer);

    // L'écran est placé directement dans <body> pour passer au-dessus de tout le site
    document.body.appendChild(ecran);
    document.body.classList.add('sans-defilement');
    empiler();
    montrer(0);
})();
</script>
<?php endif; ?>

<?php endif; ?>
