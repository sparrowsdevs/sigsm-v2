<!-- tipo: MANUAL DEL ADMINISTRADOR | titulo_corto: Manual del administrador | alcance: Institucional (aplica también a la Demo) | destinatario: Administradores del sistema designados por la institución -->
# Manual del administrador

## 1. Cómo se organiza el acceso

En S.I.G.S.M. los permisos no se asignan a cada persona sino a roles, y un usuario puede tener varios roles a la vez. Cada permiso de un rol tiene un alcance:

- **propio:** lo que el usuario creó;
- **de área:** lo que corresponde a su área;
- **global:** toda la institución.

Las asignaciones pueden limitarse a un área o tener una vigencia, lo que permite cubrir reemplazos y delegaciones temporales. Cuando se revocan no se borran: quedan registradas con su motivo. El sistema verifica en cada pantalla que la cuenta siga activa y aplica de inmediato cualquier cambio de roles, sin que el usuario tenga que volver a iniciar sesión.

| Rol | Funciones |
|---|---|
| Administrador general | Usuarios, roles, matriz de permisos, catálogos, parámetros y auditoría |
| Gestor de usuarios del área | Bloquear y reactivar usuarios de su área, por ejemplo una jefatura |
| Solicitante de traslados | Crear sus solicitudes y seguirlas |
| Gestor de traslados | Aprobar, rechazar, corregir, planificar y asignar traslados |
| Gestor de flota | Vehículos, estados, limpieza e indisponibilidades |
| Personal de traslado | Chofer o acompañante: iniciar y finalizar traslados y registrar la entrega |
| Visor de información confidencial | Consultar la documentación confidencial (cada consulta queda auditada) |
| Lector de documentos | Consultar documentos y mostrar sus códigos QR |
| Gestor de documentos | Cargar, editar y suspender documentos no confidenciales |
| Analista de encuestas | Consultar estadísticas y comentarios |
| Administrador de encuestas | Habilitar encuestas y moderar comentarios |

Hay tres reglas que el sistema aplica siempre: nadie puede aprobar sus propias solicitudes, nadie puede modificar sus propias asignaciones de roles, y no se puede suspender ni quitar el rol al último administrador general activo.

## 2. Usuarios

Los usuarios se gestionan en *Administración › Usuarios*: alta, edición, suspensión, reactivación y asignación o revocación de roles. La contraseña inicial que asigna el administrador debe cambiarse en el primer ingreso.

El sistema no envía correos de recuperación. Cuando un usuario olvida su contraseña, un administrador se la restablece desde la edición de su cuenta. Si el que la olvida es el único administrador, se restablece por consola en el servidor, en la modalidad Docker con:

```
docker compose --project-directory docker -f docker/docker-compose.yml --env-file docker/.env exec app php /opt/sigsm/database/instalacion.php restablecer-contrasena CEDULA
```

Cuando una persona deja la institución, recomendamos suspender su cuenta en lugar de eliminarla, para conservar la trazabilidad de lo que hizo.

## 3. Catálogos y parámetros

En *Administración › Catálogos y configuración* se mantienen:

- áreas y lugares institucionales;
- tipos de traslado: si requieren paciente, equipamiento o descripción de la carga, y si admiten información confidencial;
- prioridades;
- calendario de fechas especiales;
- categorías de documentos;
- parámetros generales: contraseña mínima, intentos y minutos de bloqueo, inactividad de la sesión, umbral de anonimato de las encuestas, duración de un traslado, acompañante obligatorio y fecha de inicio del sistema.

El nombre de la institución que se muestra en las pantallas corresponde al parámetro `institucion.nombre`.

## 4. Documentos y códigos QR

Los documentos se cargan en *Documentación › Carga de archivos*. El sistema acepta PDF de hasta 10 MB y comprueba que el archivo sea realmente un PDF. Al guardarse, cada documento recibe su propio código QR. El botón **Mostrar QR** abre una ventana con el código, las instrucciones para el paciente, la opción de descargar el QR como imagen PNG y el enlace correspondiente.

El QR lleva a una página pública que muestra únicamente ese documento. Los documentos suspendidos y los confidenciales nunca se entregan por QR, y editar un documento no cambia su código, por lo que los QR ya impresos siguen sirviendo. Además existe un QR general que abre el repositorio con todos los documentos activos.

La dirección codificada en los QR es la configurada en `SIGSM_URL_BASE`, y tiene que ser accesible desde los teléfonos de los pacientes. Lo recomendable es un dominio con HTTPS.

## 5. Auditoría

*Administración › Auditoría* registra los inicios de sesión, los fallos y bloqueos, los accesos denegados, las altas y modificaciones con sus valores anteriores y nuevos, las consultas de información confidencial, las exportaciones, los accesos por QR (sin datos del paciente) y las acciones del asistente de instalación. Ni siquiera la propia aplicación puede modificar o borrar estos registros: su usuario de base de datos solo tiene permiso para agregarlos y leerlos.

## 6. Recomendaciones

- Mantenga al menos dos administradores generales, a cargo de personas distintas.
- Haga respaldos con regularidad y guarde copias fuera del equipo, como se explica en el *Manual de respaldos y restauración*.
- No comparta `docker/.env` ni `/etc/sigsm-*.env`: contienen las contraseñas de la base de datos de ese equipo.
- Revise periódicamente la auditoría y las cuentas que no se usan.
- Las pantallas muestran el logotipo de Sparrows Devs (`img/sparrows-devs.png`). El nombre de la institución no forma parte de la imagen: se define en el asistente y se cambia en *Administración › Catálogos y configuración*.
