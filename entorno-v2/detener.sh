#!/bin/sh
# Detiene el entorno V2 conservando la base de prueba (para borrarla: docker compose down -v).
cd "$(dirname "$0")" && docker compose stop
