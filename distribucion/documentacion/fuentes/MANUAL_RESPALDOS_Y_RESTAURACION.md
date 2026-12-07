<!-- tipo: MANUAL DE OPERACIÓN | titulo_corto: Respaldos y restauración | alcance: Demo e Institucional | destinatario: Administradores y personal técnico de la institución -->
# Manual de respaldos y restauración

## 1. Contenido de un respaldo

Cada respaldo se guarda en una carpeta `respaldos/AAAAMMDD-HHMMSS` dentro de la instalación y contiene cuatro archivos:

| Archivo | Contenido |
|---|---|
| `base.sql.gz` | Volcado completo de la base de datos, estructura y datos (`mysqldump --single-transaction`) |
| `documentos.tar.gz` | Todos los PDF cargados |
| `RESPALDO.txt` | Tipo de instalación (Demo o Institucional), versión, fecha y modalidad |
| `SHA256SUMS` | Sumas de verificación de los otros tres archivos |

La carpeta queda con permisos 700, accesible solo para el usuario que hizo el respaldo. Un respaldo de la instalación institucional contiene información de la institución y debe tratarse como confidencial. El formato es el mismo en Docker y en la modalidad nativa de Linux, de modo que puede restaurarse en cualquiera de las dos.

## 2. Cómo respaldar

| Modalidad | Procedimiento |
|---|---|
| Docker en Windows | `RESPALDAR_WINDOWS.bat` |
| Docker en Linux | `bash RESPALDAR_LINUX.sh` |
| Nativa en Linux | `sudo bash RESPALDAR_LINUX.sh` |
| Nativa en Windows | Con MySQL Workbench o con `mysqldump -u root -p --single-transaction --databases sigsm_institucional > base.sql`, más una copia de la carpeta `aplicacion\Modulo Documentacion\uploads\documentos` |

Los scripts controlan que el volcado no esté vacío y calculan las sumas de verificación. Recomendamos respaldar todos los días o, como mínimo, antes de cada cambio importante; copiar los respaldos a otro medio fuera del equipo, y conservar varias versiones.

En Linux, el respaldo diario puede programarse con `cron`. Por ejemplo, para todos los días a las 2:00:

```
0 2 * * * cd /ruta/02_SIGSM_INSTITUCIONAL && bash RESPALDAR_LINUX.sh >> respaldos/registro.log 2>&1
```

## 3. Cómo restaurar

```
bash RESTAURAR_LINUX.sh respaldos/20261203-101500          # Linux (con sudo en la modalidad nativa)
RESTAURAR_WINDOWS.bat                                       # Windows: pide la carpeta del respaldo
```

Antes de reemplazar nada, el script verifica las sumas SHA-256 del respaldo y controla que sea del mismo tipo de instalación: un respaldo institucional no puede restaurarse en la Demo, ni al revés. Luego pide que se escriba **RESTAURAR** y hace un respaldo automático del estado actual, por si hubiera que volver atrás. Recién entonces reemplaza la base y los documentos, vuelve a asignar los permisos mínimos del usuario de la aplicación y reinicia el sistema.

## 4. Volver la Demo a sus datos originales

Antes de cada capacitación conviene dejar la Demo como al principio. Para eso está `herramientas/REINICIAR_DATOS_DEMO_LINUX.sh` (o `REINICIAR_DATOS_DEMO_WINDOWS.bat` en Windows), que restaura los datos ficticios de la carpeta `datos/`. Esos datos tienen el mismo formato que un respaldo y se generan con `distribucion/exportar-datos-demo.sh` a partir de la semilla ficticia del proyecto. Como en cualquier restauración, el script respalda antes el estado actual y pide confirmación.

## 5. Reconstrucción de la instalación institucional

Es el procedimiento para empezar desde cero, con una base vacía y el asistente de configuración disponible otra vez. El panel de S.I.G.S.M. no tiene ningún botón de borrado: solo puede hacerlo quien tenga acceso a la carpeta de instalación y a Docker en ese equipo.

En la modalidad Docker se usa `herramientas/RECONSTRUIR_INSTALACION_LINUX.sh` o `RECONSTRUIR_INSTALACION_WINDOWS.bat`. El script exige escribir exactamente `RECONSTRUIR sigsm-institucional`; cualquier otra respuesta lo cancela sin cambios. Antes de borrar hace un respaldo completo y verificable, y si el respaldo falla no elimina nada. Después elimina los contenedores y volúmenes de esa instalación, sin tocar la Demo. Al ejecutar `INICIAR` se crea una base limpia con un código de instalación nuevo.

En la modalidad nativa la reconstrucción es manual. Primero se hace un respaldo. Después se eliminan la base `sigsm_institucional`, la carpeta `/opt/sigsm-institucional`, el archivo `/etc/sigsm-institucional.env`, el sitio de Apache `sigsm-institucional` y el archivo `nativo/.instalado`. Por último se vuelve a ejecutar el instalador nativo.

## 6. Recuperación después de un corte

MySQL recupera la base por sí mismo después de un corte abrupto, como comprobamos al forzar la caída de los contenedores durante las pruebas. Después de un corte, ejecute `INICIAR` y verifique con `ESTADO_SISTEMA` que el sistema responda. Si se detectara algún problema en los datos, restaure el último respaldo.
