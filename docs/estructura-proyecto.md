# Estructura del proyecto — S.I.G.S.M. V2

El árbol comentado está en [`README.md`, sección «Estructura del proyecto»](../README.md#estructura-del-proyecto). Acá se agregan las carpetas y los archivos de nivel superior que ese árbol no detalla.

| Ruta | Contenido |
|---|---|
| `AGENTS.md`, `CLAUDE.md` | Instrucciones para agentes de IA |
| `CONTRIBUTING.md` | Ramas, Pull Requests y commits |
| `CHANGELOG.md`, `REGISTRO-DE-VERSIONES.md` | Historial de versiones (resumen y detalle) |
| `LEEME-V2.md` | Guía de instalación y ejecución de la V2 |
| `INFORME-SIGSM-V2.md`, `INFORME-CIERRE-V2.md` | Informe técnico del desarrollo y cierre de la etapa |
| `AUDITORIA-OBSERVACIONES-2.0.5.md`, `AUDITORIA-OBSERVACIONES-2.0.6.md` | Observaciones del equipo y su resolución |
| `distribucion/` | Construcción de la distribución portátil: plantillas, instaladores, manuales y verificación SHA-256 |
| `docs/` | Documentación técnica del repositorio (este conjunto) |
| `docs/decisiones-tecnicas/` | Registro de decisiones técnicas |
| `docker-compose.yml` (raíz) | Entorno de la **V1**, conservado por compatibilidad |
| `generar-hash.php` | Utilidad provisoria que figura en `.gitignore` pero está versionada |

## Convención de módulos

```
Modulo <Nombre>/
├── Modelo/         Acceso a datos (PDO, consultas preparadas, alcance en SQL)
├── Vista/          Pantallas PHP + assets/css + assets/js
└── Controlador/    Endpoints JSON (POST + CSRF + permiso por acción)
```
