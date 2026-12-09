# Auditoría de autoría del historial Git — S.I.G.S.M. V2

- **Fecha:** 2026-12-09
- **Repositorio:** `sparrowsdevs/sigsm-v2` (público)
- **Responsable de la operación:** Miguel Duarte. Autorizó la publicación después de informar al equipo.

Se quitaron de los mensajes de commit las líneas de coautoría atribuidas a un asistente de IA. **No se cambió ningún archivo, autor, fecha ni commit humano.** Este informe deja constancia de la reescritura: no se oculta.

## 1. Atribuciones de IA encontradas

Se revisaron todos los commits alcanzables desde todas las referencias, locales y remotas. Se buscaron `Co-Authored-By`, `Generated with/by` y menciones a Claude, Anthropic, ChatGPT, OpenAI, Copilot, Gemini y Cursor.

| Atribución | Commits |
|---|---|
| `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` | **21** en total: 13 en ramas y tags publicados, y 8 solo en ramas locales de respaldo |
| Otras atribuciones de IA (ChatGPT, Copilot, etc.) | 0 |
| Coautorías de personas (`Co-Authored-By` humanas) | 0 |
| Firmas GPG en commits o tags | 0: ninguna firma pierde validez |

## 2 y 3. Commits originales y reescritos

Se reescribieron 56 commits:
- los 13 que tenían la línea de IA;
- 43 descendientes, que cambian de hash solo porque cambió el de su padre.

El commit raíz `4b0aff4` (ferjesam26, base de la V1) no cambia.

| Original | Reescrito | Fecha | Autor | Tenía línea de IA | Mensaje |
|---|---|---|---|---|---|
| `c7cb3a3` | `3aa575a` | 2026-12-02 | Miguel Duarte | Sí | build(v2): entorno Docker aislado, migraciones reversibles y semilla ficticia |
| `cba2c26` | `d6a60fb` | 2026-12-02 | Miguel Duarte | Sí | feat(v2): roles y permisos combinables, sesión revalidada, CSRF y auditoría |
| `8045467` | `9702ff4` | 2026-12-02 | Miguel Duarte | Sí | feat(v2): circuito solicitud, aprobación, planificación y traslado; flota |
| `b948d59` | `73612d1` | 2026-12-02 | Miguel Duarte | Sí | feat(v2): documentación confidencial y encuestas con períodos y comentarios paginados |
| `0994497` | `76344c1` | 2026-12-02 | Miguel Duarte | Sí | feat(v2): administración de usuarios, roles, catálogos y auditoría |
| `0454b66` | `e9d5b19` | 2026-12-02 | Miguel Duarte | Sí | test(v2): 131 pruebas de integración y verificación no destructiva |
| `24d4fde` | `8381636` | 2026-12-02 | Miguel Duarte | Sí | docs(v2): informe de cierre 2.0.2 y textos neutros en la semilla de la instancia compartida |
| `acfad46` | `76cc4bb` | 2026-12-02 | Miguel Duarte | Sí | feat(v2): búsqueda del funcionario en Mis solicitudes (texto, tipo y fechas) dentro de su alcance |
| `2fbff68` | `961a9c9` | 2026-12-02 | Miguel Duarte | Sí | test(v2): verificación de solo lectura del perfil funcionario en una instancia desplegada |
| `58d6f22` | `6dbaf32` | 2026-12-02 | Miguel Duarte | Sí | fix(v2): la cabecera de página dejaba un hueco de 320 px en celulares |
| `24dc466` | `355a842` | 2026-12-02 | Miguel Duarte | Sí | docs(v2): informe de cierre con 2.0.3 y 2.0.4; continuidad fuera del repositorio |
| `fa8c202` | `e3e70ff` | 2026-12-02 | Miguel Duarte | Sí | chore(v2): cuentas de prueba de la instancia compartida sin vencimiento automático |
| `d9a59a9` | `44a7d1d` | 2026-12-02 | Miguel Duarte | Sí | docs(v2): cuentas de prueba sin vencimiento y revisión previa a la publicación |
| `41151c4` | `09fcf58` | 2026-12-02 | Miguel Duarte | No (descendiente) | Agrega filtros en tiempo real y detalle en ventana |
| `224b20e` | `4a772d6` | 2026-12-02 | Miguel Duarte | No (descendiente) | Mejora filtros y colores de las estadísticas |
| `84d1fe5` | `aac91a9` | 2026-12-02 | Miguel Duarte | No (descendiente) | Ajusta formulario de solicitud, tarjetas de documentos e íconos |
| `ec862fd` | `dd4da0a` | 2026-12-02 | Miguel Duarte | No (descendiente) | Agrega script de textos neutros para datos de prueba |
| `7252f4a` | `bce769e` | 2026-12-02 | Miguel Duarte | No (descendiente) | Agrega pruebas de las observaciones de la versión 2.0.5 |
| `56692bf` | `ad6260d` | 2026-12-02 | Miguel Duarte | No (descendiente) | Actualiza documentación de la versión 2.0.5 |
| `31cc27e` | `06b1ee7` | 2026-12-02 | facundobrun | No (descendiente) | feat: actualizar proyecto con código v2 |
| `8e6a7ee` | `8d3dc1e` | 2026-12-02 | Miguel Duarte | No (descendiente) | Integra main en version/2.0.5 |
| `7ceb485` | `bb70eea` | 2026-12-02 | Miguel Duarte | No (descendiente) | Publica versión 2.0.5 |
| `fc806fe` | `be3ec77` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Corrige recorte de la matriz de roles y permisos |
| `4a4ded9` | `1db4144` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Quita el resumen y centra el formulario de nueva solicitud |
| `21cf236` | `ed99ad7` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega calendario en español para los campos de fecha |
| `e1b04d8` | `436fc5f` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Permite modificar solicitudes pendientes desde el detalle |
| `335be33` | `ea27baf` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega filtros en tiempo real en agenda de flota y documentos |
| `d862668` | `07ae5dc` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Ajusta estilos y versión de recursos a 2.0.6 |
| `5a249c6` | `f41541f` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Quita texto ficticio de la verificación de despliegue |
| `53b82e5` | `cb102b2` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega pruebas de la versión 2.0.6 |
| `4c5ddfc` | `588211f` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Actualiza documentación de la versión 2.0.6 |
| `368353e` | `111797a` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Publica versión 2.0.6 |
| `1c6753a` | `daf003b` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega token QR único por documento en la base de datos |
| `78273b8` | `07cf86e` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Genera el QR al cargar cada documento y entrega el PDF por su token |
| `b5c55d0` | `0a37520` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega botón Mostrar QR con descarga de la imagen |
| `9730c12` | `f006dcf` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega pruebas del QR por documento |
| `17213ce` | `6ff7491` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Reescribe el README y documenta la versión 2.0.7 |
| `2a9cd21` | `0bfa9d6` | 2026-12-02 | Miguel Angel Duarte Alvarez | No (descendiente) | Ajusta las pruebas del QR para verificar los archivos guardados |
| `dfc6ee0` | `aa524b9` | 2026-12-03 | Miguel Angel Duarte Alvarez | No (descendiente) | Incluye las fuentes en el proyecto para funcionar sin Internet |
| `ec429fc` | `5f5baa7` | 2026-12-03 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega asistente de primera instalación y nombre de institución configurable |
| `c8a9446` | `9b19c8d` | 2026-12-03 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega pruebas del asistente de instalación |
| `ff926a5` | `386eb0a` | 2026-12-03 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega la distribución portátil con instaladores Docker y nativos |
| `add6006` | `ea63767` | 2026-12-03 | Miguel Angel Duarte Alvarez | No (descendiente) | Corrige detalles de los instaladores detectados en las pruebas |
| `1e3f866` | `6bea1b7` | 2026-12-03 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega restablecimiento de contraseña por consola |
| `abeddb9` | `e8304f9` | 2026-12-03 | Miguel Angel Duarte Alvarez | No (descendiente) | Agrega manuales e informes de la distribución portátil |
| `4037edc` | `2966f37` | 2026-12-03 | Miguel Angel Duarte Alvarez | No (descendiente) | Quita referencias internas del informe de auditoría previa |
| `72ea279` | `ffdd6fc` | 2026-12-03 | Miguel Angel Duarte Alvarez | No (descendiente) | Mejora la redacción y la presentación de la documentación de la distribución |
| `2ce360b` | `a8628cf` | 2026-12-03 | Miguel Angel Duarte Alvarez | No (descendiente) | Quita del repositorio un archivo compilado de Python |
| `1278150` | `6248961` | 2026-12-05 | Miguel Angel Duarte Alvarez | No (descendiente) | Adopta la identidad visual de Sparrows Devs en la versión 2.0.8 |
| `ce44965` | `deb9217` | 2026-12-05 | Miguel Angel Duarte Alvarez | No (descendiente) | Evita un error fatal al abrir directo el parcial del QR |
| `1d25b92` | `54608dc` | 2026-12-09 | Miguel Duarte | No (descendiente) | Responde 404 al abrir directo los fragmentos de vista |
| `8d60e8c` | `c4e224a` | 2026-12-09 | Miguel Duarte | No (descendiente) | Marca como ejecutables los scripts de shell |
| `0a6cd7a` | `25cc636` | 2026-12-07 | Miguel Duarte | No (descendiente) | Agrega documentación del repositorio para agentes y colaboradores |
| `cedad25` | `ab5797c` | 2026-12-09 | Miguel Duarte | No (descendiente) | Integra la rama docs/documentacion-repositorio (PR #1) |
| `5fe1574` | `b116a53` | 2026-12-09 | Miguel Duarte | No (descendiente) | Actualiza la documentación con el estado posterior a la auditoría |
| `9417b1f` | `b1159cd` | 2026-12-09 | Miguel Duarte | No (descendiente) | Agrega el informe de auditoría integral del repositorio |

**Los hashes citados en documentos, PR y versiones anteriores son los originales.** Algunos ejemplos son `ce44965`, `368353e`, `2a9cd21`, `9417b1f` y `5fe1574`. Para ubicar el commit actual, usá esta tabla.

## 4. Ramas y tags actualizados

| Referencia | Antes | Después |
|---|---|---|
| `main` | `368353e` | `111797a` |
| `develop` | `ce44965` | `deb9217` |
| `docs/documentacion-repositorio` | `0a6cd7a` | `25cc636` |
| `fix/auditoria-integral` (antes de este informe) | `9417b1f` | `b1159cd` |
| `version/2.0.4` (y `v2`, rama local) | `d9a59a9` | `44a7d1d` |
| `version/2.0.5` | `8e6a7ee` | `8d3dc1e` |
| `version/2.0.6` | `4c5ddfc` | `588211f` |
| `version/2.0.7` | `2a9cd21` | `0bfa9d6` |
| `version/2.0.8` | `ce44965` | `deb9217` |
| tag `v2.0.4` | objeto `edd9617` → `58d6f22` | objeto `281ce70` → `6dbaf32` |
| tag `v2.0.5` | objeto `fe3697f` → `7ceb485` | objeto `615b7fc` → `bb70eea` |
| tag `v2.0.6` | objeto `004133f` → `368353e` | objeto `3467ba1` → `111797a` |
| tag `v2.0.8` | objeto `5d9d614` → `ce44965` | objeto `3acabec` → `deb9217` |

- Los tags conservan su nombre, el autor del tag, la fecha y el mensaje. Solo cambia el commit al que apuntan.
- Para reescribir se usó `git filter-branch --msg-filter`, porque `git filter-repo` no está instalado. El filtro solo borra la línea de coautoría de IA y la línea en blanco final que deja.
- La publicación se hizo con un único `git push --atomic`.
  - Cada rama y cada tag llevó `--force-with-lease` contra el hash exacto del respaldo.
  - Antes se comprobó que el remoto no tenía commits nuevos, que ninguna rama estaba protegida y que no había forks.

## 5. Atribuciones humanas preservadas

| Autor | Commits en `main` antes | Después |
|---|---|---|
| Miguel Duarte | 21 | 21 |
| Miguel Angel Duarte Alvarez (misma persona, identidad anterior) | 10 | 10 |
| facundobrun | 1 | 1 |
| ferjesam26 | 1 | 1 |

No hay coautorías humanas en los mensajes. Los nombres, correos y fechas de autor y de commit se compararon uno por uno en cada rama y son idénticos.

## 6. Integridad del contenido

Para cada una de las 9 ramas publicadas y la rama local `v2` se compararon, commit por commit y en orden topológico, el respaldo y la versión reescrita:

- **árbol de archivos (`%T`):** idéntico en todos los commits;
- **autor, correo, fecha de autor, committer y fecha de commit:** idénticos;
- **cantidad de commits por rama:** idéntica (por ejemplo, `main` 33/33 y `fix/auditoria-integral` 57/57);
- **mensajes:** idénticos, salvo la línea de IA;
- **tags:** el árbol del commit apuntado es idéntico.

Como los árboles son idénticos, los 13 archivos de políticas protegidas (`docs/seguridad.md`) no cambiaron. `git fsck` no reporta errores en el repositorio local ni en un clon nuevo de GitHub.

## 7. Pruebas

| Prueba | Resultado |
|---|---|
| `sh entorno-v2/probar.sh` sobre la rama reescrita `fix/auditoria-integral` | **226 correctas, 0 con fallo** |
| Clon nuevo desde GitHub: atribuciones de IA en todas las ramas | **0** |
| Clon nuevo: `git fsck` | Sin errores |
| Clon local: árbol de `fix/auditoria-integral` igual al del respaldo; 19 scripts `.sh` con modo 755 | Correcto |

## 8. Respaldos

- **Bundle completo del estado anterior:** `sigsm-v2-antes-autoria-20261209.bundle`, guardado fuera del repositorio en la carpeta local de respaldos del responsable.
  - Contiene las 35 referencias.
  - SHA-256: `9edbf6f78ba4586f4ea7fcac933329840123e2b5b5e4912271a08a1d262ae326`.
- **Inventarios** en la misma carpeta:
  - `sigsm-v2-refs-antes-autoria-20261209.txt`: todas las referencias;
  - `sigsm-v2-commits-antes-autoria-20261209.txt`: commit, árbol, autor, committer y fechas;
  - `sigsm-v2-commits-con-ia-20261209.txt`: los 21 commits con la línea de IA.
- **Referencias locales:**
  - `respaldo/antes-autoria-20261209/<rama>`: 10 ramas;
  - `refs/tags/respaldo/antes-autoria-20261209/v2.0.x`: 4 tags;
  - `refs/original/*`, de `filter-branch`.
- Las referencias de respaldo **son locales y no se publican**. No se eliminó ninguna referencia existente.

## 9. GitHub y Pull Requests

| Elemento | Estado después de publicar |
|---|---|
| PR #1 `docs/documentacion-repositorio` → `develop` | Abierto, en `25cc636`: 1 commit, 12 archivos, igual que antes |
| PR #2 `develop` → `main` | Abierto, en `deb9217`: 18 commits, 95 archivos, igual que antes |
| PR #3 `fix/auditoria-integral` → `develop` | Abierto, en `b1159cd`: 6 commits, 38 archivos, igual que antes. Después se agrega este informe |
| Release `v2.0.8` | Sigue publicado y apunta al tag `v2.0.8` actualizado |
| Ramas protegidas / forks | Ninguna / 0 |

**Quienes tengan una copia local** (equipo informado) deben volver a clonar o ejecutar `git fetch origin && git reset --hard origin/<rama>` en cada rama, después de guardar su trabajo propio. No deben hacer push desde una copia vieja, porque volverían a subir los commits originales.

## 10. Referencias que no pudieron actualizarse

1. **Ramas y tags de respaldo locales** (`respaldo/antes-atribucion-20261202/*`, `respaldo/antes-normalizacion-20261202/*`, `respaldo/antes-autoria-20261209/*`). Siguen teniendo la línea de IA en 21 commits. Por diseño se conservan sin cambios, como copia verificable del historial original. Nunca se publicaron.
2. **Copias de los commits originales en GitHub.** GitHub sigue sirviendo por su hash los commits que ya no tienen referencias; por ejemplo, `368353e` responde 200 en la API. Solo el soporte de GitHub puede quitarlos definitivamente. No forman parte de ninguna rama ni de ningún tag.
3. **Hashes en textos ya escritos.** Siguen citando los hashes originales:
   - documentos versionados: `CHANGELOG.md`, `docs/estado-actual.md`, `REGISTRO-DE-VERSIONES.md` y `AUDITORIA_INTEGRAL_REPOSITORIO.md`;
   - descripciones de los PR y del Release.
   No se editan para no reescribir contenido histórico. La equivalencia está en la sección 2.
4. **Repositorio histórico de la V1** (`proyecto-final-hospital-clinicas`): fuera del alcance de esta tarea.
