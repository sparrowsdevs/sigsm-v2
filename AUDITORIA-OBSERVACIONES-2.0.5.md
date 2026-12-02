# Auditoría de observaciones del equipo: S.I.G.S.M. V2 2.0.5

**Fuente:** `correcciones_sigsm-v2.txt`, observaciones de un integrante del equipo (2 de diciembre de 2026).
**Versión auditada:** 2.0.4 (`main` = `31cc27e`; código idéntico a la imagen publicada).
**Rama de trabajo:** `version/2.0.5`.

## Estado inicial (auditoría previa a los cambios)

| # | Observación | Estado en 2.0.4 | Causa encontrada | Acción en 2.0.5 |
|---|---|---|---|---|
| 1 | Responsive estándar en tablet y celular | Ya estaba corregido (2.0.2 y 2.0.4) | Desbordes resueltos en 2.0.2; hueco de cabecera en celular resuelto en 2.0.4 | Volver a verificar con todas las pantallas nuevas en 6 anchos |
| 2 | Usuarios y roles: filtro en tiempo real (nombre y categorías) y botón para limpiar | Parcial | Búsqueda en servidor, pero solo con el botón «Buscar». No hay botón para limpiar: volver al listado completo exigía borrar cada campo y buscar de nuevo | Filtro en tiempo real (servidor, con espera de 0,35 s) y «Limpiar filtros» |
| 3 | «Coordenada de enlace» al agregar un rol | Pendiente de definición | No aparece en el código, en la historia ni en las entrevistas. Dos lecturas posibles: (a) la **Unidad de Enlace** (área que mueve pacientes, ya existe como área y el rol puede limitarse a ella con «Limitar al área»); (b) **coordenadas GPS** (mencionadas en la documentación de la V1, ajenas a los roles) | No se implementa. Consulta al integrante |
| 4 | Eliminar «ficticio», «de ejemplo», «demo» | Parcial | La interfaz ya no tiene esas etiquetas (2.0.2). Los textos que se ven en la instancia compartida vienen de los **datos** cargados por la semilla: descripciones, apellidos de pacientes, observaciones y PDF | Semilla con textos neutros. Script de datos para la instancia (se aplica solo al desplegar, con autorización). Un único aviso discreto «Entorno de validación» en la barra superior, para no presentar datos de prueba como reales. Los PDF conservan «sin validez institucional» |
| 5 | Botón «Enviar solicitud» al final del formulario | Pendiente | El botón está solo en la tarjeta «Resumen» (arriba a la derecha; en celular, al principio) | Segundo botón al final del formulario |
| 6 | Tarjetas del Panel de Documentación rectangulares horizontales | Defecto introducido en 2.0.2 | La grilla pasó a columnas mínimas de 280 px: tarjetas angostas y altas y botones en dos líneas | Columnas más anchas (mínimo 340 px) y botones en una línea |
| 7 | Comentarios: al pasar de página, que la pantalla no vuelva arriba | Parcial | La página se recargaba entera (el ancla `#comentarios` llevaba al bloque, pero no mantenía la posición) | Paginación sin recargar: se actualiza solo la lista y la posición se mantiene |
| 8 | Filtro de comentarios en tiempo real | Pendiente | Requería «Filtrar» | Se aplica al cambiar la opción |
| 9 | Estadísticas: botones de fecha del mismo tamaño, «Personalizado», sin deformarse | Pendiente | El período era una lista desplegable y los campos cambiaban de cantidad y ancho según el período | Selector de 4 botones de igual tamaño (Año, Mes, Semana, Personalizado) y una zona de fechas de ancho fijo |
| 10 | Distribución: colores por estrellas y la misma escala para utilidad | Parcial | Las estrellas tenían un solo color; la utilidad, 3 colores | Escala de 5 colores: rojo, naranja, amarillo, verde claro y verde oscuro |
| 11 | Estadísticas: filtros en tiempo real | Pendiente | Requería «Aplicar» | Tiempo real |
| 12 | «Por documento»: el porcentaje «Útil» a la derecha del número | Defecto | La columna angosta partía «66 %» en dos líneas | Sin corte de línea |
| 13 | Bandeja: filtros en tiempo real y «Ver detalle» en una ventana dentro de la misma pantalla | Pendiente | Filtros con «Aplicar»; «Ver detalle» navegaba al seguimiento | Tiempo real y detalle en ventana modal (mismo control de permisos del servidor) |
| 14 | Planificación: íconos rojo, verde y azul | Parcial | «Por asignar» rojo (correcto). «Asignados» y «En curso» tenían el mismo azul claro | Verde y azul |
| 15 | Historial: filtro en tiempo real | Pendiente | Requería «Filtrar» | Tiempo real (la exportación CSV usa los filtros vigentes) |
| 16 | Flota: ícono verde en «Disponibles ahora» | Pendiente | Era azul | Verde |

**Estado final:**
- Corregidos: 2, 4 (datos de la instancia al desplegar), 5 a 16.
- Ya estaba corregido: 1 (re-verificado).
- Pendiente de definición: 3.

Detalle y pruebas en `INFORME-CIERRE-V2.md`, §14.

## Criterios

- **Filtros en tiempo real:**
  - Se resuelven en el servidor, con la misma validación, el mismo alcance RBAC y la misma paginación SQL.
  - El navegador pide la misma página con los filtros y reemplaza solo los resultados.
  - Sin JavaScript, los formularios siguen funcionando con su botón.
- **Detalle en ventana:** reutiliza la pantalla de seguimiento existente, con los mismos permisos y la misma auditoría de accesos denegados. No hay endpoints nuevos.
- **Sin cambios** de base de datos, permisos ni dependencias.
