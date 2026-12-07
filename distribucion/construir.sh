#!/usr/bin/env bash
# Construye la distribución portátil SIGSM_USB_DISTRIBUTION a partir de un commit del repositorio.
# Uso: distribucion/construir.sh <carpeta destino nueva> [--ref COMMIT] [--base IMAGEN] [--datos-demo CARPETA] [--documentacion CARPETA]
#  --base: imagen de partida con PHP 8.3 + Apache. Por defecto php:8.3-apache si está en el equipo;
#          si no, sigsm-app:2.0-dev (imagen local del entorno de desarrollo, derivada de php:8.3-apache).
# No descarga nada de Internet. No incluye secretos: cada equipo genera los suyos al instalar.
set -euo pipefail
RAIZ=$(cd "$(dirname "$0")/.." && pwd); cd "$RAIZ"
DEST=${1:?Indique la carpeta destino}; shift
REF=HEAD; BASE=""; DATOS=""; DOCS=""
while [ $# -gt 0 ]; do case "$1" in --ref) REF=$2; shift 2;; --base) BASE=$2; shift 2;; --datos-demo) DATOS=$2; shift 2;; --documentacion) DOCS=$2; shift 2;; *) echo "Opción desconocida $1" >&2; exit 2;; esac; done
[ -e "$DEST" ] && { echo "Ya existe $DEST: no se sobrescribe." >&2; exit 1; }
VERSION=$(git show "$REF:distribucion/VERSION"); COMMIT=$(git rev-parse "$REF")
[ -n "$(git status --porcelain)" ] && echo "! Hay cambios sin commit: NO se incluyen (se usa $REF = ${COMMIT:0:7})." >&2
if [ -z "$BASE" ]; then if docker image inspect php:8.3-apache >/dev/null 2>&1; then BASE=php:8.3-apache; else BASE=sigsm-app:2.0-dev; fi; fi
IMG_APP="sigsm-app:$VERSION"; IMG_BD="mysql:8.4"
docker image inspect "$IMG_BD" >/dev/null 2>&1 || { echo "Falta la imagen $IMG_BD en este equipo." >&2; exit 1; }
TMP=$(mktemp -d); trap 'rm -rf "$TMP"' EXIT
echo "» Código de $REF (${COMMIT:0:7}), versión $VERSION, base $BASE"
mkdir -p "$TMP/fuente"; git archive "$REF" | tar -x -C "$TMP/fuente"
# Aplicación entregada: sin pruebas, entornos de desarrollo, datos de prueba ni documentos internos del equipo
mkdir -p "$TMP/aplicacion"
tar -C "$TMP/fuente" -cf - \
    --exclude=./pruebas --exclude=./entorno-v2 --exclude=./distribucion --exclude=./database/datos-prueba \
    --exclude=./docker-compose.yml --exclude=./.gitignore --exclude=./.dockerignore --exclude=./generar-hash.php \
    --exclude='./CONTINUIDAD-*.md' --exclude='./INFORME-*.md' --exclude='./AUDITORIA-*.md' --exclude='./*.zip' . | tar -x -C "$TMP/aplicacion"
# Imagen
mkdir -p "$TMP/ctx/conf"; cp -a "$TMP/aplicacion" "$TMP/ctx/codigo"; rm -rf "$TMP/ctx/codigo/database" "$TMP/ctx/codigo/docker" "$TMP/ctx/codigo/Dockerfile"
cp -a "$TMP/aplicacion/database" "$TMP/ctx/database"
cp "$TMP/fuente/docker/php/sigsm.ini" "$TMP/fuente/docker/apache/sigsm.conf" "$TMP/ctx/conf/"
echo "» Construyendo la imagen $IMG_APP…"
docker build -q -f "$TMP/fuente/distribucion/Dockerfile.distribucion" --build-arg BASE="$BASE" --build-arg VERSION="$VERSION" --build-arg COMMIT="$COMMIT" -t "$IMG_APP" "$TMP/ctx" >/dev/null
mkdir -p "$TMP/imagenes"
echo "» Exportando imágenes (TAR comprimido)…"
docker save "$IMG_APP" | gzip -6 > "$TMP/imagenes/sigsm-app.tar.gz"
docker save "$IMG_BD" | gzip -6 > "$TMP/imagenes/mysql.tar.gz"
(cd "$TMP/imagenes" && sha256sum sigsm-app.tar.gz mysql.tar.gz > SHA256SUMS)
if [ -z "$DATOS" ]; then DATOS="$TMP/datos-demo"; bash "$RAIZ/distribucion/exportar-datos-demo.sh" "$DATOS"; fi

P="$TMP/fuente/distribucion/plantilla"
armar() { # armar <carpeta> <tipo> <proyecto> <puerto> <título>
    local d="$DEST/$1" tipo=$2
    mkdir -p "$d/docker/imagenes"
    cp -a "$P/." "$d/"; rm -f "$d/docker-compose.yml"
    cp -a "$TMP/aplicacion" "$d/aplicacion"
    cp "$TMP/imagenes/"* "$d/docker/imagenes/"
    printf '# S.I.G.S.M. %s — datos de esta instalación (no contiene secretos)\nTIPO=%s\nPROYECTO=%s\nPUERTO=%s\nVERSION=%s\nIMAGEN_APP=%s\nIMAGEN_BD=%s\n' \
        "$5" "$tipo" "$3" "$4" "$VERSION" "$IMG_APP" "$IMG_BD" > "$d/instalacion.conf"
    local vi va
    if [ "$tipo" = demo ]; then
        vi='      - ../datos/base.sql.gz:/docker-entrypoint-initdb.d/01-sigsm-demo.sql.gz:ro'
        va='      - ../datos/usuarios-prueba.php:/var/www/html/database/datos-prueba/usuarios-prueba.php:ro'
        mkdir -p "$d/datos"; cp "$DATOS/"* "$d/datos/"
        rm -f "$d/herramientas/RECONSTRUIR_INSTALACION_"*
    else
        vi='      - ../aplicacion/database/query/sigsm-docker.sql:/docker-entrypoint-initdb.d/01-sigsm-esquema.sql:ro'
        va=''
        rm -f "$d/herramientas/REINICIAR_DATOS_DEMO_"*
    fi
    sed -e "s#@@TIPO_TITULO@@#$5#" -e "s#@@IMAGEN_BD@@#$IMG_BD#" -e "s#@@IMAGEN_APP@@#$IMG_APP#" "$P/docker-compose.yml" \
        | awk -v vi="$vi" -v va="$va" '$0=="@@VOLUMEN_INICIAL@@"{print vi; next} $0=="@@VOLUMEN_APP@@"{if (va!="") print va; next} {print}' > "$d/docker/docker-compose.yml"
    [ -f "$TMP/fuente/distribucion/leeme-$tipo.txt" ] && cp "$TMP/fuente/distribucion/leeme-$tipo.txt" "$d/LEEME.txt"
    mkdir -p "$d/respaldos"
}
echo "» Armando 01_SIGSM_DEMO y 02_SIGSM_INSTITUCIONAL…"
mkdir -p "$DEST"
armar 01_SIGSM_DEMO demo sigsm-demo 8181 "DEMO"
armar 02_SIGSM_INSTITUCIONAL institucional sigsm-institucional 8182 "INSTITUCIONAL"
# Windows: fin de línea CRLF en .bat/.ps1 y UTF-8 con BOM en .ps1 (PowerShell 5.1 lee los acentos correctamente)
find "$DEST" \( -name '*.bat' -o -name '*.ps1' \) -print0 | while IFS= read -r -d '' f; do
    sed -i 's/\r$//; s/$/\r/' "$f"
    case "$f" in *.ps1) printf '\xEF\xBB\xBF' | cat - "$f" > "$f.tmp" && mv "$f.tmp" "$f";; esac
done
find "$DEST" -name '*.sh' -exec chmod 755 {} +
[ -f "$TMP/fuente/distribucion/LEEME-DISTRIBUCION.txt" ] && cp "$TMP/fuente/distribucion/LEEME-DISTRIBUCION.txt" "$DEST/LEEME.txt"
mkdir -p "$DEST/03_DOCUMENTACION" "$DEST/04_VERIFICACION"
[ -n "$DOCS" ] && cp -a "$DOCS/." "$DEST/03_DOCUMENTACION/"
cp "$TMP/fuente/distribucion/verificacion/"* "$DEST/04_VERIFICACION/"
for f in "$DEST/04_VERIFICACION/"*.bat "$DEST/04_VERIFICACION/"*.ps1; do [ -f "$f" ] || continue; sed -i 's/\r$//; s/$/\r/' "$f"; case "$f" in *.ps1) printf '\xEF\xBB\xBF' | cat - "$f" > "$f.tmp" && mv "$f.tmp" "$f";; esac; done
chmod 755 "$DEST/04_VERIFICACION/"*.sh
printf 'S.I.G.S.M. %s · commit %s · construido %s · imagen %s (base %s)\n' "$VERSION" "$COMMIT" "$(date -Iseconds)" "$IMG_APP" "$BASE" > "$DEST/04_VERIFICACION/VERSION.txt"
(cd "$DEST" && find . -type f ! -path './04_VERIFICACION/SHA256SUMS.txt' -print0 | sort -z | xargs -0 sha256sum > 04_VERIFICACION/SHA256SUMS.txt)
echo "✔ Distribución lista en $DEST ($(du -sh "$DEST" | cut -f1)); $(wc -l < "$DEST/04_VERIFICACION/SHA256SUMS.txt") archivos con suma SHA-256."
