# Manual de instalación en Windows

Este manual explica cómo instalar y usar S.I.G.S.M. en **Windows 10 (22H2) u 11 de 64 bits**, en la modalidad **Docker**, que es la recomendada. Hay dos carpetas independientes:

- **01_SIGSM_DEMO**: para mostrar y capacitar, con datos ficticios.
- **02_SIGSM_INSTITUCIONAL**: instalación limpia para una institución.

Los pasos son los mismos en las dos.

> **Estado de validación:** los scripts de Windows (`.bat` y `.ps1`) se escribieron con la misma lógica que los de Linux, que sí se probaron, pero **no se ejecutaron todavía en un equipo Windows**. Antes de usarlos en una institución deben probarse en un equipo Windows real. El resultado de esas pruebas va en `INFORME_VALIDACION_INSTALADORES.md`.

## 1. Requisitos

| Requisito | Detalle |
|---|---|
| Sistema | Windows 10 22H2 (64 bits) o Windows 11 |
| Virtualización | Habilitada en el BIOS/UEFI (Intel VT-x / AMD-V) |
| WSL2 | Subsistema de Windows para Linux, versión 2 (lo instala Docker Desktop) |
| Docker Desktop | 4.x con el motor WSL2. Incluye Docker Compose v2 |
| Memoria | 8 GB recomendados (4 GB mínimo) |
| Disco | 3 GB libres por instalación (imágenes y datos), más los respaldos |
| PowerShell | 5.1 (incluido en Windows) o superior |
| Permisos | Usuario con permisos para usar Docker Desktop |

> **Licencia de Docker Desktop.** Docker Desktop es gratuito para uso personal, educativo y para organizaciones pequeñas. Las organizaciones con más de 250 empleados o más de 10 millones de dólares de facturación anual necesitan una suscripción paga. Es probable que una institución de salud grande esté en ese caso. Antes de usarlo en producción, la institución debe evaluar si le corresponde la suscripción, o bien optar por un servidor Linux con Docker Engine, que es gratuito (ver `MANUAL_INSTALACION_LINUX.pdf`).

**Docker Desktop no viene incluido en la distribución.** Su instalador se descarga desde el sitio oficial de Docker y requiere Internet una sola vez. Las **imágenes de S.I.G.S.M.** sí vienen incluidas: la instalación del sistema no descarga nada.

## 2. Instalar Docker Desktop (una sola vez por equipo)

1. Descargue *Docker Desktop for Windows* del sitio oficial de Docker y ejecute el instalador.
2. Deje marcada la opción **Use WSL 2 instead of Hyper-V**.
3. Reinicie el equipo cuando se lo pida.
4. Abra Docker Desktop y espere a que indique **Engine running**.
5. Opcional: en *Settings › General*, active **Start Docker Desktop when you sign in** para que S.I.G.S.M. vuelva a estar disponible después de reiniciar el equipo.

## 3. Copiar y verificar la distribución

1. Copie la carpeta `SIGSM_USB_DISTRIBUTION` completa al disco, por ejemplo a `C:\SIGSM\`. Evite rutas muy largas y carpetas sincronizadas (OneDrive).
2. Haga doble clic en `04_VERIFICACION\VERIFICAR_WINDOWS.bat`. Debe terminar con **«Los N archivos coinciden con sus sumas SHA-256»**. Si informa archivos dañados, vuelva a copiar la distribución.

## 4. Iniciar S.I.G.S.M.

1. Entre a la carpeta de la instalación que quiere usar: `01_SIGSM_DEMO` o `02_SIGSM_INSTITUCIONAL`.
2. Haga doble clic en **`INICIAR_WINDOWS.bat`**. La primera vez el script:
   - verifica que Docker esté en marcha;
   - carga las imágenes incluidas (`docker\imagenes\*.tar.gz`) después de verificar su suma SHA-256 (puede tardar varios minutos);
   - genera `docker\.env` con contraseñas **aleatorias propias de ese equipo**, legibles solo por su usuario;
   - crea la base de datos:
     - en la Demo, con los datos ficticios;
     - en la Institucional, vacía, y deja el archivo `CODIGO_INSTALACION.txt`;
   - abre el navegador.
3. Las direcciones son:
   - Demo: `http://127.0.0.1:8181`
   - Institucional: `http://127.0.0.1:8182`

En la Institucional, la primera vez aparece el asistente de configuración: siga `MANUAL_PRIMERA_CONFIGURACION.pdf`.

**Acceso desde otros equipos o teléfonos de la red** (por ejemplo, para escanear los QR):

1. Haga la **primera** instalación desde PowerShell, dentro de la carpeta de la instalación:

   ```
   powershell -ExecutionPolicy Bypass -File .\INICIAR_WINDOWS.ps1 -Red
   ```

2. Permita el acceso cuando el Firewall de Windows lo pregunte.

La dirección pasa a ser la IP del equipo en la red local. Es HTTP, sin cifrar: úselo solo en redes de confianza.

## 5. Uso diario

| Acción | Archivo |
|---|---|
| Iniciar | `INICIAR_WINDOWS.bat` |
| Detener (los datos se conservan) | `DETENER_WINDOWS.bat` |
| Ver el estado | `ESTADO_SISTEMA.bat` |
| Respaldar | `RESPALDAR_WINDOWS.bat` (crea `respaldos\AAAAMMDD-HHMMSS`) |
| Restaurar | `RESTAURAR_WINDOWS.bat` (pide la carpeta y que escriba RESTAURAR) |
| Demo: volver a los datos originales | `herramientas\REINICIAR_DATOS_DEMO_WINDOWS.bat` |
| Institucional: reconstruir desde cero | `herramientas\RECONSTRUIR_INSTALACION_WINDOWS.bat` (ver el manual de respaldos) |

Las dos instalaciones pueden funcionar a la vez: usan puertos, contenedores y volúmenes distintos.

## 6. Instalación nativa (sin Docker)

Hay una alternativa sin Docker, con PHP para Windows y MySQL Server 8, para usar S.I.G.S.M. **en un solo equipo**, por ejemplo en una capacitación. Ver `MANUAL_INSTALACION_NATIVA.pdf`.

## 7. Problemas frecuentes

| Problema | Solución |
|---|---|
| «Docker no responde» | Abra Docker Desktop y espere a que indique *Engine running* |
| «El puerto 8181/8182 está ocupado» | Otro programa usa el puerto. Antes de la primera instalación, cambie `PUERTO=` en `instalacion.conf` |
| El script no se ejecuta y se cierra enseguida | Ejecútelo desde PowerShell para ver el mensaje: `powershell -ExecutionPolicy Bypass -File herramientas\lanzar.ps1 -Accion iniciar` |
| Windows bloquea el script descargado | Clic derecho › Propiedades › **Desbloquear** en los `.bat` y `.ps1`, o en el archivo ZIP antes de extraerlo |
| La imagen «no coincide con su suma SHA-256» | La copia está dañada: vuelva a copiar la distribución y verifíquela |
| Los teléfonos no abren el QR | Use la opción `-Red` en la primera instalación (ver 4) o publique el sistema con un dominio y HTTPS (ver `MANUAL_DOCKER.pdf`) |
