#!/bin/sh
# Recrea la base LOCAL con el MISMO escenario que la demostración publicada (sin registros V1 ficticios).
# Uso: entorno-v2/recrear-base-demo.sh /ruta/usuarios-demo.php   (archivo FUERA del repositorio)
set -eu
cd "$(dirname "$0")"
[ -f "${1:-}" ] || { echo "Indique el archivo de usuarios de demostración"; exit 1; }
set -a; . ./.env; set +a
docker compose down -v
SIGSM_ENTORNO_LOCAL=demo docker compose up -d --wait
docker compose exec -T -e APP_PASS="$DB_APP_PASSWORD" -e MIGRA_PASS="$DB_MIGRA_PASSWORD" db sh /dev/stdin < ../database/usuarios-bd.sh >/dev/null
docker compose exec -T app php database/migrar.php aplicar | tail -1
docker compose exec -T -e APP_PASS="$DB_APP_PASSWORD" -e MIGRA_PASS="$DB_MIGRA_PASSWORD" db sh /dev/stdin < ../database/usuarios-bd.sh >/dev/null
docker cp "$1" sigsm-v2-app-1:/tmp/usuarios-demo.php
docker compose exec -T -e SIGSM_ENTORNO=demo -e SIGSM_SEMILLA_USUARIOS=/tmp/usuarios-demo.php app php database/datos-prueba/semilla-v2.php | tail -2
docker compose exec -T app rm -f /tmp/usuarios-demo.php
echo "Base local de demostración lista (app en modo demo)."
