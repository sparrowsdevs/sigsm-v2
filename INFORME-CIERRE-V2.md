# S.I.G.S.M. V2 — Informe de cierre de etapa (versiones 2.0.2 a 2.0.4)

> Las secciones 1 a 11 describen la versión 2.0.2. La sección 12 resume las versiones 2.0.3 y 2.0.4, hoy publicadas.

**Fecha:** 2 de diciembre de 2026 · **Rama:** `v2` · **Instancia compartida:** https://v2.sigsm.xyz

Este documento resume la auditoría final de calidad, las correcciones, las pruebas y la publicación.
No contiene credenciales ni detalles de infraestructura del servidor (el repositorio es público).

---

## 1. Módulos revisados

Inicio de sesión, Inicio, Mi cuenta, Sin permiso, Nueva solicitud, Mis solicitudes, Bandeja de aprobación,
Planificación (gestor y personal), Seguimiento, Historial, Flota, Vehículos, Panel de documentación,
Carga de documentos, Documentación confidencial, Encuestas (gestión y comentarios), Estadísticas,
Usuarios, Roles y permisos, Catálogos (todas las pestañas), Auditoría, Repositorio público (QR) y Encuesta pública.

Cada pantalla se recorrió con el perfil que corresponde (administrador, solicitante, gestor de traslados,
gestor de flota, chofer, documentación, acceso confidencial y analista de encuestas).

## 2. Revisión responsive

**Método.** Cada pantalla se renderizó a 1920, 1366, 1024, 768, 390 y 360 px de ancho y se midió por
script todo elemento que sobresaliera del ancho visible sin estar dentro de un contenedor con desplazamiento
propio (las tablas anchas sí se desplazan dentro de su contenedor, que es el comportamiento buscado).
Las páginas públicas (inicio de sesión, repositorio QR y encuesta) se midieron a 1366, 768, 390 y 360 px.

| # | Problema | Dónde | Causa real | Corrección |
|---|---|---|---|---|
| 1 | **Desfase y desplazamiento horizontal en celulares** (el problema reportado) | Todas las pantallas con sesión, a 360 px | La barra superior (nombre + rol + «Cerrar Sesión») no podía achicarse: los bloques flex tenían `min-width: auto` y la barra medía 361 px en una pantalla de 345 px útiles; toda la página se desplazaba 16 px | Bloques con `min-width: 0`, nombre y rol con puntos suspensivos, y en celulares «Cerrar Sesión» muestra solo el ícono (el texto queda para lectores de pantalla) |
| 2 | Botón «Ver» fuera de pantalla | Flota (agenda del día), 360–390 px | Acciones del encabezado de la tarjeta sin salto de línea | `flex-wrap` en encabezados de tarjeta |
| 3 | Estadísticas 200 px más anchas que la pantalla | Estadísticas, 360–390 px | Elementos de grilla con `min-width: auto`: los gráficos ensanchaban la columna a 572 px | `min-width: 0` en los elementos de grilla |
| 4 | Botones de acción cortados | Usuarios, Roles, Flota, Encuestas, Planificación a 768–1024 px | El encabezado de página pasa a fila en tablet, pero con el menú lateral fijo el espacio no alcanza y los botones no se achican | El encabezado admite salto de línea: el título ocupa el espacio flexible y las acciones bajan cuando no entran |
| 5 | Tarjetas de documentos desbordadas | Panel de documentación a 768–1024 px | Columnas fijas (2 o 3) calculadas sobre el ancho de la **pantalla**, no del área disponible (la pantalla menos el menú) | Columnas `auto-fill` con mínimo de 280 px según el ancho real |

**Resultado posterior:** 0 desbordes en las 21 pantallas con sesión × 6 anchos y en las 3 páginas públicas × 4 anchos.
No se usó `overflow-x: hidden` en ningún caso. Los colores, tipografías, componentes y la jerarquía visual no cambiaron.
Las hojas de estilo llevan versión (`?v=2.0.2`) para que los navegadores no usen copias viejas.

## 3. Paginación en servidor

| Listado | Antes | Ahora |
|---|---|---|
| Comentarios de los últimos 12 meses | Hasta 100 comentarios juntos | **10 por página** con total, «Página X de Y», Anterior/Siguiente, filtro por documento y (para quien modera) inclusión de ocultos; orden cronológico descendente estable |
| Historial de traslados | Tope fijo de 1000 filas | 25 por página con conteo; la exportación CSV sigue entregando todo el filtro |
| Mis solicitudes | Tope de 200 | 20 por página |
| Bandeja de aprobación | Tope de 200 | 25 por página (orden estable por prioridad, fecha especial, fecha e id) |
| Planificación | Tope de 500 | 25 por página |
| Usuarios y Auditoría | Ya paginaban en SQL | Sin cambios |

- Consulta de conteo (`COUNT(*)`) y consulta de página (`LIMIT/OFFSET`) con **los mismos filtros**; nunca se traen todos los registros a PHP ni a JavaScript.
- El número de página se valida (solo dígitos, máximo 7) y se acota a la última página existente. Los enlaces conservan únicamente los filtros **ya validados** (una fecha manipulada en la URL no se propaga).
- Comentarios: columna generada `tiene_comentario` e índice `idx_encuesta_comentarios (tiene_comentario, comentario_oculto, fecha_hora, id_encuesta)` (migración 0006, reversible). La página se obtiene con un **«deferred join»**: el `OFFSET` recorre solo el índice y luego se leen las 10 filas completas. Sin consultas N+1: el título del documento llega en la misma consulta.
- Se evaluó la paginación por cursor: con este índice el «deferred join» ya da tiempos estables y conserva la navegación por número de página, más comprensible para el personal.

**Prueba de volumen (datos ficticios, entorno local, MySQL 8.4):** 50.000 comentarios simulados además de los de ejemplo (50.091 con comentario).

| Página | Antes del «deferred join» | Después |
|---|---|---|
| 1 de 5010 | 21 ms | 24 ms |
| 2500 de 5010 | 238 ms | 34 ms |
| 5000 de 5010 | 229 ms | 43 ms |
| Memoria PHP adicional por página | — | ~7 KB (pico del proceso 0,6 MB) |

`EXPLAIN` del conteo: acceso `range` sobre `idx_encuesta_comentarios`, «Using index» (no recorre la tabla).
Cada respuesta HTTP trae exactamente 10 comentarios (~12 KB de HTML).

## 4. Fechas y períodos

Servicio único `Servicios Comunes/Configuracion/Fechas.php`, usado por las vistas (atributos `min`/`max`) y
por el servidor (validación efectiva):

| Uso | Mínimo | Máximo |
|---|---|---|
| Estadísticas (año, mes, semana, rango), Auditoría | Inicio del sistema (parámetro `sistema.fecha_inicio`, por defecto 01/01/2025; los datos de ejemplo empiezan en 10/2025) | Hoy |
| Historial (fecha solicitada), Planificación, agenda de Flota | Inicio del sistema | Hoy + 1 año (hay solicitudes programadas a futuro) |
| Nueva solicitud | Ahora (regla existente: no se admite el pasado) | Hoy + 1 año (regla existente) |
| Asignación de unidad y personal | Inicio del sistema | Hoy + 1 año; duración máxima 72 h |
| Indisponibilidad de una unidad | Inicio del sistema | Hoy + 1 año |
| Calendario de fechas especiales, vigencia de delegaciones de rol | Inicio del sistema | Hoy + 5 años |

- Las fechas imposibles (31/02, año de un dígito) se rechazan; los rangos invertidos se ordenan; los valores fuera de límite se acotan en consultas y se **rechazan** en operaciones que guardan datos.
- La fecha de inicio es configurable desde Administración → Catálogos → Parámetros (un valor inválido vuelve al predeterminado).

## 5. Referencias visibles a «DEMO»

- Se retiró la insignia «Demostración · datos ficticios» de la barra superior.
- En la instancia compartida los datos de ejemplo se muestran con nombres institucionales: documentos («Cuidados al alta en cardiología», etc.), áreas, lugares, personas («Ana Administradora»), unidades y observaciones, sin «(demo)» ni «DEMOSTRATIVO».
- Se conservó la identificación del carácter ficticio donde evita confusiones: descripción de cada documento («Documento de ejemplo con contenido ficticio»), contenido de cada PDF («Contenido ficticio de ejemplo, sin validez institucional»), observaciones «(dato ficticio)», cédulas del rango 9999xxxx y correos `@ejemplo.invalid`.
- No se borraron registros ni se cambiaron identificadores, relaciones, roles o permisos: solo textos. El registro de auditoría no se modificó (es de solo inserción).
- En el entorno técnico de pruebas (modo `prueba`) los datos siguen marcados «(prueba)».

## 6. Revisión visual general

Se mantuvieron la identidad y los componentes existentes. Cambios: paginación con el mismo estilo de la
paginación de Usuarios; comentarios con filtro en la misma franja de filtros que el resto de los listados;
mensajes de validación de fechas en lenguaje claro («Las fechas deben estar entre el … y el …»).

## 7. Pruebas

| Prueba | Resultado |
|---|---|
| Pruebas de integración en el entorno local (113 originales + 18 nuevas de paginación y fechas) | **131 / 131** |
| Las mismas 131 pruebas con la **imagen publicada**, en un entorno aislado y temporal del servidor | **131 / 131** |
| Advertencias o errores PHP durante las corridas | **0** |
| Verificación no destructiva del escenario (entorno local, mismo escenario que la instancia) | **41 / 41** |
| Verificación no destructiva sobre la instancia compartida | **39 / 41** (ver §9.1: la contraseña de una cuenta fue cambiada desde la propia aplicación) |
| Migración 0006: aplicar → revertir → aplicar | Correcta |
| Responsive: 21 pantallas × 6 anchos + 3 públicas × 4 anchos | 0 desbordes |
| Volumen: 50.000 comentarios | §3 |

Las pruebas nuevas cubren: 10 por página, total y páginas, página inexistente, parámetros de página
manipulados (`abc`, `-1`, `0`, inyección, 11 dígitos), conservación de filtros, filtro en SQL, uso de índice
(`EXPLAIN`), fechas del año 1 y 9999, fecha imposible, rango invertido, y rechazo en servidor de franjas y
vigencias fuera de límite.

## 8. Seguridad

- Revisión de los 109 archivos del cambio: sin contraseñas, tokens, claves privadas, archivos `.env`, volcados de base ni datos personales (búsqueda automática de las credenciales reales de la instancia, del token y de las claves de base: 0 coincidencias).
- `.gitignore` ampliado: archivos de credenciales de la instancia compartida, informes con detalles de infraestructura y carpetas de secretos. Se agregó `entorno-v2/.env.example` como plantilla.
- Instancia publicada: HTTPS válido (Let's Encrypt), HSTS, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, cookie `Secure; HttpOnly; SameSite=Lax`, `noindex` y `robots.txt`; rutas internas (`/database`, `/pruebas`, `/.git`, `/entorno-v2`) responden 404; el QR público no muestra documentos confidenciales.
- Usuario de base de la aplicación con mínimo privilegio (no puede borrar la auditoría ni alterar el esquema).

**V1 intacta:** la base de la V1 conserva sus 24 tablas con suma de verificación idéntica antes y después
de la actualización; sus contenedores siguen en ejecución sin reinicio; https://sigsm.xyz responde como antes.

## 9. Publicación

- **Rama:** `v2` (rama nueva; `main` no se modificó).
- **Commits:**

| Hash | Contenido |
|---|---|
| `33fcb4c` | build: entorno Docker aislado, migraciones reversibles, semilla ficticia, `LEEME-V2.md` |
| `e6e70b5` | feat: roles y permisos, sesión, CSRF, auditoría, fechas, paginación, responsive |
| `a5076d0` | feat: circuito de traslados y flota |
| `00de37e` | feat: documentación confidencial y encuestas (comentarios paginados) |
| `43fbb8d` | feat: administración |
| `0d4195e` | test: 131 pruebas y verificación no destructiva |
| (siguiente) | docs: este informe y ajustes de textos de la semilla |

- **Versión desplegada:** 2.0.2, construida desde el commit `0d4195e` (la imagen lleva la etiqueta con el hash).
- **Correspondencia código ↔ sitio:** la suma SHA-256 de los 104 archivos servidos por la aplicación en ejecución coincide archivo por archivo con el contenido del commit. Los commits posteriores solo modifican documentación y la semilla, que no forman parte de la imagen.
- **Actualización no destructiva:** respaldo previo verificado, migración aditiva, actualización de textos de ejemplo y reemplazo únicamente del contenedor de la aplicación. Los datos y el trabajo cargado por el equipo se conservan.
- **Trabajo colaborativo:** cada integrante usa una cuenta distinta (sesiones independientes); los permisos y alcances impiden ver o modificar lo que no corresponde al perfil; las reservas no admiten superposición aunque dos personas asignen al mismo tiempo. Regenerar el escenario completo borra el trabajo del equipo: **se debe avisar antes**.

### 9.1 Observaciones

1. Durante la jornada, desde una sesión del equipo, se cambió la contraseña de la cuenta de chofer de ejemplo desde «Mi cuenta» (queda en la auditoría). Por eso la verificación sobre la instancia dio 39/41. **Resuelto en §12:** el responsable confirmó que fue una prueba autorizada y se restauró la credencial de prueba documentada (41/41).
2. El envío de la rama al repositorio remoto queda **en espera por decisión del responsable** (no se hace push).

## 10. Pendientes institucionales

Requieren validación o decisión del Hospital (no se presentan como terminados):

- Lista oficial de tipos de traslado, criterios clínicos de prioridad y calendario de fechas especiales (hoy: catálogos editables con valores iniciales).
- Confirmar si «el chofer nunca va solo» es obligatorio (hoy: parámetro activado).
- Quién aprueba cada tipo de traslado y si se requieren dos niveles de aprobación.
- Excepciones a «nadie aprueba lo propio» (no implementadas deliberadamente).
- Rutas predefinidas y paradas múltiples (no implementadas; faltan los datos de las rutas).
- Custodia policial, derivación al 105 y hora límite de entrega (no implementadas).
- Formato de encuesta propio del Hospital y edad por franja (se usa el formato vigente).
- Fecha de inicio institucional para consultas históricas (hoy 01/01/2025, configurable).
- Recuperación de contraseña por correo, carga masiva de usuarios, notificaciones y pantalla para TV (no implementadas).
- Plazo de retención de la auditoría (hoy se conserva completa).
- Consulta de las solicitudes del área por un funcionario sin poder resolverlas: posible con un rol de solo consulta (permiso de historial con alcance de área), sin cambios de código; requiere decisión porque amplía lo que esa persona ve.

## 11. Pendientes técnicos

- Pruebas de volumen del historial y la planificación con decenas de miles de traslados (la paginación ya es SQL; falta medir con ese volumen).
- Contraste y navegación por teclado: revisión formal de accesibilidad.
- HSTS con `max-age` corto en la instancia compartida (adecuado para una instancia de validación; ampliarlo si pasa a producción).

## 12. Actualizaciones 2.0.3 y 2.0.4 (2 de diciembre de 2026)

### 12.1 Cambios

| Versión | Commit | Cambio |
|---|---|---|
| 2.0.3 | `779c564` | **Búsqueda del funcionario** en «Mis solicitudes»: texto (código, origen, destino, tipo), tipo y período de fecha solicitada, combinables con las pestañas de estado y la paginación. La condición de alcance (solo solicitudes propias) es fija; los filtros reutilizan los del modelo. Fechas validadas en servidor y rango invertido ordenado. 8 pruebas nuevas. |
| — | `c5740ce` | `pruebas/verificar-funcionario.php`: verificación **de solo lectura** del perfil funcionario sobre una instancia desplegada (12 controles). |
| 2.0.4 | `3c99fc0` | Corrección: en celulares la cabecera de página dejaba un hueco vacío de 320 px (la regla de tablet `flex: 1 1 320px` se aplicaba como altura con la cabecera en columna). Recursos con `?v=2.0.4`. |

### 12.2 Perfil funcionario (solicitante + lector de documentos)

- **Puede:** buscar y filtrar sus solicitudes (código, texto, tipo, estado, fechas); ver estado, resolución, motivo de rechazo y seguimiento con registro de actividad; crear solicitudes y cancelar las propias pendientes; buscar, ver y descargar documentos comunes; usar «Mi cuenta».
- **No puede:** ver solicitudes ajenas ni de otras áreas (la búsqueda no las devuelve; el acceso directo responde 404 y queda auditado); aprobar, rechazar, planificar, asignar; abrir flota, administración, auditoría, documentación confidencial ni carga de documentos (403); aprobar por la API (403). El sistema no elimina registros: cancela, suspende o desactiva.
- **No existe** una pantalla de consulta por área para funcionarios comunes; ver §10.
- En el escenario de capacitación, la cuenta «Solicitante» tiene además una delegación temporal de «Analista de encuestas» (vence el 09/12/2026) para mostrar las delegaciones; por eso ve «Estadísticas».

### 12.3 Pruebas

| Prueba | Resultado |
|---|---|
| Pruebas de integración en local (131 + 8) | **139 / 139**, 0 advertencias PHP |
| Las mismas pruebas con las imágenes 2.0.3 y 2.0.4 en un entorno aislado y temporal del servidor | **139 / 139** en ambas, 0 advertencias PHP |
| Verificación no destructiva de la instancia (13 inicios de sesión + permisos por perfil + circuito) | **41 / 41** (2.0.3) |
| Verificación de solo lectura del funcionario | **12 / 12** local, 2.0.3 y 2.0.4 |
| Responsive con navegador real: 23 pantallas × 6 anchos (1920, 1366, 1024, 768, 390, 360) = 138 combinaciones | 0 desbordes de página; los únicos elementos más anchos están dentro de contenedores con desplazamiento propio (agenda de flota y gráfico de columnas) |
| Correspondencia código ↔ sitio (2.0.4) | 104 archivos idénticos al commit `3c99fc0` en la imagen y en el contenedor en ejecución |
| V1 | 24 tablas con suma idéntica a la tomada antes de 2.0.2; contenedores sin reinicio |

### 12.4 Credenciales de prueba y documentación

- La contraseña de prueba de la cuenta de chofer se restauró al valor documentado (autorizado por el responsable; respaldo previo y registro en la auditoría como `usuario.contrasena.restablecimiento_prueba`). Las 13 cuentas inician sesión.
- Manual 2.0.4 (DOCX y PDF) regenerado con capturas nuevas: sección nueva «Consultas del funcionario», funciones administrativas en la Parte II, **un único código QR** por documento con destino verificado (decodificación independiente: `https://v2.sigsm.xyz`, que abre el inicio de sesión), sin menciones a «demo». Los documentos con credenciales de prueba se mantienen fuera del repositorio.
- No se hizo push de la rama `v2` (decisión del responsable).

## 13. Cuentas de prueba sin vencimiento y publicación (2 de diciembre de 2026)

- **Cuentas de prueba:** por decisión del responsable, las 13 cuentas ficticias permanecen activas **sin fecha de vencimiento automática** hasta que el Hospital decida desactivarlas, cambiar sus contraseñas o modificar sus permisos.
  - El único vencimiento existente era el rol «Analista de encuestas» de la cuenta «Solicitante», hasta el 09/12/2026. Se quitó conservando el mismo rol y alcance, con respaldo previo y registro en la auditoría.
  - La semilla de la instancia compartida ya no crea esa fecha. El entorno de prueba conserva la delegación de 7 días que verifican las pruebas.
  - Verificación posterior: 13/13 inicios de sesión (`pruebas/verificar-logins.php`, solo lectura), roles y áreas idénticos a los previos, funcionario 12/12. En local, 41/41 y 139/139.
  - El cierre por inactividad y el bloqueo temporal por intentos fallidos se mantienen: son controles de seguridad, no vencimientos.
- **Versión publicada:** sigue siendo 2.0.4. Este cambio es de datos, no de código de la aplicación.
- **Publicación:** autorizada en `https://github.com/sparrowsdevs/sigsm-v2.git` (rama `v2`, sin merge a `main`). Antes de publicar se revisó toda la historia de la rama: sin secretos.

## 14. Versión 2.0.5: observaciones del equipo (2 de diciembre de 2026)

Repositorio independiente `sparrowsdevs/sigsm-v2`, rama `version/2.0.5`. La versión anterior, 2.0.4, tiene el tag `v2.0.4`, que apunta al commit con el código exacto de la imagen publicada. El detalle de la auditoría previa está en `AUDITORIA-OBSERVACIONES-2.0.5.md`.

### 14.1 Estado final de cada observación

| # | Observación | Estado final | Detalle |
|---|---|---|---|
| 1 | Responsive en tablet y celular | **Ya estaba corregido** (re-verificado) | 23 pantallas × 6 anchos (138 combinaciones), con las pantallas nuevas: 0 desbordes de página. Los únicos elementos más anchos están dentro de contenedores con desplazamiento propio (agenda y gráfico de columnas) o son el fondo decorativo del login. |
| 2 | Usuarios y roles: filtro en tiempo real y limpiar filtros | **Corregido** | Búsqueda mientras se escribe (sin perder el cursor) y filtros por área y estado al elegirlos; «Limpiar filtros» vuelve al listado completo. Permisos: un solicitante sigue recibiendo 403. |
| 3 | «Coordenada de enlace» al agregar un rol | **Pendiente de definición** | Sin implementar. Consulta abierta al integrante: ¿se refiere a la Unidad de Enlace (ya cubierta con «Limitar al área») o a coordenadas geográficas? |
| 4 | Quitar «ficticio», «de ejemplo», «demo» | **Corregido** (código y semilla). **Los datos de la instancia, al desplegar.** | La interfaz no tiene esas etiquetas. Los textos de los datos se neutralizan con `textos-neutros.php` (75 valores en 15 columnas en el escenario; no toca la auditoría). Queda un único aviso «Entorno de validación» en la barra superior, y los PDF dicen «sin validez institucional». Manual y documentos de acceso sin esas palabras. |
| 5 | «Enviar solicitud» al final del formulario | **Corregido** | Segundo botón al final, en escritorio y celular; los dos se deshabilitan durante el envío. |
| 6 | Tarjetas del Panel de Documentación | **Corregido** (defecto de 2.0.2) | Columnas de al menos 340 px: tarjetas más anchas que altas (medido en el navegador) y botones en una sola línea. |
| 7 | Comentarios: paginar sin volver arriba | **Corregido** | La pantalla no vuelve arriba: se verifica en el navegador que la posición cambia menos de 80 px al pasar de página. Solo se actualiza la lista. Moderar un comentario tampoco recarga la página. |
| 8 | Filtro de comentarios en tiempo real | **Corregido** | |
| 9 | Estadísticas: botones iguales, «Personalizado», sin deformaciones | **Corregido** | 4 botones de 112 px. Medido en los 5 cambios de período: botones, campos y altura del filtro idénticos. |
| 10 | Colores en «Distribución» y «Utilidad» | **Corregido** | Escala rojo, naranja, amarillo, verde claro y verde oscuro. Durante la verificación apareció un defecto previo: **las barras no se dibujaban**, porque eran elementos en línea y no aplicaban su ancho. También quedó corregido y se mide que cada barra tenga el ancho de su porcentaje. |
| 11 | Estadísticas en tiempo real | **Corregido** | Incluye el subtítulo del período. |
| 12 | «Por documento»: porcentaje a la derecha | **Corregido** | Número y «%» en la misma línea (medido). |
| 13 | Bandeja: tiempo real y «Ver detalle» en ventana | **Corregido** | Ventana dentro de la bandeja (se cierra con X, Escape o clic afuera), con «Abrir en pantalla completa». Usa la misma pantalla de seguimiento y sus permisos. |
| 14 | Planificación: íconos rojo, verde y azul | **Corregido** | Medido: rojo, verde (#1b5e20) y azul (#0d47a1). |
| 15 | Historial en tiempo real | **Corregido** | El enlace «Exportar CSV» se actualiza con los filtros. |
| 16 | Flota: «Disponibles ahora» en verde | **Corregido** | |

Las mismas mejoras alcanzan, por coherencia, a Mis solicitudes, Planificación y Auditoría (filtros en tiempo real con «Limpiar filtros»).

### 14.2 Pruebas

| Prueba | Resultado |
|---|---|
| Suite de integración (139 anteriores + 20 nuevas de la sección 13) | **159 / 159**, 0 advertencias PHP |
| Comportamiento en navegador real (Brave headless, `pruebas_navegador.py`, fuera del repositorio) | **36 / 36**, 0 errores de JavaScript o de consola |
| Verificación interna del escenario local (13 inicios de sesión, permisos y circuito) | **41 / 41** |
| Inicios de sesión de las 13 cuentas · funcionario | **13 / 13** · **12 / 12** |
| Responsive (6 anchos) | 0 desbordes de página |
| Integridad de datos | Sin migraciones ni cambios de esquema. Los textos neutros solo reemplazan textos exactos, son idempotentes y no tocan la auditoría (probado). |

### 14.3 Publicación y despliegue

- No requiere migraciones.
- **Para desplegar 2.0.5 en v2.sigsm.xyz hace falta una autorización aparte.** Hasta entonces la instancia sigue en 2.0.4.
- Pasos al desplegar:
  1. Hacer respaldo.
  2. Construir la imagen desde el tag `v2.0.5`.
  3. Correr las pruebas aisladas.
  4. Cambiar la imagen.
  5. Ejecutar `textos-neutros.php --aplicar` (antes, la simulación).
  6. Regenerar los PDF de prueba con el encabezado «sin validez institucional».
  7. Verificar.
- Los manuales 2.0.5 quedan aparte, para reemplazar los vigentes al desplegar.

## 15. Versión 2.0.6 (2 de diciembre de 2026)

Rama `version/2.0.6`, creada desde `main` = `v2.0.5` = `bd5c6ba`. Diagnóstico, decisiones y estado de cada observación en `AUDITORIA-OBSERVACIONES-2.0.6.md`. Resumen de versiones en `REGISTRO-DE-VERSIONES.md`.

| Observación | Estado |
|---|---|
| A. Matriz de roles y permisos cortada | **Corregida en 2.0.6** (capas de las celdas fijas, filas de módulo con celda propia y bordes que se mantienen al desplazar) |
| B. Nueva solicitud: «Resumen» y paneles descentrados | **Corregida en 2.0.6** |
| C. Calendarios en inglés | **Corregida en 2.0.6**: componente propio en español en todas las fechas (el selector nativo sigue el idioma del navegador) |
| D. Modificar la solicitud desde «Ver detalle» | **Corregida en 2.0.6**: solo campos operativos, solo pendientes, con motivo y auditoría |
| E. Filtros en tiempo real en todo el sistema | **Ya estaba corregida** en 8 listados (2.0.5). **Corregida en 2.0.6** en la agenda de Flota y en el buscador de documentos, que no funcionaba |
| «Coordenada de enlace» (de 2.0.5) | **Pendiente de definición** |
| Permiso de ejecución de `entorno-v2/*.sh` | **No implementada**: requiere aprobación del equipo |

**Cambios de comportamiento respecto de 2.0.5:**
- Una solicitud cuya fecha ya pasó no se aprueba: se corrige con «Modificar datos» o se rechaza.
- En la nueva solicitud hay un único «Enviar solicitud», al final.
- Las fechas se escriben y se muestran en `DD/MM/AAAA`, siempre en español.

| Prueba | Resultado |
|---|---|
| Suite de integración: 159 anteriores (una ajustada al nuevo formulario) + 29 nuevas (sección 14: matriz, formulario, calendario, filtros, modificación con permisos, alcance, propias, validaciones, campos protegidos, estado, sin duplicados ni traslados, auditoría antes y después, historial y aprobación con fecha vencida) | **188 / 188**, 0 advertencias PHP |
| Navegador real **configurado en inglés** (`pruebas_navegador.py`, fuera del repositorio): matriz con desplazamiento a 1366 y 390 px, formulario centrado, calendario (fecha, fecha y hora, mes, semana, celular, fecha imposible), modificación dentro de la ventana, buscador de documentos, agenda de Flota y filtros de 2.0.5 | **51 / 51**, 0 errores de JavaScript |
| Responsive: 23 pantallas × 6 anchos | 0 desbordes de página. La cabecera de «Nueva solicitud» en celular mide 219 px, solo de contenido (título, explicación y solicitante), sin huecos |
| Escenario local: 13 inicios de sesión · funcionario · verificación general | **13/13 · 12/12 · 41/41** |
