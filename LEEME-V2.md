# S.I.G.S.M. V2 — Instalación y ejecución

Repositorio `sparrowsdevs/sigsm-v2` (`main` = última versión estable; desarrollo en `version/X.Y.Z`). Esta versión agrega roles y permisos combinables, el circuito
solicitud → aprobación → planificación → traslado, gestión de flota, documentación
confidencial, encuestas con filtros por período y auditoría. Informe técnico del
desarrollo: [`INFORME-SIGSM-V2.md`](INFORME-SIGSM-V2.md). Cierre de la etapa:
[`INFORME-CIERRE-V2.md`](INFORME-CIERRE-V2.md).

## Requisitos

- Docker con el plugin `docker compose`.
- Puerto local libre (por defecto `8090`, solo en `127.0.0.1`).

El entorno V2 es un proyecto Docker propio (`sigsm-v2`, MySQL 8.4): **no usa ni
modifica** los contenedores ni la base de la V1.

## Primer arranque

```sh
cp entorno-v2/.env.example entorno-v2/.env
chmod 600 entorno-v2/.env
# editar entorno-v2/.env: cada valor con `openssl rand -hex 24`
entorno-v2/recrear-base-prueba.sh      # base de prueba desde cero + migraciones + datos ficticios
```

Abrir <http://127.0.0.1:8090/index.php>. En modo **prueba** la pantalla de inicio
de sesión muestra las cuentas ficticias (rango `1000000x`) con su contraseña común,
definidas en `database/datos-prueba/usuarios-prueba.php`.

| Script (`entorno-v2/`) | Qué hace |
|---|---|
| `iniciar.sh` / `detener.sh` | Levanta o detiene el entorno (conserva los datos). |
| `recrear-base-prueba.sh` | **Borra** la base local y la recrea: línea base V1 → migraciones → usuarios de BD con mínimo privilegio → semilla ficticia. |
| `probar.sh` | Recrea la base de prueba y ejecuta las pruebas de integración (`pruebas/pruebas-integracion.php`). |
| `recrear-base-demo.sh <archivo>` | Reproduce el escenario de la instancia compartida con un archivo de usuarios **externo al repositorio**. |

## Base de datos

- Migraciones numeradas y reversibles en `database/migraciones/` (`NNNN_nombre.sql`
  y su `NNNN_nombre.down.sql`). Aplicar: `php database/migrar.php aplicar`;
  revertir la última: `php database/migrar.php revertir`; estado: `php database/migrar.php estado`.
- `database/usuarios-bd.sh` crea `sigsm_app` (solo DML; no puede borrar la auditoría
  ni alterar el esquema) y `sigsm_migra` (DDL, solo para migraciones).
- La semilla (`database/datos-prueba/semilla-v2.php`) solo corre por consola con
  `SIGSM_ENTORNO=prueba` o `demo` y genera **exclusivamente datos ficticios**. En modo `demo`
  (instancia compartida) los textos quedan sin etiquetas «ficticio» o «de ejemplo»: lo hace
  `database/datos-prueba/textos-neutros.php`, que también puede ejecutarse sobre una instancia existente
  (simulación por defecto; `--aplicar` para cambiar; no toca la auditoría ni ids, permisos o contraseñas).

## Variables de entorno de la aplicación

| Variable | Uso |
|---|---|
| `SIGSM_ENTORNO` | `produccion` (por defecto), `prueba` (muestra cuentas de prueba en el login) o `demo` (instancia compartida: sin panel de cuentas). |
| `SIGSM_DB_HOST`, `SIGSM_DB_PORT`, `SIGSM_DB_NAME`, `SIGSM_DB_USER`, `SIGSM_DB_PASS` | Conexión de la aplicación (usuario de mínimo privilegio). |
| `SIGSM_MIGRA_USER`, `SIGSM_MIGRA_PASS` | Usuario de migraciones. |
| `SIGSM_TOKEN` | Token del repositorio público (QR). Aleatorio, mínimo 32 caracteres. |
| `SIGSM_URL_BASE` | URL pública (se usa en el QR). |
| `SIGSM_CONFIAR_PROXY` | `1` solo si la aplicación está detrás de un proxy inverso propio que reescribe `X-Forwarded-For` y no es accesible directamente. |

## Pruebas

```sh
entorno-v2/probar.sh
```

Incluye permisos y alcances por rol, el circuito completo de traslados, carrera de
asignaciones, documentación confidencial, encuestas, paginación en servidor, límites
de fechas, controles de la plataforma (rutas internas, cabeceras, cookie, auditoría) y,
desde 2.0.5, los filtros en tiempo real, el detalle en ventana, las estadísticas y los textos neutros
(219 pruebas desde 2.0.8).

## Filtros en tiempo real y detalle en ventana (2.0.5)

- Un formulario `<form id="…" data-filtro-vivo="idBloque [idOtro…]">` filtra **en el servidor** sin botón:
  `sigsm.js` pide la misma página por GET (con espera de 0,35 s al escribir), reemplaza solo los bloques
  indicados y actualiza la dirección. Los enlaces `.paginacion-servidor a` dentro de esos bloques
  cambian de página sin recargar ni mover la pantalla. `[data-limpiar-filtros="idForm"]` vuelve al
  listado completo. La validación, el alcance RBAC y la paginación SQL son los mismos de siempre.
- Sin JavaScript, el formulario sigue funcionando con su botón (`.solo-sin-js`).
- Los scripts de cada pantalla escuchan con **delegación** (`document.addEventListener`), porque las
  tablas se reemplazan. Para recargar los resultados después de una acción: `SIGSM.recargarFiltros(form)`.
- `<a href="seguimiento.php?id=…" data-detalle-modal>` abre esa pantalla dentro de una ventana
  (mismos permisos del servidor; si falla, navega normalmente).
- Los recursos llevan versión (`?v=2.0.5`), también los de cada pantalla (`$estilosExtra`, `$scriptsExtra`).

## Seguridad del repositorio

No se versionan: `entorno-v2/.env`, volcados de base, documentos subidos, archivos de
credenciales de la instancia compartida ni informes con detalles de infraestructura.

## Calendario en español (2.0.6)

- `Servicios Comunes/Vista General/assets/js/calendario.js` (se carga en `pie.php`) reemplaza el selector nativo de `<input type="date|datetime-local|month|week">`, que sigue el idioma del **navegador** y no el de la página.
- El campo original pasa a oculto y conserva `name`, `id`, valor ISO, `min` y `max`. Asignar `.value` por código actualiza el texto visible, y elegir una fecha emite `input` y `change` en el campo original.
- **Al escribir HTML nuevo con fechas**, alcanza con usar `<input type="date">` con `min`/`max`: el componente lo convierte solo, también dentro de contenido cargado después (evento `sigsm:actualizado`).

## Modificación de solicitudes pendientes (2.0.6)

- Acción `modificar` de `procesar-solicitud.php` (permiso `traslados.solicitud.aprobar` y alcance) y `SolicitudModelo::modificarPendiente()`.
- El formulario está en `Vista/parcial-edicion-solicitud.php`, incluido en el seguimiento; su comportamiento, en `assets/js/solicitud-edicion.js`.
- Campos modificables y protegidos: ver `AUDITORIA-OBSERVACIONES-2.0.6.md`.
- Cada cambio queda en la auditoría (`solicitud.modificar`, antes y después) y en el historial.

## Código QR por documento (2.0.7)

- Migración `0007_qr_documento`: `documento.token_qr` (32 bytes aleatorios en base64url, 43 caracteres, índice `UNIQUE`) y `token_qr_creado`. Los documentos existentes reciben su token al aplicarla.
- Al cargar un PDF, el token se genera **después** de guardar el archivo, en la misma transacción que el alta y la auditoría; ante cualquier error se revierte y se borra el archivo.
- URL del QR: `SIGSM_URL_BASE` + `/Modulo%20Documentacion/Vista/documento.php?d=<token>` (`AccesoPublico::urlDocumento`). En una instancia publicada, `SIGSM_URL_BASE` debe ser el dominio HTTPS real; si apunta a una dirección local, la ventana del QR lo advierte.
- Entrega: `servir-documento.php?d=<token>&accion=ver|descargar`. Solo documentos activos y no confidenciales; el token es la única referencia. Auditoría: `documento.qr.ver`, `documento.qr.descargar` (sin IP ni navegador) y `documento.qr.token_invalido`.
- Interfaz: botón «Mostrar QR» en el panel de documentos y en la carga de archivos (permiso `documentos.qr.ver`); tras cargar un documento, su QR se abre solo.

## Distribución portátil e instalación limpia (2.0.8)

- `distribucion/construir.sh <destino>` arma `SIGSM_USB_DISTRIBUTION` desde un commit: imagen de la aplicación y MySQL exportadas en TAR, Demo con datos ficticios (`exportar-datos-demo.sh`), Institucional limpia, scripts de Windows y Linux, manuales (`documentacion/generar_pdf.py`) y `SHA256SUMS`.
- `database/instalacion.php`: `preparar-institucional` (quita la cuenta inicial de la V1 y los ejemplos, deja la instalación «pendiente» y emite el código de un solo uso), `nuevo-codigo`, `estado`, `restablecer-contrasena CEDULA`.
- Asistente web: `Servicios Comunes/Instalacion/` (solo existe con la instalación pendiente; las instalaciones existentes no se ven afectadas).
- `usuarios-bd.sh` acepta `SIGSM_BD`, `APP_USER`, `MIGRA_USER`, `BD_HOST_USUARIOS` y `MYSQL_CMD` (con los valores de siempre por defecto).
- (219 pruebas de integración desde 2.0.8.)
