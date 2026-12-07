#!/usr/bin/env bash
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"; export DIR
. "$DIR/herramientas/comun.sh"; . "$DIR/nativo/nativo.sh"
# RECONSTRUIR la instalación institucional desde cero (procedimiento técnico, ver MANUAL_RESPALDOS_Y_RESTAURACION.pdf).
# BORRA la base y los documentos de ESTA instalación Docker. Antes hace un respaldo verificable y exige confirmación escrita.
[ "$(modo)" = docker ] || error "Para la modalidad nativa la reconstrucción es manual (ver el manual)."
requisitos_docker
[ -f "$ENV_FILE" ] || error "No hay una instalación para reconstruir."
aviso "Se BORRARÁN la base de datos y los documentos de S.I.G.S.M. ($TIPO, proyecto $PROYECTO) en este equipo."
printf "Escriba exactamente  RECONSTRUIR %s  para continuar: " "$PROYECTO"; read -r r
[ "$r" = "RECONSTRUIR $PROYECTO" ] || error "Cancelado. No se modificó nada."
info "Respaldo previo obligatorio…"; R=$(respaldar_docker | tail -1)
[ -f "$R/SHA256SUMS" ] || error "No se pudo respaldar: no se borra nada."
compose down -v
rm -f "$MARCA_DOCKER" "$DIR/CODIGO_INSTALACION.txt"
ok "Instalación eliminada (respaldo en $R). Ejecute INICIAR_LINUX.sh para crear una nueva; se generará un nuevo código de instalación."
