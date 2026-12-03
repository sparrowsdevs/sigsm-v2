# Manual del administrador

Tareas de administración de S.I.G.S.M. 2.0.8 una vez completada la primera configuración.

## 1. Modelo de acceso

- **Roles combinables:** un usuario puede tener varios roles. Cada rol agrupa permisos con un alcance:
  - **propio:** solo lo que creó el usuario;
  - **área:** su área;
  - **global:** toda la institución.
- **Asignación de roles:**
  - se puede limitar a un área;
  - puede tener vigencia (delegaciones temporales);
  - se revoca sin borrar, con motivo.
- **Revalidación:** en cada petición el sistema verifica que la cuenta siga activa y recarga los permisos si cambiaron.

| Rol | Para qué |
|---|---|
| Administrador general | Usuarios, roles, matriz de permisos, catálogos, parámetros, auditoría |
| Gestor de usuarios del área | Bloquear y reactivar usuarios de su área (por ejemplo, una jefatura) |
| Solicitante de traslados | Crear y seguir sus solicitudes |
| Gestor de traslados | Aprobar, rechazar, corregir, planificar y asignar |
| Gestor de flota | Vehículos, estados, limpieza, indisponibilidades |
| Personal de traslado | Chofer o acompañante: iniciar y finalizar, registrar la entrega |
| Visor de información confidencial | Ver la documentación confidencial (auditado) |
| Lector de documentos | Consultar documentos y mostrar los QR |
| Gestor de documentos | Cargar, editar y suspender documentos no confidenciales |
| Analista de encuestas | Estadísticas y comentarios |
| Administrador de encuestas | Habilitar encuestas y moderar comentarios |

**Reglas fijas:**

- nadie aprueba sus propias solicitudes;
- nadie modifica sus propias asignaciones;
- no se puede suspender ni quitar el rol al último administrador general activo.

## 2. Usuarios

En *Administración › Usuarios* se crea, edita, suspende y reactiva cuentas, y se asignan o revocan roles.

- La contraseña inicial que asigna el administrador debe cambiarse en el primer ingreso.
- No hay recuperación por correo: el administrador restablece la contraseña desde la edición del usuario.

**Si el único administrador pierde su contraseña,** se restablece por consola en el servidor. Ejemplo para Docker:

```
docker compose --project-directory docker -f docker/docker-compose.yml --env-file docker/.env exec app php /opt/sigsm/database/instalacion.php restablecer-contrasena CEDULA
```

**Cuentas de baja:** suspenda en lugar de borrar, para mantener la trazabilidad.

## 3. Catálogos y parámetros

En *Administración › Catálogos y configuración*:

- áreas;
- tipos de traslado (si requieren paciente, equipamiento, descripción de la carga o si admiten confidencial);
- prioridades;
- lugares institucionales;
- calendario de fechas especiales;
- categorías de documentos;
- parámetros:
  - contraseña mínima;
  - intentos y minutos de bloqueo;
  - inactividad de la sesión;
  - umbral de anonimato de encuestas;
  - duración de un traslado;
  - acompañante obligatorio;
  - fecha de inicio del sistema.

El nombre de la institución está en el parámetro `institucion.nombre`.

## 4. Documentos y códigos QR

- **Carga:** los documentos se cargan en *Documentación › Carga de archivos*:
  - PDF de hasta 10 MB, validados por su tipo real;
  - cada documento recibe **su propio QR** al guardarse.
- **Mostrar QR** abre una ventana con:
  - el código;
  - las instrucciones para el paciente;
  - la descarga del QR en PNG;
  - el enlace.
- **Página del paciente:** el QR lleva a una página pública con **solo ese documento**.
  - Los documentos suspendidos y los confidenciales no se entregan por QR.
  - Editar un documento no cambia su QR.
- **Repositorio público:** existe además un QR general, con todos los documentos activos.
- **Dirección del QR:** es la configurada en `SIGSM_URL_BASE`. Debe ser accesible para los teléfonos; idealmente, un dominio con HTTPS.

## 5. Auditoría

*Administración › Auditoría* muestra:

- inicios de sesión;
- fallos y bloqueos;
- accesos denegados;
- altas y modificaciones con los valores anteriores y nuevos;
- lecturas de información confidencial;
- exportaciones;
- accesos por QR (sin datos del paciente);
- eventos del asistente de instalación.

La aplicación no puede modificar ni borrar registros de auditoría: su usuario de base de datos solo puede insertar y leer.

## 6. Buenas prácticas

- Tenga al menos **dos** administradores generales, que sean personas distintas.
- Respalde con regularidad y guarde copias fuera del equipo (ver `MANUAL_RESPALDOS_Y_RESTAURACION.pdf`).
- No comparta el archivo `docker/.env` ni `/etc/sigsm-*.env`: contienen las contraseñas de la base de datos de ese equipo.
- Revise periódicamente la auditoría y las cuentas sin uso.
- **Otras instituciones:** el logo (`img/logosigsm.png`) incluye la marca del Hospital de Clínicas. Una institución distinta debe reemplazarlo en la carpeta `aplicacion` antes de instalar, o reconstruir la imagen.
