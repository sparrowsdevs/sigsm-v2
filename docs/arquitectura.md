# Arquitectura — S.I.G.S.M. V2

El diagrama general y la descripción de cada capa están en [`README.md`, sección «Arquitectura»](../README.md#arquitectura). Este documento agrega el criterio de organización. No repite ese contenido.

## Componentes

| Componente | Tecnología | Ubicación |
|---|---|---|
| Aplicación web | PHP 8.3 sin framework, MVC por módulo | `Modulo */`, `Servicios Comunes/` |
| Base de datos | MySQL 8.4, `utf8mb4`, acceso por PDO | `database/` |
| Servidor web | Apache (`php:8.3-apache`) | `Dockerfile`, `docker/` |
| Publicación | Proxy inverso con HTTPS delante del contenedor | Fuera del repositorio |
| Distribución portátil | Imagen Docker o instalación nativa, Windows y Linux | `distribucion/` |

## Criterios

- **Un módulo por dominio** (Traslados, Flota, Documentación, Encuestas, Administración). Cada uno tiene `Modelo/`, `Vista/` y `Controlador/`.
- **Los servicios comunes concentran lo transversal:** sesión, permisos y alcances, CSRF, auditoría, respuestas HTTP, configuración. Los módulos no reimplementan esos controles.
- **El alcance de datos se aplica en SQL** (propio, área o global), dentro de los modelos.
- **Dos usuarios de base de datos:** `sigsm_app`, solo para operaciones sobre datos, y `sigsm_migra`, para cambios de esquema.
- **Esquema versionado** con migraciones numeradas y reversibles (`database/migraciones/`, de 0001 a 0007).
- **Sin dependencias de Internet en tiempo de ejecución:** las fuentes, los íconos y la biblioteca QR están incluidos en el repositorio.

## Relación con S.I.G.S.M. V1

La V1 es otro sistema, con otra base de datos y otro repositorio. El `docker-compose.yml` de la raíz pertenece a la V1. El entorno de la V2 está en `entorno-v2/`.
