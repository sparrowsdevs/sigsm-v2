#!/bin/sh
# Recrea DESDE CERO la base de PRUEBA del entorno V2 (solo volúmenes del proyecto "sigsm-v2").
# 1) base V1  2) registros V1 ficticios  3) usuarios BD  4) migraciones  5) permisos BD  6) semilla V2 ficticia
set -eu
cd "$(dirname "$0")"
set -a; . ./.env; set +a
docker compose down -v
docker compose up -d --wait
docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" database_clinicas' < ../database/datos-prueba/00-registros-v1-ficticios.sql 2>/dev/null
docker compose exec -T -e APP_PASS="$DB_APP_PASSWORD" -e MIGRA_PASS="$DB_MIGRA_PASSWORD" db sh /dev/stdin < ../database/usuarios-bd.sh >/dev/null
docker compose exec -T app php database/migrar.php aplicar
docker compose exec -T -e APP_PASS="$DB_APP_PASSWORD" -e MIGRA_PASS="$DB_MIGRA_PASSWORD" db sh /dev/stdin < ../database/usuarios-bd.sh >/dev/null
if [ -f ../database/datos-prueba/semilla-v2.php ] && [ "${1:-}" != "--sin-semilla" ]; then
  docker compose exec -T app php database/datos-prueba/semilla-v2.php
fi
echo "Base de prueba lista."
