# Manual de instalación nativa (sin Docker)

La modalidad nativa usa el servidor web, PHP y MySQL instalados en el propio equipo. A diferencia de Docker, **depende de los paquetes del sistema**:

- en Linux, el instalador los descarga de los repositorios de la distribución, **lo que requiere Internet**, salvo que ya estén instalados;
- en Windows, PHP y MySQL se instalan aparte, antes de ejecutar el instalador.

## 1. Linux

### 1.1 Compatibilidad

| Distribución | Estado |
|---|---|
| **Ubuntu 24.04 LTS** (PHP 8.3, MySQL 8.0, Apache 2.4) | **Probada**: Demo e Institucional instaladas en el mismo equipo, con pruebas funcionales, respaldo y restauración |
| Ubuntu 22.04 (PHP 8.1) | Prevista, **no probada** |
| Fedora, RHEL 9, Rocky, Alma (dnf; `httpd`, `mysql-server`) | Prevista, **no probada** |
| Debian, openSUSE, Arch | **No soportadas**: solo ofrecen MariaDB, y S.I.G.S.M. requiere MySQL 8 (restricciones CHECK, columnas generadas, `RANDOM_BYTES`, intercalación `utf8mb4_0900`). Use Docker, o instale MySQL 8 desde el repositorio oficial de MySQL y ejecute con `SIGSM_MYSQL_EXISTENTE=1` |

### 1.2 Instalar

```
cd 01_SIGSM_DEMO                         # o 02_SIGSM_INSTITUCIONAL
sudo bash nativo/INSTALAR_NATIVO_LINUX.sh            # agregar --red para publicar en la red local
```

**El instalador:**

1. Detecta la distribución (`/etc/os-release`).
2. Si faltan PHP, MySQL o Apache, los instala con el gestor de paquetes. Si ya están, los usa.
3. Comprueba:
   - PHP 8.1 o superior;
   - las extensiones `pdo_mysql`, `mbstring`, `fileinfo` e `iconv`;
   - que la base sea MySQL y no MariaDB.
4. Copia la aplicación a `/opt/sigsm-<tipo>`:
   - el código es de root y de solo lectura;
   - la carpeta de documentos pertenece a `www-data`, con permisos 750.
5. Crea la base `sigsm_<tipo>` y los usuarios `sigsm_<tipo>_app` (solo DML, tabla por tabla) y `sigsm_<tipo>_migra`, con contraseñas aleatorias.
6. Aplica las migraciones.
7. Guarda la configuración en `/etc/sigsm-<tipo>.env` (permisos 600).
8. Crea el sitio de Apache `sigsm-<tipo>` en el puerto 8181 (Demo) u 8182 (Institucional), con las mismas restricciones que la imagen Docker:
   - carpetas internas y documentos inaccesibles por HTTP;
   - cabeceras de seguridad.
9. Solo en la Institucional, prepara la base limpia y deja `CODIGO_INSTALACION.txt` en la carpeta de la instalación.

Demo e Institucional pueden convivir en el mismo MySQL: usan bases y usuarios distintos, sin permisos cruzados. Esto está verificado.

### 1.3 Uso diario

Los mismos scripts que en Docker detectan la modalidad nativa. Ejecútelos con `sudo`:

| Acción | Comando |
|---|---|
| Iniciar | `sudo bash INICIAR_LINUX.sh` |
| Detener | `sudo bash DETENER_LINUX.sh` (deshabilita el sitio de Apache; MySQL sigue funcionando) |
| Estado | `bash ESTADO_SISTEMA.sh` |
| Respaldar | `sudo bash RESPALDAR_LINUX.sh` |
| Restaurar | `sudo bash RESTAURAR_LINUX.sh respaldos/AAAAMMDD-HHMMSS` |

Los respaldos nativos usan el mismo formato que los de Docker y se pueden restaurar en cualquiera de las dos modalidades.

## 2. Windows (sin Docker)

> **Alcance y estado.** Es para **capacitación o evaluación en un solo equipo**. Usa el servidor web integrado de PHP en `127.0.0.1`, que no es adecuado para un uso institucional con varios usuarios. **No se probó en Windows.** Sí se probó su componente principal, el enrutador `nativo/router.php` con el servidor integrado de PHP, en Linux: pruebas funcionales completas y bloqueo de las carpetas internas.

### 2.1 Requisitos (se instalan aparte)

1. **PHP 8.1 o superior para Windows** (x64, *Non Thread Safe*), descomprimido por ejemplo en `C:\php`. En `php.ini`, habilite:

   ```
   extension=pdo_mysql
   extension=mbstring
   extension=fileinfo
   extension=openssl
   ```

2. **MySQL Server 8.0.16 o superior para Windows** (*MySQL Installer*), en ejecución, con la contraseña de root a mano. MariaDB y XAMPP con MariaDB **no** sirven.
3. Windows 10 1803 o superior, que incluye `tar` para extraer los documentos de la demo.

### 2.2 Instalar

Ejecute `nativo\INSTALAR_NATIVO_WINDOWS.bat` desde la carpeta de la instalación. Si no encuentra `php.exe` o `mysql.exe`, indíquelos:

```
powershell -ExecutionPolicy Bypass -File herramientas\lanzar.ps1 -Accion instalar-nativo -Php C:\php\php.exe -Mysql "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe"
```

El instalador:

- pide la contraseña de root de MySQL, que no se guarda: se usa a través de un archivo temporal protegido que se borra al terminar;
- crea la base `sigsm_<tipo>` y sus usuarios, y aplica las migraciones y los permisos;
- guarda la configuración en `nativo\sigsm.env`, legible solo por su usuario;
- inicia el servidor en `http://127.0.0.1:8181` (Demo) o `:8182` (Institucional).

### 2.3 Uso diario

- **Iniciar y detener:** `INICIAR_WINDOWS.bat` y `DETENER_WINDOWS.bat`. Mientras el sistema esté en uso, deje abierta la ventana minimizada de PHP.
- **Respaldos en esta modalidad:** use MySQL Workbench o `mysqldump` (ver `MANUAL_RESPALDOS_Y_RESTAURACION.pdf`).
