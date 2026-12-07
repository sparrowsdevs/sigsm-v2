<!-- tipo: INFORME TÉCNICO | titulo_corto: Auditoría previa | alcance: Demo e Institucional | destinatario: Personal técnico responsable de la instalación -->
# Auditoría previa: estado real de S.I.G.S.M. antes de preparar la distribución portátil

**Fecha:** 3 de diciembre de 2026 · **Base auditada:** rama `version/2.0.7` (commit `2a9cd21`), que pasó a ser la base de la 2.0.8.

**Método:** lectura del código, inspección de la base de datos creada desde cero en un entorno aislado, revisión de la configuración de Apache, PHP y Docker, y búsqueda de antecedentes de instalación portátil en el equipo de trabajo.

**Respaldo previo:** antes de modificar nada se respaldó el proyecto completo, fuera del repositorio:

- un `git bundle` con todas las ramas;
- el árbol de trabajo en un `tar.gz`;
- el archivo `SHA256SUMS`, verificado.

## 1. Arquitectura

Aplicación web PHP sin framework, con patrón MVC por módulo y servicios comunes:

- **Servicios comunes:** sesión, permisos, auditoría, CSRF, configuración, menú.
- **Módulos:** Traslados (`Modulo Ambulancias`), Flota, Documentación, Encuestas y Administración.
- **Datos:** base MySQL accedida con PDO.
- **Archivos PDF:** carpeta que Apache no sirve; se entregan solo a través de un controlador con verificación de permisos o del token del QR.

## 2. Lenguajes, frameworks y versiones (verificados)

| Elemento | Versión verificada | Dónde |
|---|---|---|
| PHP | 8.3.37 (imagen); 8.3.6 en Ubuntu 24.04 nativo | `php -v` en los contenedores |
| Servidor web | Apache 2.4.71 (imagen Debian); 2.4.58 en Ubuntu nativo | `apache2 -v` |
| Base de datos | MySQL 8.4.13 (imagen `mysql:8.4`); 8.0.46 en Ubuntu nativo | `SELECT VERSION()` |
| Frameworks | Ninguno (PHP, HTML, CSS y JavaScript propios) | Código |
| Bibliotecas incluidas | `qrcode.js` (*qrcode-generator*) para dibujar los QR | `Modulo Documentacion/Vista/assets/js/` |
| Contenedores | Docker 29.4.0 y Docker Compose v2 en el equipo de trabajo | `docker version` |

## 3. Dependencias y extensiones

- **Extensiones de PHP usadas:**
  - `pdo_mysql`;
  - `mbstring` (`mb_*` en validaciones y textos);
  - `fileinfo` (tipo real del PDF);
  - `iconv`;
  - `random_bytes` (núcleo).
- **Módulos de Apache:** `rewrite` y `headers`.
- **Sin Composer ni gestores de paquetes de JavaScript.**
- **Dependencias de red detectadas** (corregidas en 2.0.8):
  - fuentes y biblioteca de íconos de Google Fonts en 7 plantillas, que alcanzan todas las pantallas;
  - imagen de fondo del inicio de sesión alojada en `googleusercontent.com`.

  Sin Internet, los íconos se veían como texto, por ejemplo «qr_code_2».

## 4. Estructura de directorios

Descrita en `README.md` (sección «Estructura del proyecto»). Para la distribución también son relevantes:

- `entorno-v2/`: entorno de desarrollo; no se entrega.
- `pruebas/`: pruebas de integración y verificadores; no se entregan.
- `database/`: esquema base, migraciones `0001`–`0007`, `migrar.php`, `usuarios-bd.sh` y la semilla de prueba.
- `docker/`: configuración de Apache y PHP de la imagen.

## 5. Configuración de Apache y PHP

- **Apache** (`docker/apache/sigsm.conf`):
  - sin listado de directorios;
  - `uploads` denegado;
  - denegadas las carpetas `.git`, `database`, `docker`, `entorno-v2` y `pruebas` (en 2.0.8 se agregó `distribucion`);
  - denegados los archivos `.md`, `.sql`, `.sh`, `.env`, `.ini` y similares;
  - cabeceras `X-Content-Type-Options`, `X-Frame-Options` y `Referrer-Policy`.
- **PHP** (`docker/php/sigsm.ini`):
  - zona horaria `America/Montevideo`;
  - subida de 12 MB (el sistema acepta PDF de hasta 10 MB);
  - errores solo en el registro, nunca en pantalla;
  - cookie de sesión `HttpOnly`, `SameSite=Lax` y modo estricto.

## 6. Motor y esquema de la base de datos

**Motor y tamaño.** MySQL 8 con InnoDB y `utf8mb4`. Una base nueva (esquema base y migraciones) tiene:

- **41 tablas**;
- **66 claves foráneas**;
- **6 restricciones CHECK**;
- **134 índices**.

**Partes del esquema:**

- **Identidad y permisos:** `usuario`, `rol`, `permiso`, `rol_permiso` (con alcance), `usuario_rol` (área, vigencia, revocación), `area`, `modulo`.
- **Traslados:** `solicitud_traslado`, `estado_solicitud`, `traslado`, `estado_traslado`, `historial_estado`, `tipo_traslado`, `prioridad`, `calendario_especial`, `ubicacion`, `paciente`, `solicitud_confidencial`, `entrega`, `canal_solicitud`, `ruta`, `proveedor_externo`.
- **Flota:** `vehiculo`, `tipo_vehiculo`, `tipo_elemento`, `compatibilidad`, `vehiculo_estado_operativo`, `vehiculo_historial`, `vehiculo_indisponibilidad`, `reserva_vehiculo`.
- **Documentos y encuestas:** `documento` (desde 2.0.7 con `token_qr` único), `categoria`, `encuesta_documento` y el modelo genérico de encuesta, todavía sin uso (`encuesta`, `pregunta`, `opcion_respuesta`, `respuesta_encuesta`, `respuesta_pregunta`).
- **Plataforma:** `auditoria` (la aplicación solo puede insertar y leer), `configuracion` (parámetros) y `schema_version` (migraciones).

**Particularidades de MySQL 8.** El esquema usa:

- columnas generadas;
- `CHECK`;
- `DEFAULT (CURRENT_DATE)`;
- la intercalación `utf8mb4_0900_ai_ci`;
- `RANDOM_BYTES` en la migración 0007.

Por eso **MariaDB no está soportada ni probada**.

## 7. Inicialización de la base (procedimiento real)

1. `database/query/sigsm-docker.sql`: esquema heredado de la V1 con sus datos iniciales.
2. `database/usuarios-bd.sh`: crea `sigsm_migra` (DDL) y `sigsm_app` (permisos por tabla).
3. `php database/migrar.php aplicar`: migraciones `0001`–`0007`.
4. `database/usuarios-bd.sh` otra vez: los permisos por tabla no se heredan a las tablas nuevas.
5. Solo en pruebas: `semilla-v2.php` con datos ficticios.

> **Aclaración:** el `docker-compose.yml` de la raíz del repositorio es el de la **V1** (MySQL 8.0, sin migraciones) y no sirve para la V2.

## 8. Datos iniciales y datos de prueba

El esquema base trae datos iniciales de la V1:

- **un usuario administrador con cédula 12345678 y contraseña predeterminada**;
- 2 roles (luego convertidos a la V2);
- 44 categorías;
- estados y tipos;
- **2 vehículos de ejemplo**;
- **3 ubicaciones de ejemplo**.

Las migraciones agregan:

- 11 roles y 26 permisos;
- los permisos de cada rol;
- 7 tipos de traslado y 3 prioridades;
- 6 fechas especiales: feriados nacionales de Uruguay y fin de año;
- parámetros.

**Datos de prueba** (`semilla-v2.php`, entorno `prueba`). Todo es ficticio:

- 18 usuarios «(Prueba)», con cédulas `1000000x`/`1000001x` y una contraseña común publicada en el repositorio;
- pacientes «Paciente Ficticio…» con cédulas `9000000x`;
- 5 documentos PDF generados;
- solicitudes, traslados y unas 670 respuestas de encuesta;
- además conserva la cuenta 12345678 de la V1 y una cuenta legada ficticia, 19000001.

**Instancia compartida de validación del equipo.** Contiene las cuentas del equipo y el trabajo cargado por sus integrantes, con credenciales compartidas. **No se usó para la demo:**

- incluirla habría distribuido credenciales del servidor y datos de personas reales (los integrantes);
- la demo se construye de forma reproducible a partir de la semilla ficticia.

## 9. Autenticación, sesiones, cookies y contraseñas

Detallado en `INFORME_AUDITORIA_AUTENTICACION_INSTITUCIONAL.md` (sección 2). En síntesis:

- cédula y contraseña bcrypt;
- bloqueo por intentos;
- sesión PHP con cookie `HttpOnly`/`SameSite` y `Secure` con HTTPS;
- regeneración del id de sesión;
- inactividad configurable;
- revalidación de la cuenta en cada petición;
- CSRF en todas las operaciones.

## 10. Roles, permisos y controles de acceso

**Roles combinables** (permisos asignados entre paréntesis):

| Rol | Permisos | Rol | Permisos |
|---|---|---|---|
| ADMIN_GENERAL | 7 | GESTOR_TRASLADOS | 6 |
| ADMIN_ENCUESTAS | 3 | GESTOR_USUARIOS_AREA | 2 |
| ANALISTA_ENCUESTAS | 2 | LECTOR_DOCUMENTOS | 2 |
| GESTOR_DOCUMENTOS | 3 | PERSONAL_TRASLADO | 3 |
| GESTOR_FLOTA | 3 | SOLICITANTE | 3 |
| VISOR_CONFIDENCIAL | 2 | | |

**Reglas generales:**

- Cada permiso tiene alcance propio, de área o global.
- El administrador general solo tiene permisos `admin.*`: administra, pero no opera traslados ni documentos (separación de funciones).
- Nadie se asigna roles a sí mismo.
- Se protege al último administrador.

**Hallazgo:** el permiso `documentos.confidencial.gestionar` no está asignado a ningún rol por defecto. Para cargar documentos confidenciales hay que otorgarlo desde la matriz de roles y permisos.

## 11. Integraciones externas y dependencias de red

- **Integraciones externas:** ninguna (sin correo, sin APIs de terceros, sin autenticación externa).
- **Dependencia de red de la interfaz (Google Fonts):** se eliminó en 2.0.8.
- **Uso desde teléfonos:** los teléfonos de los pacientes necesitan llegar al servidor por la red, idealmente por HTTPS con un dominio.

## 12. Documentos PDF y códigos QR

- **Validación de los PDF:** se validan por el tipo real (`finfo`), con un máximo de 10 MB, y se guardan como `doc_<aleatorio>.pdf`.
- **Códigos QR:**
  - **QR general:** el repositorio público, con un token de instalación (`SIGSM_TOKEN`).
  - **QR por documento (2.0.7):** un token aleatorio único de 256 bits, generado en la misma transacción que el alta del documento.
- **Seguridad del acceso por QR:**
  - acceso sin sesión solo a documentos activos y no confidenciales;
  - accesos auditados sin guardar la IP del paciente.
- **URL codificada en el QR:** `SIGSM_URL_BASE`. En una instalación local apunta a `127.0.0.1`; para que los teléfonos la abran hay que usar la red local (opción `--red`) o un dominio.

## 13. Almacenamiento y persistencia

- **Datos persistentes:**
  - la base MySQL;
  - la carpeta de documentos PDF.
- **Fuera de esos dos elementos:** lo demás se reconstruye desde la imagen.
- **Ubicación según la modalidad:**
  - en Docker: dos volúmenes por instalación, `<proyecto>_bd` y `<proyecto>_documentos`;
  - en la modalidad nativa: la base `sigsm_<tipo>` del MySQL del equipo y `/opt/sigsm-<tipo>/Modulo Documentacion/uploads/documentos`.
- **Espacio en disco:**
  - unos 1,1 GB por instalación Docker (imágenes cargadas) más los datos;
  - la base de la demo ocupa menos de 1 MB comprimida.

## 14. Antecedentes de instalación portátil

Se buscó en el equipo de trabajo cualquier rastro de una distribución portátil anterior:

- scripts `.ps1` o `.bat`;
- imágenes exportadas en TAR;
- archivos `SHA256SUMS` del proyecto;
- documentación de instalación en pendrive.

**No se encontraron.** El único antecedente es el paquete `SIGSM-V2-PARA-GITHUB.zip` (código para publicar, versión 2.0.4).

| Antecedente indicado | Resultado de la verificación |
|---|---|
| PHP 8.3 | **Vigente** (imagen `php:8.3-apache`, PHP 8.3.37) |
| MySQL 8 | **Vigente**: V2 usa 8.4; la V1 usaba 8.0 |
| Docker Compose | **Vigente** (`entorno-v2/docker-compose.yml`); el de la raíz es de la V1 |
| Imágenes Docker exportadas como TAR | **No existían**: se crean en esta distribución |
| Instalación Linux por scripts | **No existía**: se crea |
| Instalación Windows por PowerShell | **No existía**: se crea (sin probar en Windows) |
| Alternativa nativa PHP + base de datos | Solo la instalación XAMPP de la V1, documentada en el README anterior. Se crea una nativa para la V2 |
| Verificación SHA-256 | **No existía** para el proyecto: se crea |

## 15. Hallazgos y decisiones

| # | Hallazgo | Decisión (2.0.8) |
|---|---|---|
| 1 | Cuenta 12345678 de la V1 con contraseña predeterminada en el esquema base | Instalación institucional: se elimina antes del asistente. Demo: se suspende con una contraseña imposible |
| 2 | Interfaz dependiente de Google Fonts y de una imagen remota | Fuentes incluidas en el proyecto (licencias OFL y Apache 2.0); fondo propio |
| 3 | Nombre de la institución escrito en el código | Parámetro `institucion.nombre`, que define el asistente |
| 4 | No existía un mecanismo de primera instalación | Asistente con código de un solo uso |
| 5 | Si se perdía la contraseña del único administrador, no había recuperación | `instalacion.php restablecer-contrasena` (solo consola, auditado) |
| 6 | `usuarios-bd.sh` con nombres fijos | Parametrizado (base, usuarios, host): permite dos instalaciones nativas en un mismo MySQL |
| 7 | El logo `img/logosigsm.png` incluye la marca del Hospital de Clínicas | Reemplazado por el logotipo de Sparrows Devs (`img/sparrows-devs.png`) y retirado del proyecto; el nombre de la institución se muestra como texto configurable |
| 8 | `documentos.confidencial.gestionar` sin rol asignado | Se documenta en el manual del administrador |
| 9 | El `docker-compose.yml` de la raíz es de la V1 | Se aclara en el README; la distribución usa sus propios archivos |
