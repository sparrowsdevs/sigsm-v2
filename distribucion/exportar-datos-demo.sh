#!/usr/bin/env bash
# Exporta los DATOS DE DEMOSTRACIÓN (ficticios) en el formato de respaldo de la distribución:
#   base.sql.gz, documentos.tar.gz, RESPALDO.txt (tipo=demo), SHA256SUMS, usuarios-prueba.php
# Origen: el entorno local entorno-v2 con la base de PRUEBA recreada desde cero (semilla ficticia).
# Uso: distribucion/exportar-datos-demo.sh <carpeta destino nueva> [--sin-recrear]
set -euo pipefail
RAIZ=$(cd "$(dirname "$0")/.." && pwd); DEST=${1:?Indique la carpeta destino}
[ -e "$DEST" ] && { echo "Ya existe $DEST: no se sobrescribe." >&2; exit 1; }
C=(docker compose -f "$RAIZ/entorno-v2/docker-compose.yml")
if [ "${2:-}" != --sin-recrear ]; then
    echo "» Recreando la base de prueba (solo datos ficticios)…"; sh "$RAIZ/entorno-v2/recrear-base-prueba.sh" >/dev/null
fi
# La cuenta inicial heredada de la V1 (12345678, administrador con contraseña predeterminada) no viaja usable:
# se deja suspendida y con una contraseña imposible (no es un hash válido) antes de exportar.
"${C[@]}" exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" database_clinicas -e "UPDATE usuario SET contrasena = CONCAT(\"!deshabilitada!\", SHA2(RANDOM_BYTES(32), 256)), activo = 0, email = NULL, motivo_estado = \"Cuenta inicial de la V1 deshabilitada en la demo\" WHERE cedula = \"12345678\"" 2>/dev/null'
# Solo cuentas ficticias: rango 1000000x/1000001x, la legada ficticia 19000001 y la inicial ya deshabilitada
"${C[@]}" exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N -e "SELECT COUNT(*) FROM database_clinicas.usuario WHERE NOT (cedula LIKE \"1000000_\" OR cedula LIKE \"1000001_\" OR cedula = \"19000001\" OR (cedula = \"12345678\" AND activo = 0 AND contrasena LIKE \"!deshabilitada!%\"))" 2>/dev/null' | grep -qx 0 \
    || { echo "✘ La base tiene usuarios fuera del conjunto ficticio: no se exporta." >&2; exit 1; }
umask 022; mkdir -p "$DEST"
"${C[@]}" exec -T db sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers --set-gtid-purged=OFF --databases database_clinicas 2>/dev/null' | gzip -9 > "$DEST/base.sql.gz"
"${C[@]}" exec -T app sh -c 'cd "/var/www/html/Modulo Documentacion/uploads/documentos" && tar -czf - --exclude=.gitkeep --exclude=.htaccess doc_*.pdf' > "$DEST/documentos.tar.gz"
cp "$RAIZ/database/datos-prueba/usuarios-prueba.php" "$DEST/usuarios-prueba.php"
printf 'tipo=demo\nversion=%s\nfecha=%s\nmodo=datos-originales\norigen=semilla ficticia (database/datos-prueba/semilla-v2.php, SIGSM_ENTORNO=prueba)\n' "$(cat "$RAIZ/distribucion/VERSION")" "$(date -Iseconds)" > "$DEST/RESPALDO.txt"
(cd "$DEST" && sha256sum base.sql.gz documentos.tar.gz RESPALDO.txt > SHA256SUMS)
echo "✔ Datos de demostración exportados en $DEST ($(du -sh "$DEST" | cut -f1))"
