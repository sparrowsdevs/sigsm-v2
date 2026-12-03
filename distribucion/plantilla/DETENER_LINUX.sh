#!/usr/bin/env bash
# S.I.G.S.M. — ver LEEME.txt. Funciona con Docker o con la instalación nativa (si se hizo).
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; export DIR
. "$DIR/herramientas/comun.sh"; . "$DIR/nativo/nativo.sh"
if [ "$(modo)" = nativo ]; then detener_nativo; else detener_docker; fi
