#!/usr/bin/env bash
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"; export DIR
. "$DIR/herramientas/comun.sh"; . "$DIR/nativo/nativo.sh"
# Instalación NATIVA (sin Docker). Requiere sudo. Ver MANUAL_INSTALACION_NATIVA.pdf.
for a in "$@"; do [ "$a" = --red ] && export SIGSM_RED=1; done
[ -f "$MARCA_DOCKER" ] && error "Esta carpeta ya se instaló con Docker. No se mezclan modalidades en la misma carpeta."
instalar_nativo
