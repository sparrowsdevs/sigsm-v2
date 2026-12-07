<!-- tipo: MANUAL DE INSTALACIÓN | titulo_corto: Instalación en Linux | alcance: Demo e Institucional (modalidad Docker) -->
# Manual de instalación en Linux

## 1. Antes de empezar

La distribución trae dos instalaciones independientes, que no comparten base de datos, documentos ni configuración:

| | Demo | Institucional |
|---|---|---|
| Carpeta | `01_SIGSM_DEMO` | `02_SIGSM_INSTITUCIONAL` |
| Para qué sirve | Presentaciones y capacitación | Puesta en marcha en una institución |
| Datos | Ficticios, ya cargados | Ninguno: sin usuarios, pacientes ni documentos |
| Primer ingreso | Cuentas de demostración que lista la pantalla de inicio | Asistente de configuración y creación del administrador |
| Dirección | `http://127.0.0.1:8181` | `http://127.0.0.1:8182` |

Este manual explica la modalidad **Docker**, que recomendamos porque funciona sin Internet: las imágenes del sistema vienen dentro de la distribución. La instalación sin Docker se describe en el *Manual de instalación nativa*.

## 2. Requisitos

| Requisito | Detalle |
|---|---|
| Sistema | Linux de 64 bits (x86_64). Probado en Debian 12 con Docker 29.4 |
| Docker | Docker Engine 20.10 o superior con Docker Compose v2 (`docker compose version`) |
| Herramientas | `bash`, `gzip`, `sha256sum` y `curl`, presentes en las distribuciones habituales |
| Memoria y disco | 4 GB de RAM (8 recomendados) y 3 GB libres por instalación, más los respaldos |
| Permisos | Usuario incluido en el grupo `docker`, o uso de `sudo` |

Docker Engine no viene incluido; se instala una sola vez desde los repositorios oficiales de Docker o de la distribución. En Debian o Ubuntu, por ejemplo:

```
sudo apt-get install docker.io docker-compose-v2        # o el paquete oficial docker-ce
sudo usermod -aG docker $USER                           # luego cerrar sesión y volver a entrar
sudo systemctl enable --now docker                      # arranque automático con el equipo
```

En distribuciones con SELinux (Fedora, RHEL y derivadas), Docker puede rechazar los archivos montados desde la carpeta de la distribución. En ese caso conviene copiarla a la carpeta personal y aplicar `chcon -Rt container_file_t` sobre ella. Este escenario no fue probado.

## 3. Copia y verificación

Copie la carpeta completa al disco, por ejemplo en `~/SIGSM_USB_DISTRIBUTION`. Los pendrives con FAT32 o exFAT no conservan el permiso de ejecución de los archivos, por eso los comandos de este manual se escriben como `bash archivo.sh`.

Antes de instalar, verifique que la copia esté completa:

```
bash 04_VERIFICACION/VERIFICAR_LINUX.sh
```

El resultado esperado es «Todos los archivos coinciden con sus sumas SHA-256».

## 4. Primera puesta en marcha

```
cd 01_SIGSM_DEMO              # o 02_SIGSM_INSTITUCIONAL
bash INICIAR_LINUX.sh
```

La primera vez, el script verifica y carga las imágenes incluidas, genera `docker/.env` con contraseñas aleatorias (permisos 600) y crea la base de datos. En la Demo la base queda con los datos ficticios; en la Institucional queda vacía y se genera `CODIGO_INSTALACION.txt` (permisos 600), que pide el asistente de configuración. En nuestro equipo de pruebas la Demo quedó lista en unos 50 segundos y la Institucional en unos 40.

Para que otros equipos o teléfonos de la red local accedan al sistema (por ejemplo, para escanear los QR), haga la primera instalación con `bash INICIAR_LINUX.sh --red`. El sistema queda publicado en la IP del equipo por HTTP; si hay un firewall activo, habilite el puerto correspondiente, por ejemplo `sudo ufw allow 8182/tcp`.

## 5. Uso diario

| Tarea | Comando (desde la carpeta de la instalación) |
|---|---|
| Iniciar | `bash INICIAR_LINUX.sh` |
| Detener (conserva los datos) | `bash DETENER_LINUX.sh` |
| Consultar el estado | `bash ESTADO_SISTEMA.sh` |
| Respaldar | `bash RESPALDAR_LINUX.sh` |
| Restaurar | `bash RESTAURAR_LINUX.sh respaldos/AAAAMMDD-HHMMSS` |
| Demo: volver a los datos originales | `bash herramientas/REINICIAR_DATOS_DEMO_LINUX.sh` |
| Institucional: reconstruir desde cero | `bash herramientas/RECONSTRUIR_INSTALACION_LINUX.sh` |

Los contenedores están configurados con la política `unless-stopped`: cuando Docker arranca con el equipo, vuelven a funcionar solos, salvo que se los haya detenido con `DETENER_LINUX.sh`. Es el comportamiento estándar de Docker, pero no lo comprobamos con un reinicio real del equipo de pruebas. Si después de reiniciar el sistema no responde, basta con ejecutar `INICIAR_LINUX.sh`.

## 6. Solución de problemas

| Situación | Qué hacer |
|---|---|
| «Docker no responde o su usuario no tiene permiso» | `sudo systemctl start docker`; agregue su usuario al grupo `docker` o use `sudo` |
| «Falta el complemento docker compose» | Instale `docker-compose-plugin` (o `docker-compose-v2`) |
| El puerto está ocupado | Antes de la primera instalación, cambie `PUERTO=` en `instalacion.conf` |
| El sistema no responde después de iniciar | Revise `bash ESTADO_SISTEMA.sh` y los registros: `docker logs sigsm-demo-app-1` o `docker logs sigsm-institucional-app-1` |
