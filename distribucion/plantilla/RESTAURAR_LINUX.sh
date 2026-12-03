#!/usr/bin/env bash
# S.I.G.S.M. — ver LEEME.txt. Funciona con Docker o con la instalación nativa (si se hizo).
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; export DIR
. "$DIR/herramientas/comun.sh"; . "$DIR/nativo/nativo.sh"
# Uso: RESTAURAR_LINUX.sh respaldos/AAAAMMDD-HHMMSS   (pide escribir RESTAURAR; antes respalda el estado actual)
[ $# -ge 1 ] || error "Uso: $0 <carpeta del respaldo>   (las carpetas están en respaldos/)"
if [ "$(modo)" = nativo ]; then restaurar_nativo "$1"; else restaurar_docker "$1"; fi
