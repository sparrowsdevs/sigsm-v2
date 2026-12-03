#!/usr/bin/env bash
# S.I.G.S.M. — funciones comunes de los scripts de Linux (modalidad Docker y nativa).
# Lo usan INICIAR_LINUX.sh, DETENER_LINUX.sh, ESTADO_SISTEMA.sh, RESPALDAR_LINUX.sh y RESTAURAR_LINUX.sh.
# No contiene secretos: las contraseñas se generan en cada equipo y quedan en docker/.env (permisos 600).
set -euo pipefail

: "${DIR:?DIR no definido}"
# shellcheck source=/dev/null
. "$DIR/instalacion.conf"   # TIPO, PROYECTO, PUERTO, VERSION, IMAGEN_APP, IMAGEN_BD
ENV_FILE="$DIR/docker/.env"
MARCA_DOCKER="$DIR/docker/.instalado"
MARCA_NATIVO="$DIR/nativo/.instalado"

info()  { printf '\033[1;34m»\033[0m %s\n' "$*"; }
ok()    { printf '\033[1;32m✔\033[0m %s\n' "$*"; }
aviso() { printf '\033[1;33m!\033[0m %s\n' "$*" >&2; }
error() { printf '\033[1;31m✘ %s\033[0m\n' "$*" >&2; exit 1; }
aleatorio() { head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n' | cut -c1-48; }

modo() {
    if [ -f "$MARCA_NATIVO" ]; then echo nativo; else echo docker; fi
}

# ------------------------------------------------------------------ Docker
requisitos_docker() {
    command -v docker >/dev/null 2>&1 || error "No se encontró Docker. Instale Docker Engine (ver MANUAL_DOCKER.pdf) o use la instalación nativa (nativo/INSTALAR_NATIVO_LINUX.sh)."
    docker info >/dev/null 2>&1 || error "Docker no responde o su usuario no tiene permiso. Inicie Docker o ejecute con sudo (o agregue su usuario al grupo docker)."
    docker compose version >/dev/null 2>&1 || error "Falta el complemento «docker compose» (Docker Compose v2)."
}

compose() {
    docker compose --project-directory "$DIR/docker" -f "$DIR/docker/docker-compose.yml" --env-file "$ENV_FILE" "$@"
}

cargar_imagenes() {
    local img archivo
    for par in "$IMAGEN_APP|sigsm-app.tar.gz" "$IMAGEN_BD|mysql.tar.gz"; do
        img=${par%%|*}; archivo="$DIR/docker/imagenes/${par##*|}"
        if docker image inspect "$img" >/dev/null 2>&1; then continue; fi
        [ -f "$archivo" ] || error "Falta $archivo y la imagen $img no está cargada."
        info "Verificando y cargando la imagen $img (sin Internet; puede tardar unos minutos)…"
        (cd "$DIR/docker/imagenes" && sha256sum -c --quiet --ignore-missing SHA256SUMS) || error "La imagen $archivo no coincide con su suma SHA-256: el archivo está dañado."
        gunzip -c "$archivo" | docker load >/dev/null
        ok "Imagen $img cargada."
    done
}

generar_env() {
    [ -f "$ENV_FILE" ] && return 0
    local ip="127.0.0.1" url
    if [ "${SIGSM_RED:-0}" = "1" ]; then
        ip="0.0.0.0"
        url="http://$(hostname -I 2>/dev/null | awk '{print $1}'):$PUERTO"
    else
        url="http://127.0.0.1:$PUERTO"
    fi
    umask 077
    cat > "$ENV_FILE" <<EOF
# Generado por S.I.G.S.M. en este equipo el $(date '+%Y-%m-%d %H:%M'). NO copiar ni compartir.
SIGSM_PROYECTO=$PROYECTO
SIGSM_IP=$ip
SIGSM_PUERTO=$PUERTO
SIGSM_URL_BASE=$url
SIGSM_ENTORNO=$( [ "$TIPO" = demo ] && echo prueba || echo produccion )
DB_ROOT_PASSWORD=$(aleatorio)
DB_APP_PASSWORD=$(aleatorio)
DB_MIGRA_PASSWORD=$(aleatorio)
SIGSM_TOKEN=$(aleatorio)
EOF
    chmod 600 "$ENV_FILE"
    ok "Configuración local generada (contraseñas aleatorias propias de este equipo)."
}

leer_env() { grep -E "^$1=" "$ENV_FILE" | head -1 | cut -d= -f2-; }

esperar_salud() {
    local servicio=$1 id estado i
    for i in $(seq 1 120); do
        id=$(compose ps -q "$servicio" 2>/dev/null || true)
        if [ -n "$id" ]; then
            estado=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$id" 2>/dev/null || true)
            [ "$estado" = healthy ] && return 0
        fi
        sleep 2
    done
    error "El servicio $servicio no quedó listo. Revise: ESTADO_SISTEMA.sh"
}

puerto_libre() {
    if command -v ss >/dev/null 2>&1 && [[ "$(ss -ltn 2>/dev/null | awk '{print $4}')" =~ [:.]$PUERTO($|[[:space:]]) ]]; then
        if [ -z "$(compose ps -q app 2>/dev/null)" ]; then
            error "El puerto $PUERTO está ocupado por otro programa. Cambie PUERTO en instalacion.conf antes de la primera instalación."
        fi
    fi
}

usuarios_bd() {
    compose exec -T -e APP_PASS="$(leer_env DB_APP_PASSWORD)" -e MIGRA_PASS="$(leer_env DB_MIGRA_PASSWORD)" db sh /dev/stdin \
        < "$DIR/aplicacion/database/usuarios-bd.sh" >/dev/null
}

primera_instalacion_docker() {
    info "Primera instalación de S.I.G.S.M. ($TIPO) con Docker…"
    compose up -d db
    esperar_salud db
    usuarios_bd
    if [ "$TIPO" = demo ]; then
        info "Restaurando los PDF de demostración…"
        compose run --rm --no-deps -T -v "$DIR/datos:/datos:ro" --entrypoint sh app -c \
            'tar -xzf /datos/documentos.tar.gz -C "/var/www/html/Modulo Documentacion/uploads/documentos" && chown -R www-data:www-data "/var/www/html/Modulo Documentacion/uploads/documentos"'
    fi
    compose run --rm --no-deps -T app php /opt/sigsm/database/migrar.php aplicar | tail -1
    usuarios_bd
    if [ "$TIPO" = institucional ]; then
        local salida codigo
        salida=$(compose run --rm --no-deps -T app php /opt/sigsm/database/instalacion.php preparar-institucional)
        codigo=$(printf '%s\n' "$salida" | sed -n 's/^CODIGO_INSTALACION=//p')
        [ -n "$codigo" ] || error "No se pudo preparar la base institucional: $salida"
        umask 077
        printf 'S.I.G.S.M. — Código de instalación (un solo uso)\n\n    %s\n\nSe pide en el asistente la primera vez que se abre el sistema.\nUna vez completado el asistente deja de funcionar y este archivo puede borrarse.\n' "$codigo" > "$DIR/CODIGO_INSTALACION.txt"
        chmod 600 "$DIR/CODIGO_INSTALACION.txt"
        ok "Base institucional limpia preparada. Código de instalación en: $DIR/CODIGO_INSTALACION.txt"
    fi
    date '+%Y-%m-%d %H:%M:%S' > "$MARCA_DOCKER"
}

iniciar_docker() {
    requisitos_docker
    cargar_imagenes
    generar_env
    if [ ! -f "$MARCA_DOCKER" ]; then
        puerto_libre
        primera_instalacion_docker
    fi
    compose up -d
    esperar_salud app
    local url; url=$(leer_env SIGSM_URL_BASE)
    ok "S.I.G.S.M. ($TIPO) está funcionando en: $url"
    if [ "$TIPO" = institucional ] && [[ "$(compose exec -T app php /opt/sigsm/database/instalacion.php estado 2>/dev/null)" == *pendiente* ]]; then
        info "Falta la configuración inicial: abra la dirección y complete el asistente con el código de CODIGO_INSTALACION.txt"
    fi
    if [ "${SIGSM_SIN_NAVEGADOR:-0}" != "1" ] && command -v xdg-open >/dev/null 2>&1 && [ -n "${DISPLAY:-}${WAYLAND_DISPLAY:-}" ]; then
        xdg-open "$url/index.php" >/dev/null 2>&1 || true
    fi
}

detener_docker() {
    requisitos_docker
    [ -f "$ENV_FILE" ] || { aviso "S.I.G.S.M. no está instalado en este equipo."; return 0; }
    compose stop
    ok "S.I.G.S.M. ($TIPO) detenido. Los datos se conservan."
}

estado_docker() {
    requisitos_docker
    [ -f "$ENV_FILE" ] || { aviso "S.I.G.S.M. ($TIPO) todavía no se instaló en este equipo (ejecute INICIAR_LINUX.sh)."; return 0; }
    compose ps
    local url codigo; url=$(leer_env SIGSM_URL_BASE)
    codigo=$(curl -s -o /dev/null -w '%{http_code}' "$url/index.php" 2>/dev/null || true)
    if [ "$codigo" = 200 ] || [ "$codigo" = 302 ]; then ok "Responde en $url (HTTP $codigo)"; else aviso "No responde en $url (HTTP ${codigo:-sin respuesta})"; fi
    compose exec -T app php /opt/sigsm/database/instalacion.php estado 2>/dev/null || true
    docker volume ls --filter "name=${PROYECTO}_" --format '  volumen: {{.Name}}'
}

respaldar_docker() {
    requisitos_docker
    local destino="$DIR/respaldos/$(date '+%Y%m%d-%H%M%S')"
    umask 077; mkdir -p "$destino"
    info "Respaldando la base de datos…"
    compose exec -T db sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers --set-gtid-purged=OFF --databases database_clinicas 2>/dev/null' | gzip > "$destino/base.sql.gz"
    gunzip -t "$destino/base.sql.gz" && [ "$(gunzip -c "$destino/base.sql.gz" | grep -c 'CREATE TABLE')" -gt 20 ] || error "El respaldo de la base salió incompleto."
    info "Respaldando los documentos PDF…"
    compose exec -T app sh -c 'cd "/var/www/html/Modulo Documentacion/uploads/documentos" && tar -czf - .' > "$destino/documentos.tar.gz"
    printf 'tipo=%s\nversion=%s\nfecha=%s\nmodo=docker\n' "$TIPO" "$VERSION" "$(date -Iseconds)" > "$destino/RESPALDO.txt"
    (cd "$destino" && sha256sum base.sql.gz documentos.tar.gz RESPALDO.txt > SHA256SUMS)
    ok "Respaldo listo: $destino"
    echo "$destino"
}

restaurar_docker() {
    requisitos_docker
    local origen=${1:?Indique la carpeta del respaldo}
    [ -f "$origen/base.sql.gz" ] && [ -f "$origen/documentos.tar.gz" ] || error "La carpeta $origen no contiene un respaldo de S.I.G.S.M."
    (cd "$origen" && sha256sum -c --quiet SHA256SUMS) || error "El respaldo no coincide con sus sumas SHA-256: no se restaura."
    grep -q "^tipo=$TIPO\$" "$origen/RESPALDO.txt" 2>/dev/null || error "Ese respaldo no es de la instalación «$TIPO»: no se mezclan Demo e Institucional."
    if [ "${SIGSM_CONFIRMAR:-}" != "RESTAURAR" ]; then
        aviso "Esto REEMPLAZA la base y los documentos actuales de S.I.G.S.M. ($TIPO) por el respaldo $origen."
        printf 'Antes se hará un respaldo automático del estado actual. Escriba RESTAURAR para continuar: '
        read -r resp; [ "$resp" = RESTAURAR ] || error "Cancelado. No se modificó nada."
    fi
    info "Respaldo previo automático…"; respaldar_docker >/dev/null
    compose up -d db; esperar_salud db
    compose stop app
    info "Restaurando la base…"
    compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS database_clinicas" 2>/dev/null'
    gunzip -c "$origen/base.sql.gz" | compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" 2>/dev/null'
    usuarios_bd
    info "Restaurando los documentos…"
    compose run --rm --no-deps -T -v "$(cd "$origen" && pwd):/respaldo:ro" --entrypoint sh app -c \
        'd="/var/www/html/Modulo Documentacion/uploads/documentos"; find "$d" -mindepth 1 -name "doc_*.pdf" -delete; tar -xzf /respaldo/documentos.tar.gz -C "$d"; chown -R www-data:www-data "$d"'
    compose up -d; esperar_salud app
    ok "Restauración completa desde $origen"
}
