<!-- tipo: MANUAL TÉCNICO | titulo_corto: Modalidad Docker | alcance: Demo e Institucional | destinatario: Personal técnico responsable de la instalación -->
# Manual de la modalidad Docker

## 1. Cómo está armada cada instalación

Cada instalación es un proyecto de Docker Compose propio, con dos servicios: **db**, que ejecuta MySQL 8.4 a partir de la imagen oficial `mysql:8.4`, y **app**, que ejecuta Apache con PHP 8.3 y el código de S.I.G.S.M. (imagen `sigsm-app:2.0.8`). La base de datos no se publica fuera de la red interna del proyecto; el único puerto expuesto es el de la aplicación.

| | Demo | Institucional |
|---|---|---|
| Proyecto | `sigsm-demo` | `sigsm-institucional` |
| Puerto (en 127.0.0.1) | 8181 | 8182 |
| Contenedores | `sigsm-demo-app-1`, `sigsm-demo-db-1` | `sigsm-institucional-app-1`, `sigsm-institucional-db-1` |
| Volúmenes | `sigsm-demo_bd`, `sigsm-demo_documentos` | `sigsm-institucional_bd`, `sigsm-institucional_documentos` |
| Entorno | `prueba`: la pantalla de inicio lista las cuentas ficticias | `produccion` |

La primera vez que arranca, el servicio **db** carga el volcado ficticio de `datos/base.sql.gz` en la Demo, o el esquema base en la Institucional. A continuación se aplican las migraciones y se crean los usuarios de base de datos con privilegios mínimos. Las herramientas de consola (`migrar.php`, `instalacion.php` y `usuarios-bd.sh`) están dentro de la imagen, en `/opt/sigsm/database`, fuera de la carpeta que publica el servidor web.

Los archivos de cada instalación son los siguientes:

| Archivo | Contenido |
|---|---|
| `instalacion.conf` | Tipo, nombre del proyecto, puerto, versión e imágenes. No contiene secretos |
| `docker/docker-compose.yml` | Definición de los servicios, con `pull_policy: never` para no descargar nunca de Docker Hub |
| `docker/imagenes/*.tar.gz` | Imágenes exportadas con `docker save` y su archivo `SHA256SUMS` |
| `docker/.env` | Se genera en cada equipo: contraseñas de MySQL, token del QR general y dirección base. Permisos 600 (en Windows, solo el usuario). No debe copiarse ni compartirse |
| `docker/.instalado` | Marca de instalación completada |
| `aplicacion/` | Código completo, que también usa la instalación nativa |

## 2. Funcionamiento sin Internet

Las imágenes se cargan desde los archivos TAR incluidos, después de comprobar su suma SHA-256. Como Compose está configurado con `pull_policy: never`, si alguna imagen faltara el sistema informa el error en lugar de intentar descargarla. La interfaz tampoco depende de servicios externos: las fuentes y los íconos se sirven desde el propio sistema. En las pruebas verificamos en el navegador que no se hace ninguna petición a otros dominios.

## 3. Comandos de administración

Todos se ejecutan desde la carpeta de la instalación. Para abreviar, en los ejemplos `dc` reemplaza a:

```
docker compose --project-directory docker -f docker/docker-compose.yml --env-file docker/.env
```

| Tarea | Comando |
|---|---|
| Ver los servicios | `dc ps` |
| Seguir el registro de la aplicación | `dc logs -f app` |
| Estado de las migraciones | `dc exec app php /opt/sigsm/database/migrar.php estado` |
| Estado de la instalación | `dc exec app php /opt/sigsm/database/instalacion.php estado` |
| Contraseña temporal para un usuario | `dc exec app php /opt/sigsm/database/instalacion.php restablecer-contrasena CEDULA` |

El último comando sirve, por ejemplo, cuando el único administrador olvidó su contraseña: emite una contraseña temporal que debe cambiarse al ingresar y deja constancia en la auditoría.

## 4. Actualización a una versión nueva

Cuando se entregue una versión nueva, primero haga un respaldo con `RESPALDAR_LINUX.sh` o `RESPALDAR_WINDOWS.bat`. Luego cargue la imagen nueva con `docker load -i sigsm-app.tar.gz` y actualice el nombre de la imagen en `IMAGEN_APP` (`instalacion.conf`) y en el servicio `app` de `docker/docker-compose.yml`. Por último, recree la aplicación con `dc up -d app`, aplique las migraciones con `dc exec app php /opt/sigsm/database/migrar.php aplicar` y vuelva a asignar los permisos de base de datos ejecutando `usuarios-bd.sh`, de la misma forma que lo hace la función `usuarios_bd` de `herramientas/comun.sh`.

## 5. Publicación para uso real con HTTPS

La distribución deja el sistema disponible solo en el propio equipo (127.0.0.1) o, con la opción `--red`, en la red local, siempre por HTTP. Para el uso con pacientes, que abren los QR desde sus teléfonos, recomendamos un servidor con nombre de dominio y HTTPS.

Para eso se coloca delante un proxy inverso con certificado. Caddy, que no viene incluido, alcanza con una configuración como esta:

```
sigsm.ejemplo.uy {
    reverse_proxy 127.0.0.1:8182
}
```

Después hay que ajustar dos valores en `docker/.env`: `SIGSM_URL_BASE=https://sigsm.ejemplo.uy`, que es la dirección que se codifica en los QR, y `SIGSM_CONFIAR_PROXY=1`, que además debe agregarse al `environment` del servicio `app`. Con esto la cookie de sesión se marca como `Secure` y la auditoría registra la IP real. Por último, recree la aplicación con `dc up -d app`. El puerto de la aplicación debe quedar cerrado hacia el exterior: solo el proxy tiene que poder llegar a él.

## 6. Desinstalación

Haga un respaldo y luego ejecute `dc down -v`, que elimina los contenedores junto con la base y los documentos. Si además quiere liberar el espacio de las imágenes, puede ejecutar `docker image rm sigsm-app:2.0.8 mysql:8.4`, después de comprobar que ningún otro proyecto las usa.
