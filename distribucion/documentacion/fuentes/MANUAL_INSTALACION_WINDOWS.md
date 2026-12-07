<!-- tipo: MANUAL DE INSTALACIÓN | titulo_corto: Instalación en Windows | alcance: Demo e Institucional (modalidad Docker) -->
# Manual de instalación en Windows

## 1. Antes de empezar

La distribución trae dos instalaciones completamente separadas. Cada una tiene su propia base de datos, sus propios documentos y sus propios archivos de inicio, y pueden funcionar al mismo tiempo en el mismo equipo.

| | Demo | Institucional |
|---|---|---|
| Carpeta | `01_SIGSM_DEMO` | `02_SIGSM_INSTITUCIONAL` |
| Para qué sirve | Presentaciones y capacitación | Puesta en marcha en una institución |
| Datos | Ficticios, ya cargados (usuarios «(Prueba)», pacientes «Paciente Ficticio…», documentos de ejemplo) | Ninguno: sin usuarios, pacientes ni documentos |
| Primer ingreso | Con las cuentas de demostración que lista la pantalla de inicio | Asistente de configuración y creación del administrador |
| Dirección | `http://127.0.0.1:8181` | `http://127.0.0.1:8182` |

En la Demo no deben cargarse datos reales. La Institucional es la que se usa para trabajar.

Este manual cubre la modalidad **Docker**, que es la que recomendamos en Windows: el sistema se instala con todo lo necesario incluido en la distribución y no descarga nada durante la instalación. Para instalar sin Docker, consulte el *Manual de instalación nativa*.

> Los scripts de Windows siguen la misma lógica que los de Linux, que sí probamos de punta a punta, pero todavía **no se ejecutaron en un equipo Windows**. Recomendamos hacer una instalación de prueba con la Demo antes de instalar la versión institucional.

## 2. Requisitos del equipo

| Requisito | Detalle |
|---|---|
| Sistema | Windows 10 22H2 (64 bits) o Windows 11 |
| Virtualización | Habilitada en el BIOS/UEFI (Intel VT-x o AMD-V) |
| Docker Desktop | Versión 4 o superior, con el motor WSL2 (incluye Docker Compose v2) |
| Memoria | 8 GB recomendados; 4 GB como mínimo |
| Disco | 3 GB libres por instalación, más el espacio de los respaldos |

Docker Desktop no viene en la distribución. Se descarga una sola vez desde el sitio oficial de Docker; es el único paso que necesita Internet. Las imágenes de S.I.G.S.M. sí están incluidas.

Tenga en cuenta la licencia de Docker Desktop: es gratuita para uso personal, educativo y para organizaciones pequeñas, pero exige una suscripción paga a las organizaciones de más de 250 empleados o de más de 10 millones de dólares de facturación anual. Una institución de salud grande probablemente esté en ese caso. Si no corresponde contratarla, la alternativa sin costo es un servidor Linux con Docker Engine.

## 3. Instalación de Docker Desktop

Se hace una sola vez por equipo. Ejecute el instalador de Docker Desktop y deje marcada la opción **Use WSL 2 instead of Hyper-V**. Reinicie cuando el instalador lo pida y luego abra Docker Desktop; está listo cuando indica **Engine running**.

Para que S.I.G.S.M. quede disponible cada vez que se enciende el equipo, active en *Settings › General* la opción **Start Docker Desktop when you sign in**.

## 4. Copia y verificación de la distribución

Copie la carpeta `SIGSM_USB_DISTRIBUTION` completa al disco, por ejemplo en `C:\SIGSM\`. Conviene evitar rutas muy largas y carpetas sincronizadas con OneDrive.

Luego ejecute `04_VERIFICACION\VERIFICAR_WINDOWS.bat`. El script compara cada archivo con su suma SHA-256 y debe terminar con el mensaje «Los N archivos coinciden con sus sumas SHA-256». Si informa archivos dañados o faltantes, vuelva a copiar la distribución antes de seguir.

## 5. Primera puesta en marcha

Entre a la carpeta de la instalación que corresponda y haga doble clic en **`INICIAR_WINDOWS.bat`**. La primera vez el proceso tarda algunos minutos, porque el script:

1. comprueba que Docker esté funcionando;
2. verifica las imágenes incluidas en `docker\imagenes` y las carga en Docker;
3. genera el archivo `docker\.env` con contraseñas aleatorias propias de ese equipo, que solo puede leer su usuario;
4. crea la base de datos. En la Demo la carga con los datos ficticios; en la Institucional la deja vacía y genera el archivo `CODIGO_INSTALACION.txt`;
5. abre el navegador en la dirección del sistema.

En la instalación institucional aparece entonces el asistente de configuración. Su uso se explica en el *Manual de primera configuración*.

**Acceso desde otros equipos y teléfonos.** Por defecto el sistema solo responde en el propio equipo. Si necesita que otros equipos o teléfonos de la misma red lo abran (por ejemplo, para escanear los códigos QR), haga la primera instalación desde PowerShell, dentro de la carpeta de la instalación:

```
powershell -ExecutionPolicy Bypass -File .\INICIAR_WINDOWS.ps1 -Red
```

Cuando el Firewall de Windows pregunte, permita el acceso. El sistema queda publicado en la IP del equipo, por HTTP y sin cifrado, por lo que solo debe usarse en redes de confianza.

## 6. Uso diario

| Tarea | Archivo |
|---|---|
| Iniciar el sistema | `INICIAR_WINDOWS.bat` |
| Detenerlo (los datos se conservan) | `DETENER_WINDOWS.bat` |
| Consultar el estado | `ESTADO_SISTEMA.bat` |
| Hacer un respaldo | `RESPALDAR_WINDOWS.bat` (lo guarda en `respaldos\AAAAMMDD-HHMMSS`) |
| Restaurar un respaldo | `RESTAURAR_WINDOWS.bat` (pide la carpeta y que escriba RESTAURAR) |
| Demo: volver a los datos originales | `herramientas\REINICIAR_DATOS_DEMO_WINDOWS.bat` |
| Institucional: reconstruir desde cero | `herramientas\RECONSTRUIR_INSTALACION_WINDOWS.bat` |

Los respaldos y la reconstrucción se explican en el *Manual de respaldos y restauración*.

## 7. Solución de problemas

| Situación | Qué hacer |
|---|---|
| «Docker no responde» | Abra Docker Desktop y espere a que indique *Engine running* |
| «El puerto 8181/8182 está ocupado» | Otro programa usa ese puerto. Antes de la primera instalación, cambie el valor `PUERTO=` en `instalacion.conf` |
| La ventana se cierra sin mostrar el error | Ejecute desde PowerShell: `powershell -ExecutionPolicy Bypass -File herramientas\lanzar.ps1 -Accion iniciar` |
| Windows bloquea los scripts | Clic derecho › Propiedades › **Desbloquear** en los `.bat` y `.ps1`, o sobre el archivo ZIP antes de extraerlo |
| Una imagen «no coincide con su suma SHA-256» | La copia está dañada: vuelva a copiar la distribución y verifíquela |
| Los teléfonos no abren el QR | Haga la primera instalación con `-Red`, o publique el sistema con un dominio y HTTPS (*Manual de la modalidad Docker*) |
