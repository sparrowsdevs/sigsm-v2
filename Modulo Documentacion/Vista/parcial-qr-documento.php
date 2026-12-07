<?php
/* 2.0.7 — Ventana «Mostrar QR» de un documento (la completa assets/js/qr-documento.js con los datos del botón). */
if (!class_exists('Parametros', false)) { // abierto directo por URL: no es una página
    http_response_code(404);
    exit;
}
?>
<div class="qrdoc-fondo" id="modalQrDocumento" data-institucion="<?= htmlspecialchars(Parametros::institucion(), ENT_QUOTES, 'UTF-8') ?>" hidden>
    <div class="qrdoc-caja" role="dialog" aria-modal="true" aria-labelledby="qrdocTitulo">
        <div class="qrdoc-cabecera">
            <h2 id="qrdocTitulo">Código QR del documento</h2>
            <button type="button" class="qrdoc-cerrar" data-qrdoc-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button>
        </div>
        <p class="qrdoc-documento" id="qrdocDocumento"></p>
        <div class="qrdoc-lienzo" id="qrdocLienzo" role="img" aria-label="Código QR"></div>
        <p class="qrdoc-instruccion">Escanee este código con la cámara de su teléfono para ver o descargar este documento. El enlace abre solamente este documento.</p>
        <p class="qrdoc-aviso" id="qrdocAviso" hidden></p>
        <div class="qrdoc-acciones">
            <button type="button" class="qrdoc-boton" id="qrdocDescargar"><span class="material-symbols-outlined">download</span> Descargar QR</button>
            <a class="qrdoc-boton" id="qrdocAbrir" href="#" target="_blank" rel="noopener noreferrer"><span class="material-symbols-outlined">open_in_new</span> Abrir enlace</a>
            <button type="button" class="qrdoc-boton qrdoc-principal" data-qrdoc-cerrar>Listo</button>
        </div>
    </div>
</div>
