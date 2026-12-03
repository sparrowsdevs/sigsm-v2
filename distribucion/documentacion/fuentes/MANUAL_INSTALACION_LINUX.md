# Manual de instalación en Linux

Instalación de S.I.G.S.M. en Linux en la modalidad **Docker**, que es la recomendada y funciona sin Internet porque las imágenes vienen incluidas. Para instalar sin Docker, ver `MANUAL_INSTALACION_NATIVA.pdf`.

## 1. Requisitos

| Requisito | Detalle |
|---|---|
| Sistema | Linux de 64 bits (x86_64) con Docker Engine. **Probado en Debian 12** con Docker 29.4 |
| Docker | Docker Engine 20.10 o superior con el complemento **Docker Compose v2** (`docker compose version`) |
| Herramientas | `bash`, `gzip`, `sha256sum`, `curl` (presentes en las distribuciones habituales) |
| Memoria y disco | 4 GB de RAM (8 recomendados); 3 GB libres por instalación, más los respaldos |
| Permisos | Su usuario en el grupo `docker`, o ejecutar con `sudo` |

**Docker Engine no viene incluido.** Se instala desde los repositorios oficiales de Docker o de la distribución, lo que requiere Internet una sola vez. Por ejemplo, en Debian o Ubuntu:

```
sudo apt-get install docker.io docker-compose-v2        # o el paquete oficial docker-ce
sudo usermod -aG docker $USER                           # cerrar sesión y volver a entrar
sudo systemctl enable --now docker                      # arranque automático con el equipo
```

> **SELinux** (Fedora, RHEL y derivados): si Docker rechaza los archivos montados desde la carpeta de la distribución, copie la distribución a su carpeta personal y aplique `chcon -Rt container_file_t` sobre ella. Este caso **no fue probado**.

## 2. Copiar y verificar

1. Copie la carpeta completa al disco, por ejemplo a `~/SIGSM_USB_DISTRIBUTION`. Los pendrives FAT32 y exFAT no conservan el permiso de ejecución, por eso los comandos de este manual usan `bash archivo.sh`.
2. Verifique la integridad:

   ```
   bash 04_VERIFICACION/VERIFICAR_LINUX.sh
   ```

   Debe terminar con «Todos los archivos coinciden con sus sumas SHA-256».

## 3. Iniciar

```
cd 01_SIGSM_DEMO              # o 02_SIGSM_INSTITUCIONAL
bash INICIAR_LINUX.sh
```

**La primera vez el script:**

- carga las imágenes incluidas después de verificarlas;
- genera `docker/.env` con contraseñas aleatorias (permisos 600);
- crea la base de datos:
  - en la Demo, con los datos ficticios;
  - en la Institucional, limpia, con el archivo `CODIGO_INSTALACION.txt` (permisos 600);
- deja el sistema funcionando.

**Tiempo medido** en el equipo de prueba: unos 50 segundos para la Demo (incluye cargar la imagen) y unos 40 para la Institucional.

**Direcciones:**

- Demo: `http://127.0.0.1:8181`
- Institucional: `http://127.0.0.1:8182`

**Acceso desde la red local** (por ejemplo, para que los teléfonos escaneen los QR): use `bash INICIAR_LINUX.sh --red` en la **primera** instalación. El sistema queda publicado en la IP del equipo, por HTTP. Si hay firewall, habilite el puerto (por ejemplo, `sudo ufw allow 8182/tcp`).

## 4. Uso diario

| Acción | Comando (desde la carpeta de la instalación) |
|---|---|
| Iniciar | `bash INICIAR_LINUX.sh` |
| Detener (conserva los datos) | `bash DETENER_LINUX.sh` |
| Estado | `bash ESTADO_SISTEMA.sh` |
| Respaldar | `bash RESPALDAR_LINUX.sh` |
| Restaurar | `bash RESTAURAR_LINUX.sh respaldos/AAAAMMDD-HHMMSS` |
| Demo: datos originales | `bash herramientas/REINICIAR_DATOS_DEMO_LINUX.sh` |
| Institucional: reconstruir | `bash herramientas/RECONSTRUIR_INSTALACION_LINUX.sh` |

**Reinicio del equipo.** Los contenedores tienen la política `unless-stopped`: vuelven a arrancar solos cuando arranca Docker, siempre que no se hayan detenido con `DETENER_LINUX.sh`. Para eso Docker debe estar habilitado al inicio (`systemctl enable docker`). Este comportamiento es el estándar de Docker y **no se probó** con un reinicio real del equipo de prueba (ver el informe de validación). Si no volvieran a arrancar, ejecute `INICIAR_LINUX.sh`.

## 5. Problemas frecuentes

| Problema | Solución |
|---|---|
| «Docker no responde o su usuario no tiene permiso» | `sudo systemctl start docker`; agregue su usuario al grupo `docker` o use `sudo` |
| «Falta el complemento docker compose» | Instale `docker-compose-plugin` (o `docker-compose-v2`) |
| Puerto ocupado | Antes de la primera instalación, cambie `PUERTO=` en `instalacion.conf` |
| No responde después de iniciar | `bash ESTADO_SISTEMA.sh`; registros: `docker logs sigsm-demo-app-1` (o `sigsm-institucional-app-1`) |
