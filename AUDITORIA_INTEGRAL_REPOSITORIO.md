# Auditoría integral del repositorio — S.I.G.S.M. V2

- **Fecha:** 2026-12-09
- **Repositorio:** `sparrowsdevs/sigsm-v2` (público)
- **Rama de trabajo:** `fix/auditoria-integral`, creada desde `develop` (`ce44965`)

## 1. Estado inicial

| Elemento | Estado |
|---|---|
| Rama de trabajo local | `version/2.0.8` = `develop` = `ce44965`, árbol limpio, sin archivos sin seguimiento |
| `main` | `368353e` (2.0.6), igual que `origin/main` |
| `develop` | `ce44965` (2.0.8), igual que `origin/develop` |
| Tags | `v2.0.4`, `v2.0.5`, `v2.0.6`, `v2.0.8`. **No existe `v2.0.7`** |
| Pull Requests | #1 `docs/documentacion-repositorio` → `develop` y #2 `develop` → `main`. Los dos estaban abiertos, sin revisiones ni comentarios |
| Issues | Ninguno |
| Conflictos | Ninguno |

## 2. Ramas y commits

Comparación de cada rama contra `develop` y contra `main` (`git rev-list` y `git merge-base --is-ancestor`):

| Rama | Commits que no están en `develop` | ¿Está en `develop`? | ¿Está en `main`? |
|---|---|---|---|
| `main` | 0 | Sí | — |
| `version/2.0.4`, `version/2.0.5`, `version/2.0.6` | 0 | Sí | Sí |
| `version/2.0.7` (`2a9cd21`), `version/2.0.8` (`ce44965`) | 0 | Sí | **No**: los integra el PR #2 |
| `docs/documentacion-repositorio` (`0a6cd7a`) | **1** | **No** | No |
| `v2` (solo local, `d9a59a9` = `version/2.0.4`) | 0 | Sí | Sí |
| `respaldo/*` (solo locales) | Copias de seguridad de la reescritura del 2026-12-02. Se conservan | — | — |

- No hay commits duplicados entre ramas ni trabajo de otros integrantes sin integrar.
- Los commits de Fernando Aguirre (`4b0aff4`, la base de la V1) y de Facundo Brun forman parte de la historia de `develop` y de `main`.
- La única rama terminada sin integrar era `docs/documentacion-repositorio`.

## 3. Observaciones identificadas

Se revisaron los Pull Requests, los TODO/FIXME/HACK, los informes de auditoría anteriores, `docs/estado-actual.md` y el código:

| # | Observación | Ubicación | ¿Es válida? | Resultado |
|---|---|---|---|---|
| 1 | Error fatal (500) al abrir directo por URL el formulario de modificación de solicitudes | `Modulo Ambulancias/Vista/parcial-edicion-solicitud.php` | Sí. Reproducida: «Call to a member function prioridades() on null» | Corregida |
| 2 | Error fatal (500) al abrir directo la barra de navegación | `Servicios Comunes/Vista General/navbar.php` | Sí. Reproducida | Corregida |
| 3 | Encabezado y página 403 abiertos directo: 200 con HTML truncado y error fatal en el registro | `encabezado.php`, `sin-permiso.php` | Sí. Reproducida | Corregida |
| 4 | Cierre de página abierto directo: 200 con un fragmento de HTML | `pie.php` | Sí (menor) | Corregida |
| 5 | Scripts `.sh` sin bit de ejecución. `entorno-v2/probar.sh` fallaba en un clon nuevo porque invoca `./recrear-base-prueba.sh` | 20 scripts | Sí | Corregida en 19. `database/usuarios-bd.sh` no se toca porque es un archivo de políticas protegidas; se ejecuta con `sh` |
| 6 | Falta el tag `v2.0.7` | `REGISTRO-DE-VERSIONES.md` | Sí | **Pendiente de autorización**: el responsable decidió no crearlo por ahora. La rama de documentación ya corrige el registro para no anunciar un tag inexistente |
| 7 | `generar-hash.php` está en `.gitignore`, pero sigue versionado | Raíz | Sí, de bajo riesgo: no llega a la imagen (`.dockerignore`), `construir.sh` lo excluye y Apache lo bloquea | **Pendiente, decisión del equipo**: es una herramienta heredada de la V1, aportada por otro integrante. No se borra trabajo de terceros sin acuerdo |
| 8 | Documentación con datos desactualizados: cantidad de pruebas, bit de ejecución, Release de 2.0.8 ya publicado | README, CLAUDE.md, `docs/` | Sí | Corregida |
| 9 | Contraseñas de prueba en el repositorio | `pruebas/pruebas-integracion.php` (cuentas locales ficticias 1000xxxx); hash bcrypt de semilla en `database/query/sigsm-docker.sql` y en la migración inicial | Ya conocida | **Pendiente, decisión del equipo**: son archivos de pruebas y de políticas o migraciones publicadas, que no se editan. Hay que confirmar que ninguna instancia use esas credenciales |
| 10 | Uniones de cadenas en SQL (`EncuestaModelo`, `SolicitudModelo::idPorCodigo`, catálogos, auditoría, `usuarioModelo`, `inicio.php`) | Varios | **No**: solo se unen nombres de tabla o columna de listas blancas internas y condiciones construidas con parámetros enlazados | Sin cambios |
| 11 | Salidas `<?= $x ?>` sin `esc()` | Vistas | **No**: son enteros, claves internas o valores de `match` | Sin cambios |

## 4. Correcciones realizadas

- Commit `1d25b92`, «Responde 404 al abrir directo los fragmentos de vista».
  - Los 5 fragmentos detectan si son el script de entrada (`get_included_files()[0] === __FILE__`) y en ese caso responden 404 sin ejecutar nada.
  - Es el mismo criterio que se aplicó en 2.0.8 al parcial del QR.
  - Incluidos desde sus pantallas siguen funcionando igual.
- Commit `8d60e8c`, «Marca como ejecutables los scripts de shell»: solo cambia el modo de 19 archivos.
- Commit `cedad25`: merge de `docs/documentacion-repositorio` (PR #1).
- Commit `5fe1574`: documentación actualizada al estado real.

No se modificó ninguna funcionalidad que ya funcionara ni ninguna política protegida. Los 13 archivos de `docs/seguridad.md` coinciden con `v2.0.8` (SHA-256 y modo idénticos).

## 5. Archivos modificados

- **Código:**
  - `Modulo Ambulancias/Vista/parcial-edicion-solicitud.php`
  - `Servicios Comunes/Vista General/navbar.php`
  - `Servicios Comunes/Vista General/encabezado.php`
  - `Servicios Comunes/Vista General/pie.php`
  - `Servicios Comunes/Vista General/sin-permiso.php`
- **Pruebas:** `pruebas/pruebas-integracion.php`, con la sección 17 de 7 pruebas nuevas.
- **Modo de archivo:** 19 scripts `.sh` de `entorno-v2/`, `distribucion/` y `pruebas/`.
- **Documentación:** `README.md`, `CLAUDE.md`, `CHANGELOG.md`, `docs/entorno-desarrollo.md`, `docs/estado-actual.md` y este informe.
- **Desde el PR #1:** `AGENTS.md`, `CLAUDE.md`, `CONTRIBUTING.md`, `CHANGELOG.md`, `README.md`, `REGISTRO-DE-VERSIONES.md` y `docs/`.

## 6. Residuos de herramientas de IA

Se buscó en código, documentación y archivos:

- frases como «as an AI», «AI-generated», «generated by…», «Claude suggested» y fórmulas conversacionales;
- menciones de ChatGPT y Copilot;
- fragmentos de prompts y marcadores de revisión;
- archivos temporales (`.orig`, `.rej`, `.bak`, `.swp`, `.pyc`, `.claude/`, `.cursor`, `.aider`).

- **Archivos:** 0 residuos accidentales. Se conservan los archivos que forman parte deliberada de la metodología de Sparrows Devs: `AGENTS.md` y `CLAUDE.md`. Las coincidencias con `window.prompt` son código legítimo de la interfaz.
- **Historial de commits:** 13 commits publicados en `main` (del 2026-12-02, versiones 2.0.2 a 2.0.4) conservan una línea `Co-Authored-By` de un asistente. **No se modificaron.** Quitarla exige reescribir historia publicada y hacer force push, cosa que esta tarea prohíbe. Además, es un registro legítimo de procedencia. Los commits nuevos no la llevan.

## 7. Integraciones

| Integración | Estado |
|---|---|
| `docs/documentacion-repositorio` → `fix/auditoria-integral` | **Realizada** (merge `cedad25`, sin conflictos) |
| `fix/auditoria-integral` → `develop` | **Pull Request abierto, pendiente de revisión** de un integrante distinto del autor (`CONTRIBUTING.md`). Al integrarlo, el PR #1 queda incluido |
| `develop` → `main` (PR #2) | **Pendiente de revisión.** Por decisión del responsable no se integra ahora. Cuando `develop` reciba la auditoría, el PR #2 la incluirá |
| Tag `v2.0.7` | **Pendiente**, por decisión del responsable |

No se usó force push, reset sobre ramas publicadas ni rebase, y no se borró ninguna rama.

## 8. Pruebas ejecutadas

| Prueba | Resultado |
|---|---|
| `php -l` sobre todos los `.php` (PHP 8.3, contenedor del entorno) | 0 errores |
| `bash -n` sobre los scripts de shell | 0 errores |
| Pruebas de integración antes de los cambios (`ce44965`) | **219 correctas, 0 con fallo** |
| Pruebas de integración después de los cambios (`sh entorno-v2/probar.sh`) | **226 correctas, 0 con fallo** |
| Acceso directo sin sesión a cada `.php` servible | Antes: 2 respuestas 500 y 2 errores fatales en el registro. Después: **0 respuestas 500 y 0 errores fatales**; solo `index.php` (inicio de sesión) devuelve contenido |
| Controles de acceso | Todos los controladores usan `iniciarEndpoint()` y las vistas `protegerVista()`; las excepciones son los fragmentos corregidos y el acceso público por token |
| SQL y migraciones | Consultas preparadas. Solo se interpolan identificadores de listas blancas. Las migraciones publicadas no cambian |
| Secretos | Ni claves privadas, ni tokens, ni direcciones IP públicas. `.env.example` sin valores |

Las pruebas de navegador de versiones anteriores no están versionadas en el repositorio, así que no se ejecutaron.

## 9. Pendientes

1. Revisión e integración del PR de `fix/auditoria-integral` → `develop`.
2. Revisión e integración del PR #2 `develop` → `main`.
3. Tag `v2.0.7`, sobre `2a9cd21`, si se autoriza.
4. Decisión del equipo sobre `generar-hash.php`.
5. Decisión del equipo sobre las credenciales de semilla y de pruebas (punto 9 de la sección 3).
6. Revisión de las políticas del producto, reservada a la reunión del equipo.
7. Manual de usuario de la V2 actualizado.
8. Ramas locales `v2` y `respaldo/*`: se conservan; borrarlas requiere autorización.

## 10. Estado final de `main` y `develop`

- `main`: `368353e` (2.0.6), sin cambios.
- `develop`: `ce44965` (2.0.8), sin cambios hasta que se integre el PR de la auditoría.
- `fix/auditoria-integral`: publicada, con la auditoría completa.

## 11. Último commit verificado

`5fe1574`, en la rama `fix/auditoria-integral`. Es el último commit con código y documentación verificados. Este informe se agrega en el commit siguiente, que solo agrega este archivo.
