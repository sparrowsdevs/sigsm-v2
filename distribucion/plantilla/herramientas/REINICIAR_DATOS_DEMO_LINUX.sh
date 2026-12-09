#!/usr/bin/env bash
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"; export DIR
. "$DIR/herramientas/comun.sh"; . "$DIR/nativo/nativo.sh"
# Vuelve los datos de la DEMO a su estado original (los datos de demostración incluidos en datos/).
# Respalda antes el estado actual y pide escribir RESTAURAR.
[ "$TIPO" = demo ] || error "Solo para la instalación Demo."
if [ "$(modo)" = nativo ]; then restaurar_nativo "$DIR/datos"; else restaurar_docker "$DIR/datos"; fi
