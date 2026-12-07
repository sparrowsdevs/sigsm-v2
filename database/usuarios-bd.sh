#!/bin/sh
# Crea/actualiza los usuarios de base de datos de S.I.G.S.M. con MÍNIMO PRIVILEGIO.
#
#   sigsm_migra : DDL sobre database_clinicas (solo se usa al desplegar migraciones).
#   sigsm_app   : usuario de ejecución. Permisos por TABLA:
#                 - SELECT, INSERT, UPDATE en tablas operativas;
#                 - DELETE solo donde el sistema lo necesita (rol_permiso);
#                 - SOLO SELECT, INSERT en `auditoria` (no puede alterar ni borrar registros).
#
# Debe ejecutarse con root DESPUÉS de cada migración que cree tablas
# (los permisos por tabla no se heredan a tablas nuevas).
#
# Uso (entorno V2):
#   docker compose -f entorno-v2/docker-compose.yml exec -T db sh /dev/stdin < database/usuarios-bd.sh
# Requiere en el entorno del contenedor: MYSQL_ROOT_PASSWORD. Las contraseñas de los
# usuarios se leen de APP_PASS y MIGRA_PASS (se pasan con -e).
set -eu
: "${APP_PASS:?Falta APP_PASS}"
: "${MIGRA_PASS:?Falta MIGRA_PASS}"
# 2.0.8: base, usuarios, host y cliente parametrizables (instalación nativa con varias instancias
# en un mismo servidor MySQL). Sin variables, el comportamiento es el de siempre.
DB=${SIGSM_BD:-database_clinicas}
APP_USER=${APP_USER:-sigsm_app}
MIGRA_USER=${MIGRA_USER:-sigsm_migra}
H=${BD_HOST_USUARIOS:-%}
M=${MYSQL_CMD:-"mysql -uroot -p$MYSQL_ROOT_PASSWORD"}
M="$M --batch --skip-column-names"

$M 2>/dev/null <<SQL
CREATE USER IF NOT EXISTS '$MIGRA_USER'@'$H' IDENTIFIED BY '$MIGRA_PASS';
ALTER USER '$MIGRA_USER'@'$H' IDENTIFIED BY '$MIGRA_PASS';
GRANT ALL PRIVILEGES ON \`$DB\`.* TO '$MIGRA_USER'@'$H';
CREATE USER IF NOT EXISTS '$APP_USER'@'$H' IDENTIFIED BY '$APP_PASS';
ALTER USER '$APP_USER'@'$H' IDENTIFIED BY '$APP_PASS';
SQL

# Se reconstruyen los permisos de sigsm_app desde cero
$M -e "REVOKE ALL PRIVILEGES, GRANT OPTION FROM '$APP_USER'@'$H';" 2>/dev/null || true

TABLAS=$($M -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$DB' AND table_type='BASE TABLE';" 2>/dev/null)
SQL=""
for T in $TABLAS; do
  case "$T" in
    auditoria)      SQL="$SQL GRANT SELECT, INSERT ON \`$DB\`.\`$T\` TO '$APP_USER'@'$H';" ;;
    schema_version) SQL="$SQL GRANT SELECT ON \`$DB\`.\`$T\` TO '$APP_USER'@'$H';" ;;
    rol_permiso)    SQL="$SQL GRANT SELECT, INSERT, UPDATE, DELETE ON \`$DB\`.\`$T\` TO '$APP_USER'@'$H';" ;;
    *)              SQL="$SQL GRANT SELECT, INSERT, UPDATE ON \`$DB\`.\`$T\` TO '$APP_USER'@'$H';" ;;
  esac
done
$M -e "$SQL FLUSH PRIVILEGES;" 2>/dev/null
echo "Permisos actualizados. $APP_USER:"
$M -e "SHOW GRANTS FOR '$APP_USER'@'$H';" 2>/dev/null | sed 's/^/  /' | head -60
