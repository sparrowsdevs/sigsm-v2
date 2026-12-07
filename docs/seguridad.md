# Seguridad — S.I.G.S.M. V2

Los controles de seguridad del producto están descritos en [`README.md`, sección «Seguridad y control de acceso»](../README.md#seguridad-y-control-de-acceso) y en `distribucion/documentacion/fuentes/INFORME_AUDITORIA_AUTENTICACION_INSTITUCIONAL.md`. Este documento **no los redefine ni los interpreta**: indica dónde están y cómo se protegen.

## Políticas del producto protegidas

Las políticas funcionales y de seguridad de S.I.G.S.M. V2 (roles, permisos y alcances, circuito de traslados, autenticación, CSRF, auditoría, acceso público por QR, parámetros y configuración del servidor) **solo se modifican con aprobación del equipo**. Su revisión está reservada para una reunión del equipo.

Archivos principales donde residen, con su huella SHA-256 en la versión 2.0.8 (`ce44965`). Se muestran los primeros 16 caracteres:

| Archivo | SHA-256 |
|---|---|
| `Servicios Comunes/Permisos/Autorizacion.php` | `05d49252b8a1ad6a…` |
| `Servicios Comunes/Seguridad/AccesoPublico.php` | `020253817b5419f1…` |
| `Servicios Comunes/Seguridad/Csrf.php` | `e403a93835bceb13…` |
| `Servicios Comunes/Seguridad/Http.php` | `49ee430013a60559…` |
| `Servicios Comunes/Configuracion/Parametros.php` | `60954244fc42c444…` |
| `Servicios Comunes/Configuracion/configuracion.php` | `8d69d1677c89370a…` |
| `Servicios Comunes/Auditoria/Auditoria.php` | `55e29519ff55fb77…` |
| `Servicios Comunes/Autenticacion/AuthController.php` | `84ae5192e671cf49…` |
| `database/migraciones/0001_rbac_areas_auditoria.sql` | `d89dc52906f5aa9e…` |
| `database/migraciones/0005_permisos_configuracion.sql` | `86dd313b4e94b91b…` |
| `database/usuarios-bd.sh` | `886166708178c725…` |
| `docker/apache/sigsm.conf` | `58c37a0d20740356…` |
| `docker/php/sigsm.ini` | `b133a4edabb44655…` |

Verificación: `git show v2.0.8:"<archivo>" | sha256sum`. Un Pull Request que cambie alguno de estos archivos debe declararlo en el título y contar con la aprobación del equipo.

## Secretos

- La configuración se recibe por variables de entorno (`entorno-v2/.env`, excluido por `.gitignore`). La plantilla es `entorno-v2/.env.example`.
- El `.gitignore` excluye además credenciales, volcados, informes de despliegue y documentos de continuidad con datos de infraestructura.
- Los datos de `database/datos-prueba/` son ficticios.

## Repositorio público

**Al 2026-12-07 este repositorio es público.** Todo lo que se sube queda visible. Antes de cada push:

- revisar que no haya secretos, direcciones de servidores ni datos personales;
- no subir informes de despliegue ni documentos internos.

Si el repositorio pasa a ser privado, hay que revisar este apartado.
