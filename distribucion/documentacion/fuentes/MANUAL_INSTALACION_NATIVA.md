<!-- tipo: MANUAL DE INSTALACIÓN | titulo_corto: Instalación nativa | alcance: Demo e Institucional (sin Docker) | destinatario: Personal técnico responsable de la instalación -->
# Manual de instalación nativa (sin Docker)

## 1. Cuándo usar esta modalidad

La instalación nativa usa el servidor web, PHP y MySQL del propio equipo. Es útil cuando no se puede usar Docker, pero tiene una diferencia importante respecto de la modalidad Docker: depende de los paquetes del sistema operativo. En Linux, el instalador los descarga de los repositorios de la distribución, por lo que necesita Internet si todavía no están instalados. En Windows, PHP y MySQL deben instalarse aparte antes de ejecutar el instalador.

Las dos instalaciones de la distribución se comportan igual que en Docker. La **Demo** se instala con sus datos ficticios. La **Institucional** queda vacía y se configura con el asistente descrito en el *Manual de primera configuración*.

## 2. Linux

### 2.1 Distribuciones compatibles

| Distribución | Estado |
|---|---|
| Ubuntu 24.04 LTS (PHP 8.3, MySQL 8.0, Apache 2.4) | Probada: Demo e Institucional en el mismo equipo, con pruebas funcionales, respaldo y restauración |
| Ubuntu 22.04 (PHP 8.1) | Prevista, no probada |
| Fedora, RHEL 9, Rocky y Alma (`dnf`, `httpd`, `mysql-server`) | Prevista, no probada |
| Debian, openSUSE y Arch | No compatibles: solo ofrecen MariaDB |

S.I.G.S.M. necesita MySQL 8. Utiliza restricciones CHECK, columnas generadas, la función `RANDOM_BYTES` y la intercalación `utf8mb4_0900`, que MariaDB no soporta. En las distribuciones que solo traen MariaDB puede usarse la modalidad Docker, o bien instalar MySQL 8 desde el repositorio oficial de MySQL y ejecutar el instalador con `SIGSM_MYSQL_EXISTENTE=1`.

### 2.2 Instalación

```
cd 01_SIGSM_DEMO                         # o 02_SIGSM_INSTITUCIONAL
sudo bash nativo/INSTALAR_NATIVO_LINUX.sh            # agregue --red para publicarlo en la red local
```

El instalador identifica la distribución y reutiliza PHP, MySQL y Apache si ya están instalados; si falta alguno, lo instala con el gestor de paquetes. Antes de seguir, comprueba que la versión de PHP sea 8.1 o superior, que estén las extensiones `pdo_mysql`, `mbstring`, `fileinfo` e `iconv`, y que el motor de base de datos sea MySQL y no MariaDB.

Después copia la aplicación a `/opt/sigsm-<tipo>`. El código queda propiedad de root y en solo lectura; la carpeta de documentos pertenece a `www-data`, con permisos 750. Crea la base `sigsm_<tipo>` con dos usuarios, `sigsm_<tipo>_app` y `sigsm_<tipo>_migra`. El usuario de la aplicación solo tiene los permisos que necesita, tabla por tabla, y las contraseñas de ambos son aleatorias. Luego aplica las migraciones y guarda la configuración en `/etc/sigsm-<tipo>.env`, con permisos 600.

Por último, crea el sitio de Apache `sigsm-<tipo>` en el puerto 8181 (Demo) u 8182 (Institucional), con las mismas restricciones que la imagen Docker: las carpetas internas y los documentos no son accesibles por HTTP, y se envían las cabeceras de seguridad. En la instalación institucional deja además la base preparada y el archivo `CODIGO_INSTALACION.txt` en la carpeta de la instalación.

La Demo y la Institucional pueden convivir en el mismo servidor MySQL: usan bases y usuarios distintos, sin permisos cruzados entre sí. Lo comprobamos en las pruebas.

### 2.3 Uso diario

Se usan los mismos scripts que en Docker: detectan solos que la instalación es nativa. Deben ejecutarse con `sudo`.

| Tarea | Comando |
|---|---|
| Iniciar | `sudo bash INICIAR_LINUX.sh` |
| Detener | `sudo bash DETENER_LINUX.sh` (deshabilita el sitio de Apache; MySQL sigue funcionando) |
| Consultar el estado | `bash ESTADO_SISTEMA.sh` |
| Respaldar | `sudo bash RESPALDAR_LINUX.sh` |
| Restaurar | `sudo bash RESTAURAR_LINUX.sh respaldos/AAAAMMDD-HHMMSS` |

Los respaldos tienen el mismo formato que los de Docker, de modo que un respaldo hecho en una modalidad puede restaurarse en la otra.

## 3. Windows (sin Docker)

Esta variante está pensada para **capacitación o evaluación en un solo equipo**. Usa el servidor web integrado de PHP, que responde solo en `127.0.0.1` y no es adecuado para un uso institucional con varios usuarios. Para ese caso corresponde Docker Desktop o un servidor Linux.

> El instalador de Windows no se ejecutó todavía en un equipo Windows. Sí probamos en Linux su componente principal, el enrutador `nativo/router.php` funcionando con el servidor integrado de PHP: las pruebas funcionales pasaron completas y las carpetas internas quedaron bloqueadas.

### 3.1 Requisitos

Antes de ejecutar el instalador hace falta:

- **PHP 8.1 o superior para Windows** (x64, *Non Thread Safe*), descomprimido por ejemplo en `C:\php`, con las extensiones habilitadas en `php.ini`:

  ```
  extension=pdo_mysql
  extension=mbstring
  extension=fileinfo
  extension=openssl
  ```

- **MySQL Server 8.0.16 o superior** (MySQL Installer), en funcionamiento y con la contraseña de root a mano. MariaDB, incluido el que trae XAMPP, no sirve.
- **Windows 10 1803 o posterior**, que trae el comando `tar` necesario para extraer los documentos de la Demo.

### 3.2 Instalación y uso

Desde la carpeta de la instalación, ejecute `nativo\INSTALAR_NATIVO_WINDOWS.bat`. Si el instalador no encuentra `php.exe` o `mysql.exe`, indique sus rutas así:

```
powershell -ExecutionPolicy Bypass -File herramientas\lanzar.ps1 -Accion instalar-nativo -Php C:\php\php.exe -Mysql "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe"
```

El instalador pide la contraseña de root de MySQL y no la guarda: solo la usa a través de un archivo temporal protegido, que se borra al terminar. Crea la base `sigsm_<tipo>` y sus usuarios, aplica las migraciones y los permisos, guarda la configuración en `nativo\sigsm.env` (legible solo por su usuario) e inicia el servidor en `http://127.0.0.1:8181` (Demo) u `:8182` (Institucional).

Para el uso diario, `INICIAR_WINDOWS.bat` y `DETENER_WINDOWS.bat` arrancan y detienen el servidor. Mientras el sistema esté en uso, la ventana minimizada de PHP debe quedar abierta. En esta modalidad los respaldos se hacen con MySQL Workbench o con `mysqldump`, como se explica en el *Manual de respaldos y restauración*.
