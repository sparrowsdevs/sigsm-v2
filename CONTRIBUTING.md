# Cómo contribuir a S.I.G.S.M. V2

## Ramas

| Rama | Uso |
|---|---|
| `main` | Última versión estable publicada. Solo recibe cambios por Pull Request |
| `develop` | Integración del trabajo en curso. Creada el 2026-12-07 desde 2.0.8 (`ce44965`) |
| `version/X.Y.Z` | Rama de cada versión, que se conserva como referencia histórica (convención existente desde 2.0.4) |
| `feature/<nombre>` | Funcionalidad nueva, desde `develop` |
| `fix/<nombre>` | Corrección, desde `develop` |
| `hotfix/<nombre>` | Corrección urgente sobre la versión estable, desde `main` |
| `docs/<nombre>` | Solo documentación |

- Nombres en minúscula, en español y sin tildes: `feature/exportacion-flota`.
- No se reescribe historia publicada ni se hace `push --force`.
- Las ramas `respaldo/*` y los tags `respaldo/*` son copias de seguridad locales y no se borran.

## Flujo

1. Crear la rama desde `develop`, actualizada.
2. Hacer los cambios y ejecutar las pruebas (ver `docs/entorno-desarrollo.md`).
3. Abrir un Pull Request hacia `develop` con:
   - qué cambia y por qué;
   - archivos creados y modificados;
   - pruebas ejecutadas y su resultado;
   - migraciones nuevas, si las hay;
   - pendientes.
4. Obtener la revisión de un integrante distinto del autor.
5. Para publicar una versión:
   - PR de `develop` a `main`;
   - tag anotado `vX.Y.Z`;
   - entrada en `REGISTRO-DE-VERSIONES.md` y en `CHANGELOG.md`;
   - Release en GitHub.

## Commits

Mensajes en español, en presente y describiendo el cambio. Es el estilo del historial desde 2.0.6, por ejemplo: `Agrega pruebas del asistente de instalación`.

## Reglas que no se cambian sin aprobación del equipo

Las políticas funcionales y de seguridad del producto (ver `docs/seguridad.md`). Un PR que las modifique debe decirlo expresamente en el título.

## Seguridad

Nunca se suben `.env`, credenciales, volcados de bases reales, informes de despliegue ni documentos de continuidad con datos de infraestructura. El `.gitignore` ya los excluye: no lo debilites.
