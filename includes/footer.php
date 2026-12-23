</main>

<footer class="pied">
    <?= e(NOM_SITE) ?> · Projet PHP L2 Informatique · Université de Guyane · <?= date('Y') ?>
</footer>

<script>
// Cartes : légère inclinaison 3D et reflet qui suivent la souris
document.querySelectorAll('.carte-face').forEach(function (carte) {
    carte.addEventListener('mousemove', function (evenement) {
        var zone = carte.getBoundingClientRect();
        var x = (evenement.clientX - zone.left) / zone.width;   // de 0 (gauche) à 1 (droite)
        var y = (evenement.clientY - zone.top) / zone.height;   // de 0 (haut) à 1 (bas)
        carte.style.setProperty('--ry', ((x - 0.5) * 16) + 'deg');
        carte.style.setProperty('--rx', ((0.5 - y) * 16) + 'deg');
        carte.style.setProperty('--mx', (x * 100) + '%');
        carte.style.setProperty('--my', (y * 100) + '%');
    });
    carte.addEventListener('mouseleave', function () {
        carte.style.setProperty('--rx', '0deg');
        carte.style.setProperty('--ry', '0deg');
        carte.style.setProperty('--mx', '50%');
        carte.style.setProperty('--my', '50%');
    });
});
</script>

</body>
</html>
