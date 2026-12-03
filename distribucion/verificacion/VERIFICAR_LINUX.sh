#!/usr/bin/env bash
# Verifica que ningún archivo de la distribución esté dañado o alterado (SHA-256).
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 1
echo "Verificando $(wc -l < 04_VERIFICACION/SHA256SUMS.txt) archivos…"
if sha256sum -c --quiet 04_VERIFICACION/SHA256SUMS.txt; then echo "✔ Todos los archivos coinciden con sus sumas SHA-256."; else echo "✘ Hay archivos dañados o modificados (ver arriba). No instale desde esta copia."; exit 1; fi
