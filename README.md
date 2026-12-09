# S.I.G.S.M. — Sistema Informático de Gestión de Servicios Médicos

Plataforma web para el Hospital de Clínicas «Dr. Manuel Quintela» (Montevideo, Uruguay) que centraliza los traslados no urgentes, la flota de vehículos, la documentación para pacientes y las encuestas de satisfacción, con control de acceso por roles y auditoría de las operaciones.

Versión actual: **2.0.8** (ver [`REGISTRO-DE-VERSIONES.md`](REGISTRO-DE-VERSIONES.md)).

---

## Problema que resuelve

Varios procesos del Hospital se gestionaban en papel o sin un registro central:

- **Traslados no urgentes** de pacientes, insumos, documentación y equipamiento: se pedían y coordinaban sin trazabilidad de quién solicitó, quién aprobó, qué unidad se asignó ni cuándo se entregó.
- **Instructivos para pacientes** (preparación para estudios, cuidados posteriores, etc.): se entregaban impresos y no había forma de mantener una versión vigente ni de llegar al paciente por su teléfono.
- **Opinión de los pacientes** sobre ese material: no se recogía.

S.I.G.S.M. reúne esos procesos en un solo sistema, con un único inicio de sesión para el personal y acceso sin cuenta para el paciente mediante códigos QR.

**Alcance.** No es una historia clínica ni un sistema de emergencias: no registra diagnósticos ni notas médicas y no atiende traslados urgentes. De un paciente solo se guardan cédula, nombre y apellido, y únicamente cuando forma parte de un traslado.

## Objetivos

- Que cada traslado tenga un circuito explícito: solicitud, aprobación por otra persona, planificación sin conflictos de recursos, ejecución y registro de entrega.
- Que la disponibilidad de la flota sea consultable y que una unidad, un chofer o un acompañante no puedan asignarse dos veces en la misma franja.
- Que el paciente pueda consultar y descargar desde su teléfono el documento que necesita, sin crear una cuenta.
- Que cada persona vea y haga solo lo que su función requiere, y que las acciones relevantes queden registradas.
- Medir la utilidad del material para pacientes sin comprometer su anonimato.

## Funcionalidades principales

- Inicio de sesión único con menú e inicio armados según los permisos de cada usuario.
- Solicitudes de traslado con origen y destino institucionales o direcciones estructuradas, prioridad, fecha y hora, retorno y detalle de la carga.
- Bandeja de aprobación por alcance; nadie aprueba sus propias solicitudes; el rechazo exige motivo; una solicitud pendiente puede corregirse antes de aprobarla, con motivo y registro de los valores anteriores y nuevos.
- Planificación de unidad, chofer y acompañante por franja horaria, con explicación de por qué un recurso no está disponible.
- Ejecución por el personal asignado (iniciar y finalizar) con registro de entrega, obligatorio para documentación confidencial.
- Seguimiento e historial de estados con usuario, fecha y observación; exportación CSV sin datos personales.
- Gestión de flota: unidades, estado operativo, limpieza, franjas de indisponibilidad y agenda del día.
- Repositorio de documentos PDF por categoría, con documentos **confidenciales** de acceso separado y auditado.
- **Código QR propio por documento** (2.0.7): se genera al cargar el PDF y lleva al paciente directamente a ese documento.
- Repositorio público para pacientes (QR general) con buscador y filtro por categoría.
- Encuesta anónima por documento y estadísticas por año, mes, semana o período, con umbral mínimo de respuestas para proteger el anonimato.
- Administración de usuarios, roles, matriz de permisos, catálogos, parámetros y visor de auditoría.
- **Asistente de primera instalación** (2.0.8): una instalación limpia no trae usuarios ni contraseñas predeterminadas; el primer administrador se crea con un código de instalación de un solo uso.
- **Distribución portátil** (2.0.8): instalaciones Demo e Institucional para copiar a un pendrive, con Docker (sin Internet) o nativa, en Windows y Linux (`distribucion/`).
- Filtros en tiempo real, detalle en ventana, calendario en español (DD/MM/AAAA) e interfaz adaptada a teléfonos.

## Módulos

| Módulo | Carpeta | Pantallas |
|---|---|---|
| **Traslados** | `Modulo Ambulancias/` | Nueva solicitud, Mis solicitudes, Bandeja de aprobación, Planificación, Seguimiento, Historial |
| **Flota** | `Modulo Flota/` | Agenda y disponibilidad de la flota, Vehículos |
| **Documentación** | `Modulo Documentacion/` | Panel de documentos, Carga de archivos, Documentación confidencial, Repositorio público, Página pública de un documento |
| **Encuestas** | `Modulo Encuestas/` | Encuesta pública, Estadísticas, Gestión de encuestas y comentarios |
| **Administración** | `Modulo Administracion/` | Usuarios, Roles y permisos, Catálogos y configuración, Auditoría |
| **Servicios comunes** | `Servicios Comunes/` | Autenticación, permisos, auditoría, seguridad HTTP, configuración, menú, inicio y «Mi cuenta» |

## Tecnologías

| Capa | Tecnología |
|---|---|
| Servidor | PHP 8.3 sin framework, programación orientada a objetos, patrón MVC por módulo |
| Base de datos | MySQL 8.4 (InnoDB, `utf8mb4`) mediante PDO con consultas preparadas |
| Servidor web | Apache (imagen oficial `php:8.3-apache`) |
| Interfaz | HTML5, CSS3 (Grid y Flexbox) y JavaScript sin librerías; fuentes Montserrat y Open Sans e íconos Material Symbols incluidos en `assets/fuentes` (no depende de Internet) |
| Código QR | `qrcode.js` (biblioteca *qrcode-generator*), incluida en el repositorio: el QR se dibuja en el navegador sin servicios externos |
| Contenedores | Docker y Docker Compose (desarrollo y pruebas); la imagen es compatible con Podman |
| Publicación | Proxy inverso con HTTPS (Caddy con certificados de Let's Encrypt) delante del contenedor de la aplicación |
| Control de versiones | Git y GitHub |

## Arquitectura

```
 Teléfono del paciente ──┐                         ┌──────────────── contenedor app ─────────────────┐
 (QR, sin cuenta)        │   HTTPS   ┌─────────┐   │  Apache + PHP 8.3                                │
                         ├──────────▶│  Proxy  │──▶│  index.php ─ Servicios Comunes (sesión, permisos,│
 Navegador del personal ─┘           │ inverso │   │              CSRF, auditoría, configuración)     │
 (sesión + permisos)                 └─────────┘   │  Módulos: Vista → Controlador → Modelo (PDO)     │
                                                   │  uploads/documentos (no servida directamente)   │
                                                   └───────────────────────┬──────────────────────────┘
                                                                           │ usuario sigsm_app (solo DML)
                                                                   ┌───────▼────────┐
                                                                   │   MySQL 8.4    │
                                                                   └────────────────┘
```

- **Vistas** (`Vista/*.php`): verifican la sesión y el permiso con `AuthController::protegerVista()` antes de mostrar nada.
- **Controladores** (`Controlador/*.php`): cada endpoint declara sus acciones y el permiso de cada una con `AuthController::iniciarEndpoint()`, que exige sesión, método POST y token CSRF. Una acción no declarada se rechaza. Responden JSON.
- **Modelos** (`Modelo/*.php`): todo el acceso a datos, con consultas preparadas; el alcance del usuario (propio, área o global) se aplica dentro del SQL.
- **Servicios comunes**: conexión PDO única por petición, `Autorizacion` (permisos y alcances), `Auditoria` (registro de solo inserción), `Http` (respuestas JSON y manejo de errores sin exponer detalles internos), `Csrf`, `AccesoPublico` (URL y token de los QR), `Parametros` (configuración editable desde la administración).
- **Archivos PDF**: se guardan con un nombre aleatorio generado por el servidor en `Modulo Documentacion/uploads/documentos/`, carpeta que Apache no sirve. Solo se entregan a través de `Controlador/servir-documento.php`, que verifica sesión y permiso o el token del QR.

## Estructura del proyecto

```
sigsm-v2/
├── index.php                        Inicio de sesión
├── assets/ · img/                   Recursos de la pantalla de inicio y logos
├── Servicios Comunes/
│   ├── Autenticacion/               AuthController, modelo de usuario, login, logout, «Mi cuenta»
│   ├── Permisos/Autorizacion.php    Permisos y alcances (propio / área / global)
│   ├── Auditoria/Auditoria.php      Registro de auditoría
│   ├── Seguridad/                   Http, Csrf, AccesoPublico (QR)
│   ├── Configuracion/               Variables de entorno, parámetros, fechas
│   ├── Conexion BD/conexion.php     Conexión PDO
│   └── Vista General/               Menú, encabezado, pie, inicio, paginación, CSS y JS comunes
├── Modulo Ambulancias/              Solicitudes, aprobación, planificación y traslados
├── Modulo Flota/                    Vehículos, disponibilidad y agenda
├── Modulo Documentacion/            Documentos, QR, repositorio público y entrega de PDF
├── Modulo Encuestas/                Encuesta pública, estadísticas y gestión
├── Modulo Administracion/           Usuarios, roles, catálogos y auditoría
├── database/
│   ├── query/sigsm-docker.sql       Esquema base
│   ├── migraciones/                 Migraciones numeradas 0001–0007, cada una con su reversión (.down.sql)
│   ├── migrar.php                   Aplicar, revertir y consultar migraciones
│   ├── usuarios-bd.sh               Usuarios de base de datos de mínimo privilegio
│   ├── datos-prueba/                Semilla de datos ficticios para pruebas
│   └── DER-final/                   Diagrama entidad-relación
├── entorno-v2/                      Docker Compose y scripts del entorno local
├── distribucion/                    Construcción de la distribución portátil (instaladores, manuales, verificación)
├── pruebas/                         Pruebas de integración y verificadores de solo lectura
├── docker/                          Configuración de Apache y PHP de la imagen
└── Dockerfile
```

Cada módulo sigue la misma organización: `Modelo/`, `Vista/` (con `assets/css` y `assets/js`) y `Controlador/`.

## Requisitos de instalación

- Docker Engine con el plugin Docker Compose (`docker compose version`).
- Git.
- Un puerto local libre (por defecto `8090`, publicado solo en `127.0.0.1`).
- Para que los pacientes accedan desde sus teléfonos: un dominio público con HTTPS y un proxy inverso delante de la aplicación.

## Configuración

La configuración se toma de variables de entorno; no hay credenciales en el código.

1. Copiar la plantilla y protegerla:

   ```sh
   cp entorno-v2/.env.example entorno-v2/.env
   chmod 600 entorno-v2/.env
   ```

2. Completar cada valor con uno aleatorio propio (`openssl rand -hex 24`): `DB_ROOT_PASSWORD`, `DB_APP_PASSWORD`, `DB_MIGRA_PASSWORD`, `SIGSM_TOKEN` y, opcionalmente, `APP_PORT`.

Variables que recibe la aplicación:

| Variable | Uso |
|---|---|
| `SIGSM_DB_HOST`, `SIGSM_DB_PORT`, `SIGSM_DB_NAME`, `SIGSM_DB_USER`, `SIGSM_DB_PASS` | Conexión de la aplicación (usuario `sigsm_app`, solo DML). |
| `SIGSM_MIGRA_USER`, `SIGSM_MIGRA_PASS` | Usuario de migraciones (`sigsm_migra`, DDL). |
| `SIGSM_URL_BASE` | URL pública del sistema, sin barra final (por ejemplo `https://sigsm.ejemplo.uy`). Es la dirección que se codifica en los QR: en un entorno publicado debe ser el dominio HTTPS real. |
| `SIGSM_TOKEN` | Token del repositorio público (QR general). Aleatorio, de al menos 32 caracteres. Si se cambia, los QR generales impresos dejan de funcionar. |
| `SIGSM_ENTORNO` | `produccion` (por defecto), `prueba` (muestra las cuentas ficticias en el inicio de sesión) o `demo`. |
| `SIGSM_CONFIAR_PROXY` | `1` solo detrás de un proxy inverso propio que reescribe `X-Forwarded-For` (cookie `Secure` e IP real en la auditoría). |

`.env` está excluido del repositorio por `.gitignore`.

## Configuración de la base de datos

- **Esquema base:** `database/query/sigsm-docker.sql`.
- **Migraciones:** `database/migraciones/NNNN_nombre.sql`, aplicadas en orden; cada una tiene su `NNNN_nombre.down.sql`.

  ```sh
  docker compose -f entorno-v2/docker-compose.yml exec app php database/migrar.php estado
  docker compose -f entorno-v2/docker-compose.yml exec app php database/migrar.php aplicar
  docker compose -f entorno-v2/docker-compose.yml exec app php database/migrar.php revertir   # solo la última
  ```

- **Usuarios de base de datos** (`database/usuarios-bd.sh`): `sigsm_app` tiene permisos por tabla (no puede alterar el esquema ni borrar la auditoría) y `sigsm_migra` se usa solo para migrar.
- **Datos de prueba:** `database/datos-prueba/semilla-v2.php` genera exclusivamente datos ficticios y solo se ejecuta por consola con `SIGSM_ENTORNO=prueba` o `demo`.

| Migración | Contenido |
|---|---|
| 0001 | Módulos, permisos, áreas, roles con permisos, configuración, auditoría |
| 0002 | Estados de solicitud y traslado, tipos de traslado, prioridades, calendario especial, direcciones, entrega |
| 0003 | Flota: estado operativo, limpieza, indisponibilidades, reservas e historial |
| 0004 | Documentos confidenciales y moderación de encuestas |
| 0005 | Catálogo de permisos, permisos por rol y parámetros iniciales |
| 0006 | Índices de paginación y fecha de inicio del sistema |
| 0007 | Token QR único por documento (`documento.token_qr`, índice `UNIQUE`) |

## Puesta en marcha

```sh
sh entorno-v2/recrear-base-prueba.sh   # BORRA la base local y la recrea: esquema → migraciones → usuarios de BD → datos ficticios
sh entorno-v2/iniciar.sh               # levanta el entorno conservando los datos
sh entorno-v2/detener.sh               # lo detiene
```

La aplicación queda en <http://127.0.0.1:8090/index.php>. En modo `prueba`, la pantalla de inicio muestra las cuentas ficticias disponibles.

**Pruebas:**

```sh
sh entorno-v2/recrear-base-prueba.sh
docker compose -f entorno-v2/docker-compose.yml exec -T app php pruebas/pruebas-integracion.php
```

Las pruebas de integración (226; eran 219 en 2.0.8) cubren permisos y alcances por rol, el circuito de traslados, concurrencia en asignaciones, documentación confidencial, QR por documento, encuestas, paginación, fechas y controles de la plataforma. Modifican datos: al terminar conviene recrear la base de prueba.

**Publicación.** La imagen se construye con el `Dockerfile` de la raíz. En un servidor, la aplicación escucha solo en una dirección local y un proxy inverso con HTTPS la publica; `SIGSM_URL_BASE` debe contener la dirección `https://` definitiva. Antes de actualizar una instancia con datos: respaldo de la base y de los PDF, `migrar.php estado`, `migrar.php aplicar` y verificación.

> El `docker-compose.yml` de la raíz corresponde a la versión 1 (MySQL 8.0, sin migraciones). Para la versión 2 se usa `entorno-v2/`.

## Código QR por documento

Cada documento tiene su propio código QR:

1. Al cargar un PDF, el servidor valida el archivo (tipo real y tamaño) y lo guarda. **Solo si quedó guardado**, registra el documento junto con un token aleatorio de 256 bits (43 caracteres) en la misma transacción. Si algo falla, se revierte y se borra el archivo: no quedan documentos sin archivo ni QR huérfanos.
2. El QR codifica `SIGSM_URL_BASE/Modulo%20Documentacion/Vista/documento.php?d=<token>`. La URL no contiene ids, rutas ni datos del documento o del paciente.
3. El botón **«Mostrar QR»** (en el panel de documentos y en la carga de archivos) abre una ventana con el QR, las instrucciones para el paciente, la descarga del QR como imagen PNG y el enlace para abrirlo.
4. El paciente escanea el código y llega a una página con ese único documento, desde la que puede verlo o descargarlo.

Reglas: el token es la única referencia (cambiar otros parámetros de la URL no da acceso a otro documento); los documentos suspendidos o confidenciales no se entregan por QR; editar un documento no cambia su QR; los tokens inválidos se rechazan y se registran; cada acceso por QR queda auditado sin guardar la IP ni el navegador del paciente.

## Seguridad y control de acceso

- **Roles combinables y permisos atómicos** (`modulo.recurso.accion`) con alcance propio, de área o global, asignaciones con vigencia y revocación sin borrado. El acceso a cada módulo se deriva de los permisos.
- **Verificación en el servidor** de cada pantalla y de cada acción; los permisos se revalidan en cada petición (un usuario suspendido pierde la sesión; un cambio de roles se aplica sin volver a iniciar sesión).
- **Prevención de escalamiento:** nadie modifica sus propias asignaciones ni aprueba sus propias solicitudes; se protege al último administrador general.
- **Sesión:** contraseñas con `password_hash`, regeneración del id de sesión, bloqueo temporal tras intentos fallidos, cierre por inactividad, cookie `HttpOnly` y `SameSite=Lax` (y `Secure` con HTTPS), cambio obligatorio de contraseñas asignadas por la administración.
- **CSRF** en todas las operaciones del personal; consultas preparadas en todo el sistema; salida escapada en las vistas; errores sin SQL ni trazas.
- **Auditoría de solo inserción:** inicios de sesión, fallos, bloqueos, accesos denegados, altas y modificaciones con valores anteriores y nuevos, lecturas de información confidencial, exportaciones y accesos por QR.
- **Archivos:** PDF validados por tipo real, nombres generados por el servidor, carpeta de subida no servida y entrega solo por controlador con verificación de ruta.
- **Servidor web:** sin listado de directorios; `database/`, `pruebas/`, `entorno-v2/`, `docker/` y `.git` no son accesibles; cabeceras `X-Content-Type-Options`, `X-Frame-Options` y `Referrer-Policy`; las páginas públicas agregan `Content-Security-Policy` y `noindex`.
- **Encuestas:** anónimas (sin identificadores ni IP) y con umbral mínimo de respuestas para mostrar promedios.

## Documentación del repositorio

| Documento | Contenido |
|---|---|
| [`docs/estado-actual.md`](docs/estado-actual.md) | Versión vigente, ramas y pendientes |
| [`docs/arquitectura.md`](docs/arquitectura.md) | Componentes y criterios de organización |
| [`docs/estructura-proyecto.md`](docs/estructura-proyecto.md) | Carpetas y archivos de nivel superior |
| [`docs/entorno-desarrollo.md`](docs/entorno-desarrollo.md) | Entorno local, scripts, pruebas y migraciones |
| [`docs/seguridad.md`](docs/seguridad.md) | Dónde residen las políticas del producto y cómo se protegen |
| [`docs/decisiones-tecnicas/`](docs/decisiones-tecnicas/) | Registro de decisiones técnicas |
| [`CONTRIBUTING.md`](CONTRIBUTING.md) | Ramas, Pull Requests y commits |
| [`CHANGELOG.md`](CHANGELOG.md) · [`REGISTRO-DE-VERSIONES.md`](REGISTRO-DE-VERSIONES.md) | Historial de versiones |
| [`AGENTS.md`](AGENTS.md) · [`CLAUDE.md`](CLAUDE.md) | Instrucciones para agentes de IA |

## Equipo

**Sparrows Devs**

- Facundo Brun
- Miguel Duarte
- Fernando Aguirre
