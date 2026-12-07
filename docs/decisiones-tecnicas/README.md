# Decisiones técnicas — S.I.G.S.M. V2

Cada decisión que afecta a más de una tarea se registra en un archivo `NNNN-titulo.md` con este formato:

```markdown
# NNNN — Título
Fecha: AAAA-MM-DD · Estado: Propuesta | Aprobada | Reemplazada por NNNN
Aprobada por: (nombres y fecha; vacío mientras sea propuesta)

## Contexto
## Decisión
## Alternativas descartadas
## Consecuencias
```

## Decisiones ya vigentes en el código

Se listan como antecedente, con la fuente donde constan. No tienen todavía un registro individual.

| Decisión | Fuente |
|---|---|
| PHP 8.3 sin framework, MVC por módulo | `README.md`, «Tecnologías» y «Arquitectura» |
| Esquema versionado con migraciones numeradas y su reversión `.down.sql` | `README.md`, «Configuración de la base de datos» |
| Usuarios de base de datos separados (`sigsm_app` y `sigsm_migra`) | `README.md`; `database/usuarios-bd.sh` |
| Token QR aleatorio por documento, sin identificadores en la URL | `README.md`, «Código QR por documento»; migración 0007 |
| Recursos locales, sin dependencia de Internet en tiempo de ejecución | `REGISTRO-DE-VERSIONES.md`, 2.0.8 |
| Instalación limpia sin usuarios predeterminados (asistente con código de un solo uso) | `README.md`; `REGISTRO-DE-VERSIONES.md`, 2.0.8 |
| Identidad visual de Sparrows Devs en lugar del logotipo del Hospital | `REGISTRO-DE-VERSIONES.md`, 2.0.8 |
| Una rama `version/X.Y.Z` por versión y un tag `vX.Y.Z` | `REGISTRO-DE-VERSIONES.md` |
