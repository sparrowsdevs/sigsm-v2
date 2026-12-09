#!/usr/bin/env bash
# S.I.G.S.M. — instalación NATIVA en Linux (Apache + PHP + MySQL del sistema, sin Docker).
# Se carga desde los scripts de la carpeta de instalación (requiere herramientas/comun.sh).
#
# Soportado y PROBADO: Ubuntu 24.04 LTS (PHP 8.3, MySQL 8.0, Apache 2.4).
# Previsto pero NO probado: Ubuntu 22.04 (PHP 8.1), Fedora / RHEL 9 y derivados (dnf).
# No soportado: distribuciones que solo ofrecen MariaDB (Debian, openSUSE, Arch): S.I.G.S.M. usa MySQL 8
#   (restricciones CHECK, columnas generadas, RANDOM_BYTES, intercalación utf8mb4_0900). Puede usarse la
#   modalidad Docker, o instalar MySQL 8 desde el repositorio oficial de MySQL y volver a ejecutar.

NOMBRE_BD="sigsm_${TIPO}"
USUARIO_APP="sigsm_${TIPO}_app"
USUARIO_MIGRA="sigsm_${TIPO}_migra"
DESTINO="/opt/sigsm-${TIPO}"
ENV_NATIVO="/etc/sigsm-${TIPO}.env"

como_root() { [ "$(id -u)" = 0 ] || error "La instalación nativa necesita permisos de administrador: ejecute con sudo."; }

hay_systemd() { [ -d /run/systemd/system ]; }

servicio() { # servicio <accion> <nombre>
    if hay_systemd; then systemctl "$1" "$2"; else service "$2" "$1"; fi
}

# El servidor web (www-data/apache) debe poder atravesar la carpeta del socket de MySQL.
# Con systemd ya es 755; sin systemd (contenedores, WSL) el script de inicio puede dejarla en 700.
socket_accesible() { for d in /var/run/mysqld /run/mysqld; do [ -d "$d" ] && chmod 755 "$d"; done; return 0; }

detectar_distribucion() {
    [ -r /etc/os-release ] || error "No se pudo identificar la distribución (falta /etc/os-release)."
    # shellcheck source=/dev/null
    . /etc/os-release
    DISTRO_ID=${ID:-desconocida}; DISTRO_VER=${VERSION_ID:-?}; DISTRO_LIKE=${ID_LIKE:-}
    case "$DISTRO_ID" in
        ubuntu) GESTOR=apt; WEB=apache2; BD_SERVICIO=mysql
                [ "$DISTRO_VER" = 24.04 ] || aviso "Ubuntu $DISTRO_VER no fue probado (solo 24.04)." ;;
        fedora|rhel|rocky|almalinux|centos) GESTOR=dnf; WEB=httpd; BD_SERVICIO=mysqld
                aviso "$DISTRO_ID $DISTRO_VER: instalación prevista pero NO probada." ;;
        debian) error "Debian solo ofrece MariaDB, que S.I.G.S.M. no soporta. Use la modalidad Docker o instale MySQL 8 (repositorio oficial de MySQL) y vuelva a ejecutar con SIGSM_MYSQL_EXISTENTE=1." ;;
        *) if [ "${SIGSM_MYSQL_EXISTENTE:-0}" != 1 ]; then
               error "Distribución «$DISTRO_ID» no soportada para la instalación nativa. Use la modalidad Docker."
           fi
           GESTOR=ninguno; WEB=apache2; BD_SERVICIO=mysql ;;
    esac
    info "Distribución detectada: $DISTRO_ID $DISTRO_VER (paquetes: $GESTOR)"
}

instalar_paquetes() {
    local faltan=0
    command -v php >/dev/null 2>&1 || faltan=1
    command -v mysqld >/dev/null 2>&1 || command -v mysql >/dev/null 2>&1 || faltan=1
    { command -v apache2 >/dev/null 2>&1 || command -v httpd >/dev/null 2>&1; } || faltan=1
    local mods=""; [ "$faltan" = 0 ] && mods=$(php -m)
    if [ "$faltan" = 0 ] && grep -qix pdo_mysql <<<"$mods" && grep -qix mbstring <<<"$mods"; then
        info "PHP, MySQL y Apache ya están instalados: se usan los existentes."
        return 0
    fi
    info "Instalando dependencias desde los repositorios de la distribución (requiere Internet)…"
    case "$GESTOR" in
        apt) export DEBIAN_FRONTEND=noninteractive
             apt-get update -qq
             apt-get install -y -qq apache2 libapache2-mod-php php-cli php-mysql php-mbstring mysql-server curl >/dev/null ;;
        dnf) dnf install -y -q httpd php php-cli php-mysqlnd php-mbstring mysql-server curl ;;
        *)   error "Faltan PHP, MySQL o Apache y no hay un gestor de paquetes soportado para instalarlos." ;;
    esac
    ok "Dependencias instaladas."
}

verificar_versiones() {
    local php_v mysql_v
    php_v=$(php -r 'echo PHP_VERSION;')
    php -r 'exit(version_compare(PHP_VERSION, "8.1.0", ">=") ? 0 : 1);' || error "Se necesita PHP 8.1 o superior (hay $php_v)."
    local mods; mods=$(php -m)
    for ext in pdo_mysql mbstring fileinfo iconv; do
        grep -qix "$ext" <<<"$mods" || error "Falta la extensión de PHP «$ext»."
    done
    mysql_v=$(mysqld --version 2>/dev/null || mysql --version)
    if [[ "${mysql_v,,}" == *mariadb* ]]; then
        error "Se encontró MariaDB ($mysql_v). S.I.G.S.M. requiere MySQL 8.0.16 o superior."
    fi
    ok "PHP $php_v · $(printf '%s' "$mysql_v" | grep -oE '[0-9]+\.[0-9]+\.[0-9]+' | head -1) (MySQL)"
}

mysql_root() { mysql --protocol=socket -uroot "$@"; }

importar_renombrando() { # importar_renombrando <archivo .sql o .sql.gz>
    local lector=cat; case "$1" in *.gz) lector="gunzip -c";; esac
    $lector "$1" | sed -E "s/^(CREATE DATABASE( IF NOT EXISTS| \/\*!32312 IF NOT EXISTS\*\/)? |USE )\`?database_clinicas\`?/\1\`$NOMBRE_BD\`/" | mysql_root
}

instalar_nativo() {
    como_root
    detectar_distribucion
    instalar_paquetes
    verificar_versiones
    [ -f "$MARCA_NATIVO" ] && { info "S.I.G.S.M. ($TIPO) ya está instalado en modo nativo."; iniciar_nativo; return 0; }

    servicio start "$BD_SERVICIO" >/dev/null 2>&1 || true
    socket_accesible
    for _ in $(seq 1 30); do mysql_root -e 'SELECT 1' >/dev/null 2>&1 && break; sleep 1; done
    mysql_root -e 'SELECT 1' >/dev/null 2>&1 || error "No se pudo conectar a MySQL como root por socket."
    if [ "$(mysql_root -N -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$NOMBRE_BD'")" != 0 ]; then
        error "Ya existe la base $NOMBRE_BD en este MySQL. No se sobrescribe: respáldela y elimínela a mano si quiere reinstalar."
    fi

    info "Copiando la aplicación a $DESTINO…"
    [ -e "$DESTINO" ] && error "$DESTINO ya existe. No se sobrescribe."
    mkdir -p "$DESTINO"
    cp -a "$DIR/aplicacion/." "$DESTINO/"
    local up="$DESTINO/Modulo Documentacion/uploads/documentos"
    mkdir -p "$up"
    chown -R root:root "$DESTINO"; find "$DESTINO" -type d -exec chmod 755 {} +; find "$DESTINO" -type f -exec chmod 644 {} +
    chown www-data:www-data "$up" 2>/dev/null || chown apache:apache "$up"; chmod 750 "$up"
    if [ "$TIPO" = demo ]; then
        mkdir -p "$DESTINO/database/datos-prueba"
        cp "$DIR/datos/usuarios-prueba.php" "$DESTINO/database/datos-prueba/usuarios-prueba.php"
        tar -xzf "$DIR/datos/documentos.tar.gz" -C "$up"
        chown -R "$(stat -c %U "$up"):$(stat -c %G "$up")" "$up"
    fi

    local app_pass migra_pass token ip url
    app_pass=$(aleatorio); migra_pass=$(aleatorio); token=$(aleatorio)
    if [ "${SIGSM_RED:-0}" = 1 ]; then ip=0.0.0.0; url="http://$(hostname -I | awk '{print $1}'):$PUERTO"; else ip=127.0.0.1; url="http://127.0.0.1:$PUERTO"; fi
    umask 077
    cat > "$ENV_NATIVO" <<EOF
SIGSM_DB_HOST=localhost
SIGSM_DB_PORT=3306
SIGSM_DB_NAME=$NOMBRE_BD
SIGSM_DB_USER=$USUARIO_APP
SIGSM_DB_PASS=$app_pass
SIGSM_MIGRA_USER=$USUARIO_MIGRA
SIGSM_MIGRA_PASS=$migra_pass
SIGSM_TOKEN=$token
SIGSM_URL_BASE=$url
SIGSM_ENTORNO=$( [ "$TIPO" = demo ] && echo prueba || echo produccion )
EOF
    chmod 600 "$ENV_NATIVO"

    info "Creando la base $NOMBRE_BD…"
    if [ "$TIPO" = demo ]; then
        importar_renombrando "$DIR/datos/base.sql.gz"
    else
        importar_renombrando "$DESTINO/database/query/sigsm-docker.sql"
    fi
    local cli_env=(env $(grep -v '^#' "$ENV_NATIVO" | xargs))
    SIGSM_BD=$NOMBRE_BD APP_USER=$USUARIO_APP MIGRA_USER=$USUARIO_MIGRA BD_HOST_USUARIOS=localhost MYSQL_CMD="mysql --protocol=socket -uroot" \
        APP_PASS=$app_pass MIGRA_PASS=$migra_pass sh "$DESTINO/database/usuarios-bd.sh" >/dev/null
    "${cli_env[@]}" php "$DESTINO/database/migrar.php" aplicar | tail -1
    SIGSM_BD=$NOMBRE_BD APP_USER=$USUARIO_APP MIGRA_USER=$USUARIO_MIGRA BD_HOST_USUARIOS=localhost MYSQL_CMD="mysql --protocol=socket -uroot" \
        APP_PASS=$app_pass MIGRA_PASS=$migra_pass sh "$DESTINO/database/usuarios-bd.sh" >/dev/null
    if [ "$TIPO" = institucional ]; then
        local salida codigo
        salida=$("${cli_env[@]}" php "$DESTINO/database/instalacion.php" preparar-institucional)
        codigo=$(printf '%s\n' "$salida" | sed -n 's/^CODIGO_INSTALACION=//p')
        [ -n "$codigo" ] || error "No se pudo preparar la base institucional: $salida"
        printf 'S.I.G.S.M. — Código de instalación (un solo uso)\n\n    %s\n\nSe pide en el asistente la primera vez que se abre el sistema.\n' "$codigo" > "$DIR/CODIGO_INSTALACION.txt"
        chmod 600 "$DIR/CODIGO_INSTALACION.txt"
        [ -n "${SUDO_USER:-}" ] && chown "$SUDO_USER" "$DIR/CODIGO_INSTALACION.txt" || true
        ok "Código de instalación en: $DIR/CODIGO_INSTALACION.txt"
    fi

    configurar_apache "$ip"
    mkdir -p "$DIR/nativo"; date '+%Y-%m-%d %H:%M:%S' > "$MARCA_NATIVO"
    iniciar_nativo
}

configurar_apache() {
    local ip=$1 conf
    if [ "$WEB" = apache2 ]; then
        a2enmod -q php* headers >/dev/null 2>&1 || a2enmod -q headers >/dev/null
        conf="/etc/apache2/sites-available/sigsm-$TIPO.conf"
    else
        conf="/etc/httpd/conf.d/sigsm-$TIPO.conf"
    fi
    umask 077
    {
        echo "# S.I.G.S.M. ($TIPO) — generado por INSTALAR_NATIVO_LINUX.sh. Contiene secretos: permisos 600."
        echo "Listen $ip:$PUERTO"
        echo "<VirtualHost $ip:$PUERTO>"
        echo "    DocumentRoot \"$DESTINO\""
        echo "    ServerSignature Off"
        while IFS='=' read -r k v; do [ -n "$k" ] && [ "${k#\#}" = "$k" ] && echo "    SetEnv $k \"$v\""; done < "$ENV_NATIVO"
        cat <<EOF
    <Directory "$DESTINO">
        Options -Indexes
        AllowOverride None
        Require all granted
        DirectoryIndex index.php
    </Directory>
    <Directory "$DESTINO/Modulo Documentacion/uploads">
        Require all denied
    </Directory>
    <DirectoryMatch "^$DESTINO/(\.git|database|docker|entorno-v2|pruebas|distribucion)(/|\$)">
        Require all denied
    </DirectoryMatch>
    <FilesMatch "(\.(md|yml|yaml|sql|sh|env|lock|log|ini)|^Dockerfile|^\.env.*|^generar-hash\.php)\$">
        Require all denied
    </FilesMatch>
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set Referrer-Policy "same-origin"
    php_admin_value upload_max_filesize 12M
    php_admin_value post_max_size 14M
    php_admin_value date.timezone America/Montevideo
    php_admin_flag display_errors off
    php_admin_flag session.cookie_httponly on
    php_admin_flag session.use_strict_mode on
</VirtualHost>
EOF
    } > "$conf"
    chmod 600 "$conf"
    [ "$WEB" = apache2 ] && a2ensite -q "sigsm-$TIPO" >/dev/null
    if [ "$WEB" = apache2 ]; then [[ "$(apache2ctl configtest 2>&1)" == *"Syntax OK"* ]] || error "La configuración de Apache tiene errores: apache2ctl configtest"; fi
    ok "Apache configurado en $ip:$PUERTO"
}

iniciar_nativo() {
    detectar_distribucion >/dev/null
    servicio start "$BD_SERVICIO" >/dev/null 2>&1 || true
    socket_accesible
    [ "$WEB" = apache2 ] && a2ensite -q "sigsm-$TIPO" >/dev/null 2>&1
    if [ "$WEB" = apache2 ] && ! hay_systemd; then apache2ctl -k graceful >/dev/null 2>&1 || apache2ctl -k start; else servicio restart "$WEB" >/dev/null 2>&1 || servicio start "$WEB"; fi
    local url; url=$(grep '^SIGSM_URL_BASE=' "$ENV_NATIVO" | cut -d= -f2-)
    for _ in $(seq 1 30); do curl -s -o /dev/null "$url/index.php" && break; sleep 1; done
    ok "S.I.G.S.M. ($TIPO, nativo) está funcionando en: $url"
}

detener_nativo() {
    como_root; detectar_distribucion >/dev/null
    if [ "$WEB" = apache2 ]; then a2dissite -q "sigsm-$TIPO" >/dev/null 2>&1 || true; fi
    if [ "$WEB" = apache2 ] && ! hay_systemd; then apache2ctl -k graceful >/dev/null 2>&1 || true; else servicio reload "$WEB" >/dev/null 2>&1 || true; fi
    ok "S.I.G.S.M. ($TIPO) detenido (sitio de Apache deshabilitado; MySQL y los datos siguen intactos). Para volver: INICIAR_LINUX.sh"
}

estado_nativo() {
    local url codigo; url=$(sudo -n grep '^SIGSM_URL_BASE=' "$ENV_NATIVO" 2>/dev/null | cut -d= -f2- || true)
    [ -n "$url" ] || url="http://127.0.0.1:$PUERTO"
    codigo=$(curl -s -o /dev/null -w '%{http_code}' "$url/index.php" || true)
    if [ "$codigo" = 200 ] || [ "$codigo" = 302 ]; then ok "Modo nativo · responde en $url (HTTP $codigo)"; else aviso "Modo nativo · no responde en $url"; fi
}

respaldar_nativo() {
    como_root
    local destino="$DIR/respaldos/$(date '+%Y%m%d-%H%M%S')"
    umask 077; mkdir -p "$destino"
    mysqldump --protocol=socket -uroot --single-transaction --routines --triggers --set-gtid-purged=OFF --databases "$NOMBRE_BD" \
        | sed -E "s/^(CREATE DATABASE( \/\*!32312 IF NOT EXISTS\*\/)? |USE )\`$NOMBRE_BD\`/\1\`database_clinicas\`/" | gzip > "$destino/base.sql.gz"
    (cd "$DESTINO/Modulo Documentacion/uploads/documentos" && tar -czf - .) > "$destino/documentos.tar.gz"
    printf 'tipo=%s\nversion=%s\nfecha=%s\nmodo=nativo\n' "$TIPO" "$VERSION" "$(date -Iseconds)" > "$destino/RESPALDO.txt"
    (cd "$destino" && sha256sum base.sql.gz documentos.tar.gz RESPALDO.txt > SHA256SUMS)
    [ -n "${SUDO_USER:-}" ] && chown -R "$SUDO_USER" "$destino" || true
    ok "Respaldo listo: $destino"
    echo "$destino"
}

restaurar_nativo() {
    como_root
    local origen=${1:?Indique la carpeta del respaldo}
    (cd "$origen" && sha256sum -c --quiet SHA256SUMS) || error "El respaldo no coincide con sus sumas SHA-256."
    grep -q "^tipo=$TIPO\$" "$origen/RESPALDO.txt" || error "Ese respaldo no es de la instalación «$TIPO»."
    if [ "${SIGSM_CONFIRMAR:-}" != RESTAURAR ]; then
        printf 'Esto REEMPLAZA la base y los documentos actuales. Escriba RESTAURAR para continuar: '; read -r r; [ "$r" = RESTAURAR ] || error "Cancelado."
    fi
    respaldar_nativo >/dev/null
    mysql_root -e "DROP DATABASE IF EXISTS \`$NOMBRE_BD\`"
    importar_renombrando "$origen/base.sql.gz"
    local app_pass migra_pass
    app_pass=$(grep '^SIGSM_DB_PASS=' "$ENV_NATIVO" | cut -d= -f2-); migra_pass=$(grep '^SIGSM_MIGRA_PASS=' "$ENV_NATIVO" | cut -d= -f2-)
    SIGSM_BD=$NOMBRE_BD APP_USER=$USUARIO_APP MIGRA_USER=$USUARIO_MIGRA BD_HOST_USUARIOS=localhost MYSQL_CMD="mysql --protocol=socket -uroot" \
        APP_PASS=$app_pass MIGRA_PASS=$migra_pass sh "$DESTINO/database/usuarios-bd.sh" >/dev/null
    local up="$DESTINO/Modulo Documentacion/uploads/documentos"
    find "$up" -mindepth 1 -name 'doc_*.pdf' -delete; tar -xzf "$origen/documentos.tar.gz" -C "$up"
    chown -R "$(stat -c %U "$up"):$(stat -c %G "$up")" "$up"
    ok "Restauración completa desde $origen"
}
