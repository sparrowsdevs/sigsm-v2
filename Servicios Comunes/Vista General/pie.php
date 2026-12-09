<?php
/* Cierre común de las pantallas internas. Variables: $scriptsExtra (rutas absolutas). */
if (get_included_files()[0] === __FILE__) { // abierto directo por URL: no es una página
    http_response_code(404);
    exit;
}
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
