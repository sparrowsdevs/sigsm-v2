# Registro de versiones: S.I.G.S.M. V2

Repositorio: `sparrowsdevs/sigsm-v2`. `main` es la última versión estable. Cada versión se desarrolla en `version/X.Y.Z` y se publica con el tag `vX.Y.Z`.

| Versión | Fecha | Tag | Contenido principal |
|---|---|---|---|
| 2.0.8 | 2026-12-03 | `v2.0.8` (rama `version/2.0.8`) | Distribución portátil (Demo e Institucional, Docker y nativa, Windows y Linux, respaldos, verificación SHA-256). Asistente de primera instalación con código de un solo uso. Fuentes incluidas (funciona sin Internet). Nombre de la institución configurable. Restablecimiento de contraseña por consola. Informe de auditoría de autenticación institucional. Identidad visual Sparrows Devs: el logotipo del Hospital (`img/logosigsm.png`) se reemplaza por el de Sparrows Devs en el inicio de sesión, el menú y el asistente; el nombre de la institución sigue como texto configurable. Ver `distribucion/` |
| 2.0.7 | 2026-12-02 | — (rama `version/2.0.7`; tag no publicado) | Código QR propio por documento: se genera al guardar el PDF (token aleatorio único, migración 0007), «Mostrar QR» con descarga en PNG, página pública del documento y accesos auditados. README profesional. Mensajes de commit normalizados |
| 2.0.6 | 2026-12-02 | `v2.0.6` | Matriz de roles y permisos sin recortes. Nueva solicitud sin «Resumen», en columna centrada. Calendario en español (DD/MM/AAAA) en todo el sistema. Modificación de solicitudes pendientes desde «Ver detalle», con auditoría. Filtro en tiempo real en la agenda de Flota y el buscador de documentos. No se aprueban solicitudes con fecha vencida. Ver `AUDITORIA-OBSERVACIONES-2.0.6.md` |
| 2.0.5 | 2026-12-02 | `v2.0.5` | Filtros en tiempo real y «Limpiar filtros». «Ver detalle» en ventana. Estadísticas con período en 4 botones y escala de colores. Envío al final del formulario. Tarjetas horizontales. Textos neutros. Ver `AUDITORIA-OBSERVACIONES-2.0.5.md` |
| 2.0.4 | 2026-12-02 | `v2.0.4` | Hueco de cabecera en celulares corregido |
| 2.0.3 | 2026-12-02 | — | Búsqueda del funcionario en «Mis solicitudes» |
| 2.0.2 | 2026-12-02 | — | Responsive, paginación en servidor, límites de fechas, sin etiquetas «demo» |

**Vuelta atrás en la instancia:** `~/sigsm-v2/cambiar-imagen.sh localhost/sigsm-app:<versión anterior>`. Entre 2.0.2 y 2.0.6 no hubo migraciones. 2.0.7 agrega la migración 0007 (aditiva: dos columnas nullable y un índice único). La imagen 2.0.6 funciona con ella aplicada, así que volver a 2.0.6 no requiere revertirla. Si se revierte (`migrar.php revertir`), los QR por documento impresos dejan de funcionar.
