# Auditoría de observaciones del equipo: S.I.G.S.M. V2 2.0.6

- **Base:** 2.0.5 (`main` = `v2.0.5` = `bd5c6ba`).
- **Rama de trabajo:** `version/2.0.6`, creada desde `origin/main`.
- **Fuente:** observaciones A a E informadas por un integrante del equipo (2 de diciembre de 2026).

Cada punto se reprodujo antes de modificarlo, en un navegador real (Brave headless) **configurado en inglés** para el punto C.

## Matriz

| # | Observación | Diagnóstico (2.0.5) | Estado final |
|---|---|---|---|
| A | Roles y permisos: matriz cortada | **Reproducido.** (1) Las celdas fijas (encabezado y primera columna) no tenían orden de capas: al desplazar, la columna de permisos tapaba los encabezados de los roles y la celda «Permiso». (2) Las filas de módulo («Traslados», «Flota»…) eran una sola celda fija de todo el ancho: al desplazar en horizontal, el nombre salía de la vista y la fila se veía vacía. (3) Con `border-collapse: collapse`, las celdas fijas perdían el borde | **Corregida en 2.0.6** |
| B | Nueva solicitud: tarjeta «Resumen» y paneles descentrados | **Reproducido.** Columna principal a 2/3 del ancho con la tarjeta «Resumen» a la derecha | **Corregida en 2.0.6** |
| C | Calendarios en inglés («December 2026», «Jan»…) | **Reproducido.** Todas las páginas ya declaraban `lang="es"`. El selector nativo de `<input type="date">` sigue el **idioma del navegador**, no el de la página: no se resuelve con una etiqueta | **Corregida en 2.0.6** |
| D | Bandeja: modificar la solicitud desde «Ver detalle» antes de aprobar | **No existía:** la ventana solo mostraba datos | **Corregida en 2.0.6** (con las decisiones de abajo) |
| E | Filtros en tiempo real en todo el sistema | En 2.0.5 ya funcionaban en 8 listados. Quedaban 2 casos: la «Agenda del día» de Flota (botón «Ver») y el buscador de «Carga de archivos», que **no tenía ningún comportamiento** | **Ya estaba corregida** en los 8 listados; **corregida en 2.0.6** en los 2 restantes |

**Pendientes heredados de 2.0.5:**

| Tema | Estado |
|---|---|
| «Coordenada de enlace» | **Pendiente de definición** (sin respuesta del integrante) |
| Permiso de ejecución de `entorno-v2/*.sh` (quitado por un commit del equipo) | **No implementada:** requiere la aprobación del equipo, porque revierte un cambio de otro integrante |
| Texto «(verificación de despliegue, ficticio)» de `verificar-demo.php` | **Corregida en 2.0.6** en el código. Las 4 filas que ya existen en la instancia se neutralizan con `textos-neutros.php`, que ya incluye el patrón, **solo con una autorización de datos aparte** (no se aplicó en este despliegue) |

## Soluciones

### A. Matriz de roles y permisos

- La caja se desplaza en ambos sentidos (máximo 72 % del alto de la ventana) y no oculta nada.
- **Capas:** el encabezado (2) va sobre la primera columna (1), y la esquina «Permiso» (3) sobre ambos.
- **Bordes:** `border-collapse: separate`, para que los bordes de las celdas fijas se mantengan al desplazar.
- **Filas de módulo:** el nombre va en su propia celda fija (`<th scope="rowgroup">`).
- **Accesibilidad:** permisos como `<th scope="row">`, roles como `<th scope="col">`, y la región se puede enfocar con el teclado.
- **Celulares:** la columna de permisos ocupa el 44 % del ancho.

### B. Nueva solicitud

- Se eliminó la tarjeta «Resumen». El solicitante y el área se muestran bajo el título.
- Encabezado, avisos y formulario quedan en una columna centrada de hasta 960 px.
- Las columnas de campos dependen del ancho real del formulario (mínimo 340 px): dos en escritorio y una en tablet con menú lateral y en celulares. Antes, a 768 px, los campos quedaban de 195 px.
- Un único «Enviar solicitud», al final. Campos, validaciones y comportamiento sin cambios.

### C. Calendario en español (`calendario.js`, sin dependencias)

- Reemplaza el selector nativo en **todas** las fechas del sistema: filtros, nueva solicitud, planificación (franja de asignación), flota (agenda e indisponibilidad), estadísticas (mes, semana y período), usuarios (vigencia de roles), catálogos (fecha puntual) y auditoría.
- El campo original queda oculto con su mismo `name`, `id`, valor ISO, `min` y `max`. **El servidor, las validaciones y los datos guardados no cambian.**
- **Texto visible:** `DD/MM/AAAA`, `DD/MM/AAAA HH:MM`, «diciembre de 2026» o «Semana 48 de 2026 (23/11 al 29/11)». Se puede escribir. Una fecha imposible (31/02) o fuera de rango se marca y no se guarda.
- **Calendario:** meses y días en español, lunes primero, mes y año seleccionables. Respeta mínimo y máximo, incluso la hora mínima del día. Para fecha y hora, se marca el día y «Listo» confirma día y hora.
- **Celulares:** panel inferior con celdas de 40 px; el campo no abre el teclado.

### D. Modificación desde «Ver detalle»

**Decisiones (documentadas también en `SolicitudModelo::modificarPendiente`):**

- **Quién:** quien tiene `traslados.solicitud.aprobar` sobre esa solicitud, **dentro de su alcance**, y **nunca sobre las propias** (la misma regla que aprobar). No se agregó ni amplió ningún permiso.
- **Cuándo:** solo con la solicitud **Pendiente**. Aprobadas, rechazadas, canceladas y ejecutadas no se modifican (se informa «ya fue resuelta»).
- **Campos modificables (operativos):**
  - prioridad;
  - fecha y hora solicitadas (misma regla que el alta: no en el pasado y hasta un año; se recalcula la fecha especial);
  - retorno;
  - origen y destino (lugar del catálogo o dirección estructurada validada; si no cambian, se conserva la misma ubicación);
  - equipamiento (si el tipo lo requiere);
  - descripción de la carga;
  - observaciones.
- **Campos protegidos:**
  - código, tipo de traslado y paciente (CI, nombre, apellido);
  - solicitante, área, fecha de creación y canal;
  - estado;
  - marca y detalle de documentación confidencial (cambiarlos cambiaría quién puede verla).
- **Motivo obligatorio.** Sin cambios, no se guarda nada.
- **Trazabilidad:**
  - en la auditoría (`solicitud.modificar`): usuario, fecha, valores **anteriores y nuevos** de cada campo cambiado y el motivo;
  - en el registro de actividad: «Solicitud: datos modificados (campos). Motivo: …».
- **Integridad:** con bloqueo de fila, en transacción. Guardar no cambia el estado, no duplica la solicitud y no genera traslados.
- **Aprobar con datos inválidos:** desde 2.0.6, una solicitud cuya fecha **ya pasó** no se puede aprobar, con la misma regla que el alta. Se corrige desde «Ver detalle» o se rechaza. *Cambio de comportamiento respecto de 2.0.5, que la aprobaba.*
- **Seguridad:** acción declarada en el endpoint con su permiso (el resto, 403), CSRF y verificación de alcance (fuera de alcance, 404). Probado con petición directa: el solicitante recibe 403 y una gestora de otra área, 404.

### E. Filtros en tiempo real

Los mecanismos de 2.0.5 se mantienen en los 8 listados: servidor, paginación SQL, espera de 0,35 s al escribir, primera página al cambiar el criterio y «Limpiar filtros». Además:

- **Flota, «Agenda del día»:** cambia de día al elegirlo, sin botón.
- **Carga de archivos:** el buscador ahora filtra las filas del listado mientras se escribe, por título, categoría y estado, e informa si no hay coincidencias. El listado ya está completo en la página (sin paginación), así que no se cargan registros adicionales.
- El texto que se tipea en un campo de fecha no dispara consultas: el filtro se aplica al **confirmar** la fecha.

## Pruebas

Detalle en `INFORME-CIERRE-V2.md` §15.
