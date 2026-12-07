# Instrucciones para agentes de IA — S.I.G.S.M. V2

Este archivo vale para cualquier agente (Codex, Claude Code, Copilot u otros). Las instrucciones propias de Claude Code están en `CLAUDE.md` y no repiten las de este archivo.

## Contexto

- Producto: S.I.G.S.M. V2, una plataforma web para el Hospital de Clínicas, desarrollada por Sparrows Devs. La descripción funcional está en `README.md`.
- **S.I.G.S.M. V1 es otro sistema, con otra base de datos.** Este repositorio no contiene la V1 ni debe mezclarse con ella.
- Stack: PHP 8.3 sin framework (MVC por módulo), MySQL 8.4 por PDO, Apache, JavaScript sin librerías, Docker.

## Antes de trabajar

1. Leer `README.md`, `docs/estado-actual.md` y `docs/estructura-proyecto.md`.
2. Trabajar en una rama nueva creada desde `develop` (ver `CONTRIBUTING.md`). Nunca directamente en `main`.

## Reglas del proyecto

- **Políticas funcionales y de seguridad del producto: no se modifican sin aprobación del equipo.** Esto incluye roles, permisos y alcances, las reglas del circuito de traslados, autenticación, CSRF, auditoría, acceso público por QR, parámetros de seguridad y las migraciones de permisos. Los archivos están listados en `docs/seguridad.md`. Si una tarea lo requiere, el agente se detiene y lo informa.
- Código, comentarios y textos en español. Los identificadores de PHP, JS y SQL siguen el estilo existente del módulo.
- Todo acceso a datos pasa por los modelos, con consultas preparadas. Toda vista usa `AuthController::protegerVista()` y todo endpoint usa `AuthController::iniciarEndpoint()`.
- Los cambios de esquema van en una migración nueva `database/migraciones/NNNN_nombre.sql` con su `.down.sql`. Nunca se editan migraciones ya publicadas.
- Nunca se suben secretos ni datos reales: `.env`, credenciales, volcados de bases reales, informes de despliegue. Ver `.gitignore`.
- No se ejecutan acciones sobre servidores, instancias publicadas ni bases con datos del equipo.

## Verificación

```sh
sh entorno-v2/recrear-base-prueba.sh
docker compose -f entorno-v2/docker-compose.yml exec -T app php pruebas/pruebas-integracion.php
```

- Las pruebas modifican datos: al terminar, recrear la base de prueba.
- `pruebas/verificar-demo.php` crea datos: no se ejecuta sobre instancias compartidas.
- No informar una prueba como aprobada si no se ejecutó.

## Entrega

Un Pull Request hacia `develop` con resumen, archivos modificados, pruebas ejecutadas con su resultado y pendientes. Ver `CONTRIBUTING.md`.
