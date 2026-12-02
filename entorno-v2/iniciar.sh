#!/bin/sh
# Inicia el entorno local V2 (aplicación en http://127.0.0.1:8090). No toca los contenedores sigsm-app-1 / sigsm-db-1.
cd "$(dirname "$0")" && docker compose up -d --wait && echo "S.I.G.S.M. V2: http://127.0.0.1:8090/index.php"
