# Manual de primera configuración (instalación institucional)

La instalación institucional **no trae usuarios ni contraseñas predeterminadas**. La primera vez que se abre, S.I.G.S.M. detecta que no hay un administrador institucional y presenta un **asistente** de cinco pasos.

## 1. Seguridad del asistente

- El asistente exige un **código de instalación de un solo uso**:
  - tiene 100 bits aleatorios;
  - el instalador lo genera en el equipo donde se instaló el sistema y lo guarda en `CODIGO_INSTALACION.txt`, legible solo por el usuario que instaló;
  - en la base de datos solo se guarda su *hash*.

  Así, alguien que llegue antes al navegador no puede apropiarse de la instalación si no tiene acceso a ese equipo.
- **Límite de intentos:** tras 5 códigos incorrectos, el asistente se bloquea 15 minutos. Cada intento queda en la auditoría.
- **Al confirmar el último paso:**
  - el código deja de existir;
  - la instalación queda **inicializada**;
  - el asistente deja de estar disponible para siempre: cualquier intento posterior se rechaza y se audita.
- **Carrera entre navegadores:** si dos personas confirmaran a la vez, solo una de las dos operaciones se aplica. La base se bloquea durante la confirmación y además se exige que todavía no haya usuarios.
- **Pérdida del código** antes de terminar: genere uno nuevo por consola (ver 4).

## 2. Paso a paso

![Paso 1: bienvenida y código de instalación](imagenes/asistente-paso1.jpg)

1. **Bienvenida.** Ingrese el código de `CODIGO_INSTALACION.txt`. Se acepta con o sin guiones y en mayúsculas o minúsculas.
2. **Datos de la institución.** Nombre de la institución, de 3 a 150 caracteres.
   - Se muestra en el inicio de sesión, en el menú, en las páginas públicas de documentos y en las imágenes de los QR.
   - Es el único dato institucional que usa hoy el sistema; no se agregaron campos que el sistema no utilice.
3. **Administrador principal.**
   - Datos:
     - nombre y apellido;
     - **cédula**, que es el identificador con el que inicia sesión (7 u 8 dígitos);
     - correo electrónico (opcional);
     - contraseña y su confirmación.
   - Política de la contraseña:
     - al menos 12 caracteres;
     - 3 de estos 4 tipos: minúsculas, mayúsculas, números y símbolos;
     - no puede contener la cédula ni el nombre.
   - La contraseña se guarda con *hash* bcrypt.
4. **Configuración inicial.** Un elemento por línea:
   - **Departamentos y áreas:** servicios que solicitan traslados y agrupan usuarios.
   - **Servicios y especialidades:** categorías de documentos. Vienen 44 sugeridas; las que quite quedan inactivas, no se borran.
   - **Lugares institucionales:** origen y destino de los traslados.
   - **Parámetros generales:** largo mínimo de contraseña para los usuarios, intentos antes del bloqueo, minutos de bloqueo, inactividad de la sesión, respuestas mínimas para mostrar estadísticas de encuestas, duración estimada de un traslado y si se exige acompañante.
5. **Resumen y confirmación.** Revise y confirme. El sistema lo lleva al inicio de sesión.

![Paso 5: resumen antes de confirmar](imagenes/asistente-resumen.jpg)

![El asistente en un teléfono](imagenes/asistente-telefono.jpg)

## 3. Después del asistente

1. Inicie sesión con la cédula y la contraseña del administrador. Guárdelas en un lugar seguro y **borre `CODIGO_INSTALACION.txt`**.
2. **Separación de funciones.** El administrador general administra usuarios, roles, catálogos, parámetros y auditoría, pero **no** opera traslados ni documentos. Para operar:
   - cree usuarios en *Administración › Usuarios*: deberán cambiar su contraseña inicial en el primer ingreso;
   - asígneles roles: Solicitante, Gestor de traslados, Gestor de flota, Personal de traslado, Gestor de documentos, etc.

   Nadie puede asignarse roles a sí mismo. Conviene crear un **segundo administrador** para respaldo.
3. En *Administración › Catálogos y configuración*, complete:
   - tipos de traslado;
   - prioridades;
   - calendario de fechas especiales (vienen los feriados nacionales de Uruguay);
   - lugares;
   - parámetros.

   En *Flota › Vehículos*, cargue las unidades.
4. Si la institución usará documentos confidenciales, otorgue el permiso *Gestionar documentos confidenciales* a un rol en *Administración › Roles y permisos*. Por defecto ningún rol lo tiene.
5. Para que los pacientes abran los QR desde sus teléfonos, el sistema debe ser accesible en la red con la dirección configurada en `SIGSM_URL_BASE`. Ver `MANUAL_DOCKER.pdf`, «Publicación».

## 4. Situaciones especiales

**Se perdió el código antes de terminar el asistente.** Genere uno nuevo; el anterior deja de funcionar:

```
docker compose --project-directory docker -f docker/docker-compose.yml --env-file docker/.env exec app php /opt/sigsm/database/instalacion.php nuevo-codigo
```

En la modalidad nativa (Linux):

```
sudo env $(sudo cat /etc/sigsm-institucional.env | xargs) php /opt/sigsm-institucional/database/instalacion.php nuevo-codigo
```

**Se olvidó la contraseña del único administrador:** use `restablecer-contrasena CEDULA` con el mismo método. Emite una contraseña temporal, que debe cambiarse al ingresar, y deja constancia en la auditoría.

**Se quiere empezar de nuevo:** ver «Reconstrucción» en `MANUAL_RESPALDOS_Y_RESTAURACION.pdf`. No existe un botón de borrado en el panel.
