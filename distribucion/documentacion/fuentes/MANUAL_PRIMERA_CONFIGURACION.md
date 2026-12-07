<!-- tipo: MANUAL DE CONFIGURACIÓN | titulo_corto: Primera configuración | alcance: Institucional | destinatario: Responsable designado por la institución y personal técnico -->
# Manual de primera configuración de la instalación institucional

## 1. Qué hace el asistente

La instalación institucional se entrega sin usuarios y sin contraseñas predeterminadas. La primera vez que se abre, S.I.G.S.M. detecta que todavía no hay un administrador y muestra un asistente de cinco pasos: bienvenida, datos de la institución, administrador principal, configuración inicial y confirmación. Este manual no aplica a la Demo, que ya trae sus cuentas de demostración.

Para usar el asistente hace falta el **código de instalación**. Lo genera el instalador en el equipo donde se instaló el sistema y lo guarda en el archivo `CODIGO_INSTALACION.txt`, que solo puede leer el usuario que hizo la instalación. Es un código aleatorio de un solo uso; en la base de datos se guarda únicamente su *hash*. De esta forma, una persona que abra el navegador antes que el responsable no puede apropiarse de la instalación si no tiene acceso a ese equipo.

El asistente se bloquea 15 minutos después de 5 códigos incorrectos, y cada intento queda en la auditoría. Al confirmar el último paso, el código deja de existir, la instalación queda inicializada y el asistente desaparece de forma definitiva: cualquier intento posterior de usarlo se rechaza y se registra. Si dos personas confirmaran al mismo tiempo, solo una de las dos operaciones se aplica.

## 2. Paso a paso

![Paso 1: bienvenida y código de instalación](imagenes/asistente-paso1.jpg)

**Paso 1 — Bienvenida.** Ingrese el código que figura en `CODIGO_INSTALACION.txt`. Puede escribirse con o sin guiones, y en mayúsculas o minúsculas.

**Paso 2 — Institución.** Indique el nombre de la institución, entre 3 y 150 caracteres. Es el único dato institucional que el sistema usa hoy: aparece en la pantalla de inicio, en el menú, en las páginas públicas de documentos y en las imágenes de los códigos QR. Se puede modificar más adelante desde la administración.

**Paso 3 — Administrador principal.** Complete nombre, apellido, cédula, correo electrónico (opcional) y contraseña. La cédula, de 7 u 8 dígitos, es el dato con el que el administrador inicia sesión. Por tratarse de la cuenta con más privilegios, la contraseña debe tener al menos 12 caracteres, combinar al menos tres de estos tipos (minúsculas, mayúsculas, números y símbolos) y no puede contener la cédula ni el nombre. Se guarda cifrada con bcrypt.

**Paso 4 — Configuración inicial.** En los tres campos de texto se escribe un elemento por línea:

- **Departamentos y áreas:** los servicios que solicitan traslados y agrupan a los usuarios.
- **Servicios y especialidades:** las categorías de documentos. El campo trae 44 categorías sugeridas; las que se quiten quedan inactivas, no se borran.
- **Lugares institucionales:** los puntos de origen y destino de los traslados.

Debajo se revisan los parámetros generales: largo mínimo de contraseña para los usuarios, intentos fallidos antes del bloqueo, minutos de bloqueo, minutos de inactividad para cerrar la sesión, respuestas mínimas para mostrar estadísticas de encuestas, duración estimada de un traslado y si se exige acompañante.

**Paso 5 — Resumen y confirmación.** El asistente muestra un resumen de todo lo ingresado. Al confirmar, crea el administrador y lleva a la pantalla de inicio de sesión.

![Resumen antes de confirmar](imagenes/asistente-resumen.jpg)

![El asistente en un teléfono](imagenes/asistente-telefono.jpg)

## 3. Después de la configuración inicial

Inicie sesión con la cédula y la contraseña del administrador, guárdelas en un lugar seguro y elimine el archivo `CODIGO_INSTALACION.txt`, que ya no sirve.

El administrador general administra usuarios, roles, catálogos, parámetros y auditoría, pero no opera traslados ni documentos: es una separación de funciones del sistema. Para empezar a trabajar, cree los usuarios en *Administración › Usuarios* y asígneles los roles que correspondan (Solicitante, Gestor de traslados, Gestor de flota, Personal de traslado, Gestor de documentos, entre otros). Cada usuario debe cambiar su contraseña inicial en el primer ingreso. Como nadie puede asignarse roles a sí mismo, recomendamos crear desde el principio un segundo administrador.

Luego conviene completar los catálogos en *Administración › Catálogos y configuración*: tipos de traslado, prioridades, calendario de fechas especiales (vienen cargados los feriados nacionales de Uruguay), lugares y parámetros. Las unidades se cargan en *Flota › Vehículos*.

Si la institución va a trabajar con documentos confidenciales, debe otorgar el permiso *Gestionar documentos confidenciales* a algún rol desde *Administración › Roles y permisos*, porque por defecto ningún rol lo tiene.

Para que los pacientes puedan abrir los QR desde sus teléfonos, el sistema tiene que ser accesible en la red con la dirección configurada en `SIGSM_URL_BASE`. Este punto se explica en el *Manual de la modalidad Docker*, sección «Publicación para uso real con HTTPS».

## 4. Situaciones especiales

**Se perdió el código antes de terminar el asistente.** Puede generarse uno nuevo; el anterior deja de funcionar. En la modalidad Docker:

```
docker compose --project-directory docker -f docker/docker-compose.yml --env-file docker/.env exec app php /opt/sigsm/database/instalacion.php nuevo-codigo
```

En la modalidad nativa de Linux:

```
sudo env $(sudo cat /etc/sigsm-institucional.env | xargs) php /opt/sigsm-institucional/database/instalacion.php nuevo-codigo
```

**El único administrador olvidó su contraseña.** Con el mismo método se ejecuta `restablecer-contrasena CEDULA`, que emite una contraseña temporal, obliga a cambiarla en el siguiente ingreso y deja constancia en la auditoría.

**Se quiere empezar de nuevo.** El panel no tiene ningún botón de borrado. El procedimiento está descrito en la sección «Reconstrucción» del *Manual de respaldos y restauración*.
