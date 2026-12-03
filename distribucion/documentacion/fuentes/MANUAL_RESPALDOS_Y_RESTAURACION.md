# Manual de respaldos y restauración

## 1. Qué se respalda

Un respaldo de S.I.G.S.M. es una carpeta `respaldos/AAAAMMDD-HHMMSS` con:

| Archivo | Contenido |
|---|---|
| `base.sql.gz` | Volcado completo de la base (`mysqldump --single-transaction`), con estructura y datos |
| `documentos.tar.gz` | Todos los PDF cargados |
| `RESPALDO.txt` | Tipo de instalación (demo o institucional), versión, fecha y modalidad |
| `SHA256SUMS` | Sumas de verificación de los tres archivos |

**La carpeta queda con permisos 700** (solo el usuario). Contiene datos de la institución: trátela como información confidencial.

**El formato es el mismo** en Docker y en la modalidad nativa de Linux: un respaldo se puede restaurar en cualquiera de las dos.

## 2. Respaldar

| Modalidad | Cómo |
|---|---|
| Docker (Windows) | `RESPALDAR_WINDOWS.bat` |
| Docker (Linux) | `bash RESPALDAR_LINUX.sh` |
| Nativa (Linux) | `sudo bash RESPALDAR_LINUX.sh` |
| Nativa (Windows) | MySQL Workbench o `mysqldump -u root -p --single-transaction --databases sigsm_institucional > base.sql`, más una copia de `aplicacion\Modulo Documentacion\uploads\documentos` |

**Recomendaciones:**

- respalde a diario o antes de cada cambio importante;
- verifique el respaldo (el script ya controla que la base no esté vacía y calcula las sumas);
- copie los respaldos a otro medio fuera del equipo;
- conserve varias versiones.

En Linux se puede programar con `cron`, por ejemplo todos los días a las 2:00:

```
0 2 * * * cd /ruta/02_SIGSM_INSTITUCIONAL && bash RESPALDAR_LINUX.sh >> respaldos/registro.log 2>&1
```

## 3. Restaurar

```
bash RESTAURAR_LINUX.sh respaldos/20261203-101500          # Linux (sudo en la modalidad nativa)
RESTAURAR_WINDOWS.bat                                       # Windows: pide la carpeta
```

**Antes de reemplazar nada, el script:**

1. Verifica las sumas SHA-256 del respaldo.
2. Verifica que el respaldo sea del **mismo tipo** de instalación: un respaldo institucional no se restaura en la Demo, ni al revés.
3. Pide que escriba **RESTAURAR**.
4. Hace un **respaldo automático del estado actual**.

**Después:**

- reemplaza la base y los documentos;
- vuelve a aplicar los permisos de mínimo privilegio del usuario de la aplicación;
- reinicia la aplicación.

## 4. Demo: volver a los datos originales

`herramientas/REINICIAR_DATOS_DEMO_LINUX.sh` o `…_WINDOWS.bat` restaura los datos ficticios de `datos/`. Son un respaldo con el mismo formato, generado con `distribucion/exportar-datos-demo.sh` desde la semilla ficticia. Sirve antes de cada capacitación. Respalda antes y pide confirmación.

## 5. Reconstrucción de la instalación institucional

Es el procedimiento técnico para empezar desde cero (base vacía, asistente nuevo). **No hay ningún botón de borrado en el panel** de S.I.G.S.M.

**Script:** `herramientas/RECONSTRUIR_INSTALACION_LINUX.sh` o `…_WINDOWS.bat`, para la modalidad Docker.

**Control de acceso:** solo puede ejecutarlo quien tiene acceso a la carpeta de instalación y a Docker en el equipo.

**Procedimiento:**

1. El script exige que se escriba exactamente `RECONSTRUIR sigsm-institucional`. Con cualquier otro texto se cancela sin cambios.
2. Hace un respaldo completo y verificable. Si el respaldo falla, **no borra nada**.
3. Elimina los contenedores y volúmenes de **esa** instalación. La Demo no se toca.
4. Ejecute `INICIAR_*`: se crea una base limpia con un **código de instalación nuevo**, y el asistente vuelve a estar disponible.

**Modalidad nativa:** el procedimiento es manual.

1. Respalde.
2. Elimine la base `sigsm_institucional` y la carpeta `/opt/sigsm-institucional`.
3. Elimine `/etc/sigsm-institucional.env`, el sitio de Apache `sigsm-institucional` y el archivo `nativo/.instalado`.
4. Vuelva a ejecutar el instalador nativo.

## 6. Recuperación ante un corte

MySQL (InnoDB) recupera la base después de un corte abrupto. Se verificó con un corte forzado de los contenedores. Después del corte:

1. Ejecute `INICIAR_*`.
2. Compruebe con `ESTADO_SISTEMA`.
3. Si algo no está bien, restaure el último respaldo.
