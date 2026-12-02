# S.I.G.S.M. V2 — Informe de entrega (entorno local)

**Fecha:** 2 de diciembre de 2026 · **Rama git:** `v2` · Informe de la etapa de desarrollo local. Publicación y cierre: ver `INFORME-CIERRE-V2.md`.
**Fuente de verdad usada:** `~/Escritorio/carpetaFer/proyecto-final-hospital-clinicas` (repo git, rama `main`, código idéntico al contenedor `sigsm-app-1`). La copia XAMPP `/opt/lampp/htdocs/…` es de septiembre (más antigua) y no se tocó.
**Respaldo previo a cualquier cambio:** `~/sigsm-respaldos/pre-v2-20261202-002329/` (tar del repo con `.git`, volcado de la BD local `sigsm-db-1`, SHA256SUMS).
**En esta etapa (desarrollo local) no se desplegó nada en el servidor.**

---

## 1. Cómo ejecutar

| Acción | Comando (desde la raíz del repo) |
|---|---|
| Iniciar | `entorno-v2/iniciar.sh` → **http://127.0.0.1:8090/index.php** |
| Detener (conserva datos) | `entorno-v2/detener.sh` |
| Recrear la base de prueba desde cero | `entorno-v2/recrear-base-prueba.sh` |
| Ejecutar las pruebas de integración | `entorno-v2/probar.sh` (recrea la base antes y después) |
| Estado de migraciones | `cd entorno-v2 && docker compose exec app php database/migrar.php estado` |

El entorno es un proyecto Docker **independiente** (`sigsm-v2`: contenedores `sigsm-v2-app-1`, `sigsm-v2-db-1`, MySQL **8.4**, puerto 8090 solo en 127.0.0.1). Los contenedores V1 (`sigsm-app-1`, `sigsm-db-1`) siguen intactos. Secretos del entorno: `entorno-v2/.env` (permisos 600, ignorado por git).

La pantalla de login muestra, **solo con `SIGSM_ENTORNO=prueba`**, un panel con los perfiles ficticios: un clic completa cédula y contraseña. Para probar dos perfiles a la vez use otra ventana en modo incógnito (las pestañas de una misma ventana comparten la sesión).

## 2. Usuarios de prueba (contraseña común `Prueba.2026!`)

| Cédula | Perfil | Roles |
|---|---|---|
| 10000001 | Administrador general | Administrador general |
| 10000002 | Usuario E: solicitante (Enfermería) | Solicitante + Lector de documentos (+ Analista de encuestas por **delegación temporal de 7 días**) |
| 10000003 | Usuario F: gestor de traslados (global) | Gestor de traslados + Solicitante |
| 10000004 | Gestora de traslados **solo de su área** (Unidad de Enlace) | Gestor de traslados limitado al área + Solicitante |
| 10000005 | Gestor de flota | Gestor de flota |
| 10000006 / 10000007 | Choferes | Personal de traslado |
| 10000008 / 10000016 | Acompañantes | Personal de traslado |
| 10000009 | Gestora con acceso confidencial | Gestor de traslados + Visor confidencial |
| 10000010 | Usuario C: documentos + encuestas | Gestor de documentos + Analista de encuestas |
| 10000011 | Usuario A: solo encuestas | Analista de encuestas |
| 10000012 | Administrador de encuestas | Administrador de encuestas |
| 10000013 | Jefatura de enfermería | Gestor de usuarios del área (Enfermería) + Lector |
| 10000014 | **Usuario D: recorrido completo** | Todos los roles (para recorrer todas las pantallas) |
| 10000015 | Usuario suspendido | debe ser rechazado al ingresar |
| 12345678 / 19000001 | Usuarios **heredados de V1** (migrados) | ver §5 |

Todos los datos (usuarios, pacientes, áreas, documentos, encuestas, traslados) son **ficticios** y están marcados "(prueba)".

## 3. Funcionalidades implementadas (de punta a punta: BD → modelo → endpoint → vista → permisos → pruebas)

**Seguridad y permisos (RBAC)**
- Roles combinables (11 roles iniciales), permisos atómicos `modulo.recurso.accion` (26), alcance **propio / área / global** por permiso dentro de cada rol, asignaciones con **área** (limita el rol a esa área), **vigencia** (delegación temporal) y revocación sin borrado.
- Acceso a módulos **derivado** de los permisos + interruptor global por módulo.
- Validación en el servidor de cada vista (`protegerVista`) y de cada acción de cada endpoint (`iniciarEndpoint`: sesión + POST + CSRF + permiso; acción no declarada = denegada). Alcance aplicado en las consultas SQL y verificado sobre cada fila.
- Revalidación en **cada request**: usuario suspendido → sesión cerrada; cambio de roles/permisos/módulos o vencimiento de delegación → permisos recargados sin re-login.
- Anti escalamiento: nadie modifica sus propias asignaciones; roles con permisos `admin.*` solo los otorga quien los posee con alcance global; con alcance de área solo se asigna limitado al área; protección del último Administrador general y de los permisos esenciales del rol.
- Login: regeneración del id de sesión, bloqueo temporal tras N intentos (configurable), mensajes genéricos, hash ficticio para igualar tiempos, cookie HttpOnly/SameSite y `Secure` con HTTPS, cierre por inactividad, cambio obligatorio de contraseña asignada por la administración.
- CSRF en todas las operaciones del personal; manejo de excepciones que nunca expone SQL ni trazas.
- Auditoría de solo inserción (`auditoria`): logins, fallos, bloqueos, accesos denegados, cada alta/modificación con valores **antes/después**, lecturas de información confidencial, exportaciones.
- BD con **mínimo privilegio**: `sigsm_app` (solo DML por tabla; en `auditoria` solo SELECT/INSERT; DELETE solo en `rol_permiso`) y `sigsm_migra` (DDL, solo para migrar).

**Solicitudes y traslados** — circuito completo con estados separados:
- Solicitud: Pendiente → Aprobada / Rechazada / Cancelada. Traslado: Por asignar → Asignado → En curso → Finalizado / Cancelado.
- Nueva solicitud con tipo de traslado (catálogo con banderas: paciente, equipamiento, descripción de carga, admite confidencial), prioridad (semáforo configurable), origen/destino institucional **o dirección estructurada** (calle, número, esquina, localidad, referencia; las direcciones particulares no entran al catálogo), fecha y hora, con retorno, observaciones, solicitante y área.
- Fechas especiales del calendario institucional: aviso en el formulario, marca guardada en la solicitud y distintivo propio (no se confunde con urgencia).
- Bandeja de aprobación (por alcance, ordenada por prioridad/fecha especial/fecha). **Nadie aprueba lo propio** (bloqueado y auditado). El rechazo exige motivo.
- Planificación: asignación de unidad + chofer + acompañante en una franja, con consulta de disponibilidad que explica por qué una unidad no está libre; reasignar, liberar y cancelar (con motivo).
- Ejecución por el personal asignado (iniciar/finalizar) con **registro de entrega** (receptor, documento, cargo, conformidad, precinto), obligatorio para documentación o confidencial.
- Historial con estado anterior, usuario, fecha y observación; seguimiento real (reemplaza la maqueta V1); historial filtrable y exportación CSV sin datos personales (auditada).

**Flota**: alta/edición/baja lógica de unidades (matrícula única, identificador interno, tipo), estado operativo, limpieza, franjas de indisponibilidad ("disponible hasta las 16:00"), agenda del día, historial de cambios con responsable. "Reservada" es **derivado** de las reservas, nunca guardado. Doble asignación impedida con transacción + bloqueo de la fila del vehículo y de las personas + lecturas con bloqueo (validado con prueba de concurrencia real).

**Documentación**: documentos comunes y **confidenciales** con permisos separados (ver/gestionar), los confidenciales nunca salen en el QR ni en el panel general, cada vista/descarga confidencial queda auditada, encuesta habilitable por documento, PDF validados por tipo real, carpeta de uploads no servida, el PDF reemplazado se conserva.

**Encuestas**: filtros por **año, mes, semana ISO y período**, por categoría y documento; KPI con comparación contra el período anterior, evolución temporal, distribuciones y rankings. Anonimato: sin identificadores, umbral mínimo configurable (por defecto 5) por debajo del cual no se muestran promedios ni desgloses, comentarios con permiso aparte y fecha reducida a mes/año, moderación (ocultar sin borrar). La categoría se copia al responder (las estadísticas históricas no cambian si el documento se reclasifica).

**Administración**: usuarios (búsqueda y paginación en servidor, alcance por área para la jefatura), roles y asignaciones, matriz de roles × permisos editable, catálogos sin tocar código (áreas, tipos de traslado, prioridades, lugares institucionales, calendario, categorías), parámetros, módulos, visor de auditoría.

**Experiencia**: un login, menú dinámico según permisos (con contador de pendientes), Inicio personalizado con tarjetas según permisos, página 403 dentro del diseño, "Mi cuenta". Se reutilizaron el diseño y los componentes originales (paleta, Montserrat/Open Sans, Material Symbols, `panel-gestion.css`, `form-traslado.css`, línea de tiempo de seguimiento, logo).

## 4. Archivos

**Nuevos**: `Servicios Comunes/{Permisos/Autorizacion.php, Auditoria/Auditoria.php, Seguridad/Http.php, Seguridad/Csrf.php, Configuracion/Parametros.php, Autenticacion/procesar-cuenta.php, Vista General/{inicio,mi-cuenta,menu,encabezado,pie,sin-permiso}.php, assets/{css/componentes-v2.css, css/navbar-v2.css, js/sigsm.js}}`; `Modulo Ambulancias/{Modelo/SolicitudModelo.php, Controlador/procesar-solicitud.php, Vista/{mis-solicitudes,bandeja-aprobacion,planificacion,historial-traslados,parciales}.php, Vista/assets/js/planificacion.js}`; `Modulo Flota/` (modelo, controlador, `flota.php`, `vehiculos.php`); `Modulo Administracion/` (usuarios, roles, catálogos, auditoría); `Modulo Documentacion/Vista/documentacion-confidencial.php`; `Modulo Encuestas/{Vista/gestion-encuestas.php, Controlador/procesar-gestion-encuestas.php}`; `database/{migrar.php, usuarios-bd.sh, migraciones/, datos-prueba/}`; `entorno-v2/`; `pruebas/`.

**Modificados**: `index.php`, `assets/js/login.js`, `assets/css/inicio-sesion.css`, `AuthController.php`, `usuarioModelo.php`, `procesar-login.php`, `logout.php`, `conexion.php` (zona horaria), `configuracion.php` (sin token por defecto), `AccesoPublico.php`, `navbar.php`, `TrasladoModelo.php` y `procesar-traslado.php` (reescritos), `form-traslado.php/js`, `seguimiento.php` (de maqueta a real), documentos (modelo, controladores, vistas, JS), encuestas (modelo, vistas, controlador público), `docker/apache/sigsm.conf`, `docker/php/sigsm.ini`, `.dockerignore`.

**Retirados** (siguen en git): `panel-de-gestion.js`, `gestion-usuarios.js/.css`. `panel-de-gestion.php` y `gestion-usuarios.php` redirigen a las pantallas nuevas; `procesar-usuario.php` responde 410.

## 5. Migraciones (`database/migraciones/`, cada una con `.down.sql`)

| # | Contenido |
|---|---|
| 0001 | módulo, permiso, área, rol_permiso, configuración, auditoría; `rol` y `categoria` de ENUM a VARCHAR; `usuario` (área, bloqueo, versión de permisos…); `usuario_rol` con área/vigencia/revocación |
| 0002 | estado_solicitud, códigos estables en estado_traslado, tipo_traslado, prioridad, calendario_especial, direcciones en ubicacion, campos de solicitud/traslado, historial con estado anterior y observación (**sin CASCADE**), solicitud_confidencial, entrega |
| 0003 | estado operativo, limpieza, indisponibilidades, reservas e historial de vehículos; matrícula única |
| 0004 | documento confidencial y encuesta habilitada; categoría copiada y moderación en encuestas |
| 0005 | catálogo de permisos, permisos de cada rol y parámetros iniciales |

**Registros históricos**: no se inventaron aprobaciones. Las solicitudes V1 quedan `origen_legacy = 1`, "Aprobada" sin aprobador ("Histórico V1"), y su traslado con el estado equivalente. Los usuarios V1 se migraron de forma **conservadora**: ex "Administrador" → Administrador general (+ Gestor de documentos, que ya tenía de hecho); ex "Usuario Básico" → Lector de documentos + Solicitante (alcance propio). **Pierden** el acceso amplio que V1 daba a cualquier usuario sobre traslados y estadísticas.

**Validación**: aplicadas sobre MySQL 8.4 en la base de prueba y sobre una **copia de la base V1 local real**: 3 ciclos completos aplicar/revertir con los datos V1 idénticos al final. La copia de ensayo se eliminó.

## 6. Pruebas ejecutadas

`pruebas/pruebas-integracion.php`: **113 pruebas, 113 correctas**, en 4 corridas completas sobre base recién creada. Son HTTP reales con cookies por perfil y verifican estado de BD y auditoría. Cubren:
- login y logout, fijación de sesión, bloqueo por intentos, suspendidos, CSRF y 401;
- 11 accesos directos a endpoints sin permiso o fuera de alcance;
- validaciones por tipo, direcciones y fecha especial;
- autoaprobación bloqueada y auditada, rechazo con motivo, historial;
- conflictos de unidad, chofer, mantenimiento, indisponibilidad y franja contigua;
- **concurrencia real** (dos asignaciones simultáneas: solo una gana);
- ejecución y entrega, confidencialidad (visible solo con permiso y auditada);
- documentos, token QR y uploads;
- encuestas (suma mensual = anual, bordes de semana ISO, umbral de anonimato, encuesta pública);
- revocación inmediata de sesión y de roles, escalamiento, delegaciones;
- rutas internas no servidas, cabeceras, cookie, ninguna respuesta con SQL, usuario de BD sin DELETE en auditoría ni DDL.

Además se recorrieron las 23 pantallas con 5 perfiles (sin avisos PHP; 200/403/404 según la matriz) y se revisaron visualmente en Chrome.

## 7. Errores encontrados y corregidos durante el desarrollo

1. **Doble asignación concurrente** (grave): en REPEATABLE READ la segunda transacción no veía la reserva confirmada por la primera → consultas de conflicto con `FOR SHARE`.
2. La auditoría de un intento de autoaprobación se perdía al revertir la transacción → se registra después del rollback.
3. Reversiones de migración: CHECK incompatible con FK en cascada; MySQL elimina en silencio índices creados por FK; diferencias entre una BD creada por script y una restaurada desde volcado → guarda idempotente `si-no-existe-indice` en el ejecutor.
4. El cliente `mysql` del contenedor usa latin1 por defecto (rompía la carga de datos con tildes) → `--default-character-set=utf8mb4`.
5. Avisos PHP (`compact()` en función flecha), validación de nombre con claves de array, reset de formulario que borraba el id, sentencia preparada de borrador inválida.

## 8. Pendiente o configurable (no se inventó política institucional)

- **Valores iniciales a validar por el Hospital** (editables en Catálogos y configuración):
  - tipos de traslado;
  - prioridades y su criterio clínico;
  - fechas especiales;
  - "el chofer no viaja solo" (activado, `traslados.exigir_acompanante`);
  - duración estimada (90 min);
  - umbral de anonimato (5);
  - políticas de contraseña e inactividad.
- **No implementado**: rutas predefinidas y paradas múltiples (faltan los datos SISCONVE de las ~11 rutas); custodia policial / derivación al 105 / hora límite de entrega; formato de encuesta propio del Hospital (el modelo genérico `encuesta/pregunta/…` sigue sin uso); edad por franja en encuestas; aprobación en dos niveles; excepciones a la autoaprobación; carga masiva de usuarios; notificaciones; pantalla TV de operaciones; recuperación de contraseña por email (hoy la restablece la administración).
- **Mejoras menores**: la revocación de un rol pide el motivo con un diálogo del navegador (no con un modal del sistema); hash encadenado de la auditoría (hoy la protege el permiso de BD); retención de la auditoría (decisión del Hospital).

## 9. Para un futuro pase a producción (operación separada, con autorización)

1. Respaldo completo de la BD del VPS y ensayo de las migraciones sobre una copia en MySQL 8.4 (el pod de prueba `sigsm-prueba84` sirve).
2. Crear `sigsm_migra` y `sigsm_app` con `database/usuarios-bd.sh` (después de migrar) y cambiar el usuario de la aplicación.
3. Variables: `SIGSM_TOKEN` (obligatoria, sin valor por defecto), `SIGSM_CONFIAR_PROXY=1` detrás de Caddy (cookie `Secure` e IP real), **no** definir `SIGSM_ENTORNO=prueba`.
4. Al pasar a V2, los usuarios existentes deberán recibir sus roles reales: la migración solo les da el mínimo.
5. La imagen de producción no incluye `database/`, `entorno-v2/` ni `pruebas/` (excluidos en `.dockerignore`).

## 10. Diferencias respecto de la auditoría original

- Se implementó lo propuesto en las fases 0 a 5 en una sola entrega, en lugar de por etapas.
- Flota se creó como módulo propio (`Modulo Flota`), no dentro de Ambulancias.
- Las direcciones particulares se guardan como ubicaciones no institucionales ligadas a la solicitud, en vez de una tabla `direccion` separada. Así se conservan las FK de origen y destino existentes.
- Los estados de solicitud van en un catálogo separado (`estado_solicitud`) y no en una columna de ámbito.
- No se incluyó el estado "En revisión", como recomendaba la auditoría.
- La auditoría usa permisos de BD; la cadena de hash queda pendiente.
- Se agregaron cosas que la auditoría no detallaba:
  - registro de entrega para cualquier tipo de traslado;
  - moderación de comentarios;
  - interruptor de módulos;
  - matriz de permisos editable;
  - delegaciones con recálculo automático al vencer.
