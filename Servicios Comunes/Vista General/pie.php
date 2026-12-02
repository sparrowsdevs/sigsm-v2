<?php
/* Cierre común de las pantallas internas. Variables: $scriptsExtra (rutas absolutas). */
$scriptsExtra = $scriptsExtra ?? [];
?>
    </main>
</div>
<div class="aviso-flotante" id="aviso" role="status" aria-live="polite" hidden></div>
<script src="/Servicios%20Comunes/Vista%20General/assets/js/calendario.js?v=2.0.6"></script>
<script src="/Servicios%20Comunes/Vista%20General/assets/js/sigsm.js?v=2.0.6"></script>
<?php foreach ($scriptsExtra as $script): ?>
<script src="<?= esc($script) ?>?v=2.0.6"></script>
<?php endforeach; ?>
</body>
</html>
