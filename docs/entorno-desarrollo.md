# Entorno de desarrollo — S.I.G.S.M. V2

## Requisitos

- Docker Engine con el plugin Docker Compose.
- Git.
- El puerto `8090` libre en `127.0.0.1` (se puede cambiar con `APP_PORT`).

## Primer arranque

```sh
cp entorno-v2/.env.example entorno-v2/.env
chmod 600 entorno-v2/.env
# Completar cada valor con uno aleatorio: openssl rand -hex 24
sh entorno-v2/recrear-base-prueba.sh   # BORRA la base local y la recrea con datos ficticios
```

La aplicación queda en <http://127.0.0.1:8090/index.php>.

## Scripts de `entorno-v2/`

Se pueden ejecutar con `sh` o directamente (`./`). Tienen bit de ejecución en git desde la auditoría integral del 2026-12-09.

| Script | Qué hace |
|---|---|
| `iniciar.sh` | Levanta el entorno conservando los datos |
| `detener.sh` | Detiene el entorno |
| `recrear-base-prueba.sh` | Borra la base local y la recrea: esquema → migraciones → usuarios de BD → datos ficticios |
| `recrear-base-demo.sh` | Recrea la base con datos de demostración. Necesita un archivo de usuarios que no está en el repositorio |
| `probar.sh` | Recrea la base, ejecuta las pruebas de integración y vuelve a recrearla |

## Pruebas

```sh
sh entorno-v2/recrear-base-prueba.sh
docker compose -f entorno-v2/docker-compose.yml exec -T app php pruebas/pruebas-integracion.php
```

- Hay 226 pruebas de integración: las 219 de la versión 2.0.8 y 7 de la auditoría integral (sección 17).
- Los verificadores `pruebas/verificar-logins.php` y `pruebas/verificar-funcionario.php` son de solo lectura.
- `pruebas/verificar-demo.php` crea datos: no se ejecuta en instancias compartidas.

## Migraciones

```sh
docker compose -f entorno-v2/docker-compose.yml exec app php database/migrar.php estado
docker compose -f entorno-v2/docker-compose.yml exec app php database/migrar.php aplicar
```

## Distribución portátil

`distribucion/construir.sh` genera las instalaciones Demo e Institucional. Las instrucciones están en `distribucion/LEEME-DISTRIBUCION.txt` y en los manuales de `distribucion/documentacion/fuentes/`.
