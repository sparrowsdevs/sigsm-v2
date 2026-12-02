<?php
/*
 * Configuración por variables de entorno (nunca secretos escritos en el código).
 *  - SIGSM_URL_BASE: dirección con la que los celulares de los pacientes llegan
 *    al servidor (sin barra final). Si queda vacía se usa el host de la petición.
 *  - SIGSM_TOKEN: clave secreta incluida en el QR. Si NO está definida, el acceso
 *    público queda DESHABILITADO (antes existía un valor por defecto en el código).
 *  - SIGSM_ENTORNO: "produccion" (por defecto) o "prueba". En "prueba" la pantalla
 *    de inicio de sesión muestra los usuarios ficticios de prueba.
 *  - SIGSM_CONFIAR_PROXY: "1" si hay un proxy inverso de confianza (Caddy) que
 *    informa X-Forwarded-Proto / X-Forwarded-For.
 */

define('URL_BASE_PUBLICA', getenv('SIGSM_URL_BASE') ?: '');
define('TOKEN_ACCESO_PUBLICO', (string) (getenv('SIGSM_TOKEN') ?: ''));
define('SIGSM_ENTORNO', getenv('SIGSM_ENTORNO') ?: 'produccion');
define('SIGSM_CONFIAR_PROXY', getenv('SIGSM_CONFIAR_PROXY') === '1');
