# Manual de la modalidad Docker

Describe cómo está armada la modalidad Docker de cada instalación, cómo administrarla y cómo publicarla para uso real.

## 1. Componentes

Cada instalación (Demo o Institucional) es un **proyecto de Docker Compose independiente**:

| Elemento | Demo | Institucional |
|---|---|---|
| Proyecto | `sigsm-demo` | `sigsm-institucional` |
| Puerto (en 127.0.0.1) | 8181 | 8182 |
| Contenedores | `sigsm-demo-app-1`, `sigsm-demo-db-1` | `sigsm-institucional-app-1`, `sigsm-institucional-db-1` |
| Volúmenes | `sigsm-demo_bd`, `sigsm-demo_documentos` | `sigsm-institucional_bd`, `sigsm-institucional_documentos` |
| Entorno | `SIGSM_ENTORNO=prueba` (el login lista las cuentas ficticias) | `SIGSM_ENTORNO=produccion` |

**Servicios:**

- **db**: MySQL 8.4 (imagen oficial `mysql:8.4`). La primera vez carga:
  - en la Demo, el volcado ficticio (`datos/base.sql.gz`);
  - en la Institucional, el esquema base.

  Después de esa carga se aplican las migraciones y se crean los usuarios de base de datos de mínimo privilegio. MySQL no se publica fuera de la red interna del proyecto.
- **app**: Apache con PHP 8.3 y el código de S.I.G.S.M. (imagen `sigsm-app:2.0.8`). Las herramientas de consola (`migrar.php`, `instalacion.php`, `usuarios-bd.sh`) están en `/opt/sigsm/database`, fuera de la carpeta web.

**Archivos de cada instalación:**

| Archivo | Contenido |
|---|---|
| `instalacion.conf` | Tipo, proyecto, puerto, versión e imágenes (sin secretos) |
| `docker/docker-compose.yml` | Definición de los servicios (`pull_policy: never`: nunca descarga de Docker Hub) |
| `docker/imagenes/*.tar.gz` | Imágenes exportadas (`docker save`) y su `SHA256SUMS` |
| `docker/.env` | **Se genera en cada equipo.** Contraseñas de MySQL, token del QR y URL base. Permisos 600 (en Windows, solo el usuario). No se copia ni se comparte |
| `docker/.instalado` | Marca de instalación completada |
| `aplicacion/` | Código completo (también lo usa la instalación nativa) |

## 2. Funcionamiento sin Internet

- Las imágenes se cargan desde los archivos TAR incluidos (`docker load`), después de verificar su SHA-256.
- Compose tiene `pull_policy: never`: si faltara una imagen, informa el error en lugar de descargarla.
- La interfaz no usa recursos externos: las fuentes y los íconos están en `/assets/fuentes`. Esto se verificó en el navegador: ninguna petición a otros dominios.

## 3. Comandos útiles

Desde la carpeta de la instalación:

```
docker compose --project-directory docker -f docker/docker-compose.yml --env-file docker/.env ps
docker compose --project-directory docker -f docker/docker-compose.yml --env-file docker/.env logs -f app
docker compose --project-directory docker -f docker/docker-compose.yml --env-file docker/.env exec app php /opt/sigsm/database/migrar.php estado
docker compose --project-directory docker -f docker/docker-compose.yml --env-file docker/.env exec app php /opt/sigsm/database/instalacion.php estado
```

**Restablecer la contraseña de un usuario** (por ejemplo, el único administrador), por consola y con auditoría:

```
docker compose --project-directory docker -f docker/docker-compose.yml --env-file docker/.env exec app php /opt/sigsm/database/instalacion.php restablecer-contrasena CEDULA
```

Emite una contraseña temporal que debe cambiarse al ingresar.

## 4. Actualizar a una versión nueva

Cuando haya una distribución nueva:

1. Respalde: `RESPALDAR_LINUX.sh` o `RESPALDAR_WINDOWS.bat`.
2. Cargue la imagen nueva: `docker load -i sigsm-app.tar.gz`.
3. Cambie `IMAGEN_APP` en `instalacion.conf` y la imagen del servicio `app` en `docker/docker-compose.yml`.
4. Recree la aplicación y aplique las migraciones:

   ```
   docker compose … up -d app
   docker compose … exec app php /opt/sigsm/database/migrar.php aplicar
   ```

   Luego vuelva a ejecutar `usuarios-bd.sh` como en `INICIAR_LINUX.sh` (función `usuarios_bd`).

## 5. Publicación para uso real (HTTPS)

La distribución publica S.I.G.S.M. **solo en 127.0.0.1**, o en la red local con `--red`/`-Red`, **por HTTP**. Para el uso con pacientes y teléfonos se recomienda un servidor con un nombre de dominio y HTTPS. Para eso:

1. Ponga delante un proxy inverso con certificado. Por ejemplo, Caddy, que no viene incluido:

   ```
   sigsm.ejemplo.uy {
       reverse_proxy 127.0.0.1:8182
   }
   ```

2. En `docker/.env`, defina:
   - `SIGSM_URL_BASE=https://sigsm.ejemplo.uy` (es la dirección que se codifica en los QR);
   - `SIGSM_CONFIAR_PROXY=1`, agregada además al `environment` del servicio `app`. Así la cookie se marca `Secure` y se registra la IP real.
3. Recree la aplicación (`up -d app`).
4. Mantenga el puerto de la aplicación cerrado hacia el exterior: solo el proxy debe llegar a él.

## 6. Desinstalar

1. Respalde.
2. Ejecute `docker compose … down -v`. **Borra la base y los documentos.**
3. Opcionalmente, quite las imágenes:

   ```
   docker image rm sigsm-app:2.0.8 mysql:8.4
   ```

   Antes, verifique que ningún otro proyecto las use.
