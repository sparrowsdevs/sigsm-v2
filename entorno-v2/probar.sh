#!/bin/sh
# Recrea la base de prueba y ejecuta las pruebas de integración (modifican datos: al final se vuelve a recrear).
set -e
cd "$(dirname "$0")"
./recrear-base-prueba.sh >/dev/null
docker compose exec -T app php pruebas/pruebas-integracion.php || R=$?
./recrear-base-prueba.sh >/dev/null
exit ${R:-0}
