#!/usr/bin/env bash
# S.I.G.S.M. — ver LEEME.txt. Funciona con Docker o con la instalación nativa (si se hizo).
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; export DIR
. "$DIR/herramientas/comun.sh"; . "$DIR/nativo/nativo.sh"
# Opciones: --red (primera instalación accesible desde otros equipos de la red local, p. ej. para escanear QR)
for a in "$@"; do [ "$a" = --red ] && export SIGSM_RED=1; done
if [ "$(modo)" = nativo ]; then como_root; iniciar_nativo; else iniciar_docker; fi
