# Instrucciones para Claude Code — S.I.G.S.M. V2

Las reglas generales para cualquier agente están en `AGENTS.md`: leelo primero. Este archivo agrega solo lo específico de Claude Code.

## Particularidades del entorno

- Los scripts `.sh` tienen bit de ejecución en git desde el 2026-12-09. Igual se pueden ejecutar con `sh` (`sh entorno-v2/recrear-base-prueba.sh`).
- Las pruebas se ejecutan dentro del contenedor: `docker compose -f entorno-v2/docker-compose.yml exec -T app php pruebas/pruebas-integracion.php`.
- Con `set -o pipefail`, `grep -q` en una tubería puede dar falsos negativos (SIGPIPE). Conviene usar `grep -c` o capturar la salida en una variable.

## Permisos

- No leas `entorno-v2/.env` ni archivos de credenciales. Si necesitás un valor de configuración, usá `entorno-v2/.env.example`.
- Pedí autorización antes de: `git push` a `main`, crear tags o releases, ejecutar `recrear-base-demo.sh`, actuar sobre cualquier servidor o modificar archivos de políticas de seguridad (`docs/seguridad.md`).

## Commits

Usá la identidad configurada en git. No agregues líneas de coautoría ni de atribución a la herramienta en los mensajes de commit.
