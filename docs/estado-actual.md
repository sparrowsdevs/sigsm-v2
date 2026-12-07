# Estado actual — S.I.G.S.M. V2

Fecha de corte: 2026-12-07.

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

- Pull Request de `version/2.0.8` (o de `develop`) hacia `main`.
- Release de GitHub para `v2.0.8`.
- El tag `v2.0.7` figura en `REGISTRO-DE-VERSIONES.md`, pero no existe en el repositorio.
- Los scripts `.sh` de `entorno-v2/` no tienen bit de ejecución en git.
- `generar-hash.php` está en `.gitignore`, pero sigue versionado.
- Revisión de las políticas del producto, reservada a la reunión del equipo (ver `docs/seguridad.md`).
- Manual de usuario de la V2 actualizado a la última versión.
