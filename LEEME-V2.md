# S.I.G.S.M. V2 — Instalación y ejecución

Rama: `v2`. Esta versión agrega roles y permisos combinables, el circuito
solicitud → aprobación → planificación → traslado, gestión de flota, documentación
confidencial, encuestas con filtros por período y auditoría. Informe técnico del
desarrollo: [`INFORME-SIGSM-V2.md`](INFORME-SIGSM-V2.md). Cierre de la etapa:
[`INFORME-CIERRE-V2.md`](INFORME-CIERRE-V2.md).

## Requisitos

- Docker con el plugin `docker compose`.
- Puerto local libre (por defecto `8090`, solo en `127.0.0.1`).

El entorno V2 es un proyecto Docker propio (`sigsm-v2`, MySQL 8.4): **no usa ni
modifica** los contenedores ni la base de la V1.

## Primer arranque

```sh
cp entorno-v2/.env.example entorno-v2/.env
chmod 600 entorno-v2/.env
# editar entorno-v2/.env: cada valor con `openssl rand -hex 24`
entorno-v2/recrear-base-prueba.sh      # base de prueba desde cero + migraciones + datos ficticios
```

Abrir <http://127.0.0.1:8090/index.php>. En modo **prueba** la pantalla de inicio
de sesión muestra las cuentas ficticias (rango `1000000x`) con su contraseña común,
definidas en `database/datos-prueba/usuarios-prueba.php`.

| Script (`entorno-v2/`) | Qué hace |
|---|---|
| `iniciar.sh` / `detener.sh` | Levanta o detiene el entorno (conserva los datos). |
| `recrear-base-prueba.sh` | **Borra** la base local y la recrea: línea base V1 → migraciones → usuarios de BD con mínimo privilegio → semilla ficticia. |
| `probar.sh` | Recrea la base de prueba y ejecuta las pruebas de integración (`pruebas/pruebas-integracion.php`). |
| `recrear-base-demo.sh <archivo>` | Reproduce el escenario de la instancia compartida con un archivo de usuarios **externo al repositorio**. |

## Base de datos

- Migraciones numeradas y reversibles en `database/migraciones/` (`NNNN_nombre.sql`
  y su `NNNN_nombre.down.sql`). Aplicar: `php database/migrar.php aplicar`;
  revertir la última: `php database/migrar.php revertir`; estado: `php database/migrar.php estado`.
- `database/usuarios-bd.sh` crea `sigsm_app` (solo DML; no puede borrar la auditoría
  ni alterar el esquema) y `sigsm_migra` (DDL, solo para migraciones).
- La semilla (`database/datos-prueba/semilla-v2.php`) solo corre por consola con
  `SIGSM_ENTORNO=prueba` o `demo` y genera **exclusivamente datos ficticios**.

## Variables de entorno de la aplicación

| Variable | Uso |
|---|---|
| `SIGSM_ENTORNO` | `produccion` (por defecto), `prueba` (muestra cuentas de prueba en el login) o `demo` (instancia compartida: sin panel de cuentas). |
| `SIGSM_DB_HOST`, `SIGSM_DB_PORT`, `SIGSM_DB_NAME`, `SIGSM_DB_USER`, `SIGSM_DB_PASS` | Conexión de la aplicación (usuario de mínimo privilegio). |
| `SIGSM_MIGRA_USER`, `SIGSM_MIGRA_PASS` | Usuario de migraciones. |
| `SIGSM_TOKEN` | Token del repositorio público (QR). Aleatorio, mínimo 32 caracteres. |
| `SIGSM_URL_BASE` | URL pública (se usa en el QR). |
| `SIGSM_CONFIAR_PROXY` | `1` solo si la aplicación está detrás de un proxy inverso propio que reescribe `X-Forwarded-For` y no es accesible directamente. |

## Pruebas

```sh
entorno-v2/probar.sh
```

Incluye permisos y alcances por rol, el circuito completo de traslados, carrera de
asignaciones, documentación confidencial, encuestas, paginación en servidor, límites
de fechas y controles de la plataforma (rutas internas, cabeceras, cookie, auditoría).

## Seguridad del repositorio

No se versionan: `entorno-v2/.env`, volcados de base, documentos subidos, archivos de
credenciales de la instancia compartida ni informes con detalles de infraestructura.
