#!/bin/sh
# Ayudante de pruebas: login con cookie propia por perfil.  Uso: . pruebas/sesion.sh ; login 10000003 ; pagina "/ruta"
B=${B:-http://127.0.0.1:8090}
DIR=${DIR:-/tmp/sigsm-pruebas}; mkdir -p "$DIR"
login() { rm -f "$DIR/$1.txt"; curl -s -c "$DIR/$1.txt" -b "$DIR/$1.txt" -X POST --data-urlencode "cedula=$1" --data-urlencode "contrasena=${2:-Prueba.2026!}" "$B/Servicios%20Comunes/Autenticacion/procesar-login.php"; echo; }
pagina() { curl -s -b "$DIR/$1.txt" -c "$DIR/$1.txt" -o "$DIR/ultima.html" -w "%{http_code}" "$B$2"; }
csrf() { pagina "$1" "/Servicios%20Comunes/Vista%20General/inicio.php" >/dev/null; sed -n 's/.*name="csrf-token" content="\([a-f0-9]*\)".*/\1/p' "$DIR/ultima.html" | head -1; }
