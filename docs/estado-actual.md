# Estado actual — S.I.G.S.M. V2

Fecha de corte: 2026-12-09 (auditoría integral; ver `AUDITORIA_INTEGRAL_REPOSITORIO.md`).

## Versión

| Elemento | Estado |
|---|---|
| Última versión | **2.0.8**, commit `ce44965`, tag `v2.0.8`, rama `version/2.0.8` |
| Rama `main` | 2.0.6 (`368353e`). La integración de 2.0.8 en `main` queda pendiente de un Pull Request |
| Rama `develop` | `ce44965` (2.0.8), creada el 2026-12-07 |
| Instancia de validación | https://v2.sigsm.xyz ejecuta 2.0.8 desde el 2026-12-05 |
| S.I.G.S.M. V1 | https://sigsm.xyz. Es otro sistema, con otra base de datos y otro repositorio |

## Funcionalidad

La funcionalidad está descrita en `README.md`. La 2.0.8 agrega la distribución portátil, el asistente de primera instalación, las fuentes locales, el nombre de institución configurable, el restablecimiento de contraseña por consola y la identidad visual de Sparrows Devs (ver `REGISTRO-DE-VERSIONES.md`).

## Pendientes conocidos

- Integrar `develop` en `main` (Pull Request #2), con revisión de un integrante distinto del autor.
- El tag `v2.0.7` no existe en el repositorio. Crearlo sobre `2a9cd21` requiere autorización (ver `CLAUDE.md`).
- `generar-hash.php` (herramienta heredada de la V1) está en `.gitignore`, pero sigue versionado. No llega a la imagen ni a la distribución, y Apache lo bloquea. Quitarlo es decisión del equipo.
- Revisión de las políticas del producto, reservada a la reunión del equipo (ver `docs/seguridad.md`).
- Manual de usuario de la V2 actualizado a la última versión.
