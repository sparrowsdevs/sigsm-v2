<!-- tipo: INFORME DE VALIDACIÓN | titulo_corto: Validación de los instaladores | alcance: Demo e Institucional | destinatario: Autoridades y personal técnico del Hospital de Clínicas -->
# Informe de validación de los instaladores

**Producto:** S.I.G.S.M. 2.0.8 · distribución portátil `SIGSM_USB_DISTRIBUTION` · **Fecha:** 3 de diciembre de 2026

**Criterio.** Una prueba figura como **superada** solo si se ejecutó y su resultado se comprobó. Lo que no se pudo ejecutar figura como **pendiente**, con el motivo. Ningún resultado se infirió.

## 1. Entorno de prueba

| Elemento | Detalle |
|---|---|
| Equipo | Debian GNU/Linux 12 (kernel 6.1), x86_64 |
| Docker | Engine 29.4.0, Compose 5.1.3 (v2) |
| Prueba nativa | Contenedor desechable **Ubuntu 24.04** (PHP 8.3.6, MySQL 8.0.46, Apache 2.4.58), con los paquetes descargados de los repositorios oficiales de Ubuntu (autorizado) |
| Navegador de prueba | Brave (Chromium) sin interfaz, controlado por el protocolo DevTools, en escritorio (1280×900) y teléfono (390×844) |
| Distribución probada | Construida con `distribucion/construir.sh` a partir de la rama `version/2.0.8`, en una carpeta de prueba. La entregada se construyó con el mismo procedimiento, sobre el commit final de la rama |

## 2. Pruebas del código (base de las dos instalaciones)

| Suite | Resultado |
|---|---|
| Pruebas de integración (`pruebas/pruebas-integracion.php`) | **219/219** |
| Regresión en navegador (51 pruebas de pantallas y comportamiento) | **51/51** |
| QR por documento en navegador (decodificación del QR en pantalla y en PNG, teléfono) | **17/17** |
| Asistente de instalación por HTTP: CSRF, código obligatorio, bloqueo tras 5 intentos, contraseña débil, cédula inválida, dos confirmaciones simultáneas, reutilización | **13/13** |
| Asistente en el navegador: los 5 pasos, validaciones, teléfono, sin recursos externos, ingreso del administrador, asistente cerrado | **14/14** (en las instalaciones Docker y nativa) |

## 3. Modalidad Docker en Linux

Se probaron la **Demo** y la **Institucional**, instaladas a la vez en el mismo equipo.

| # | Prueba | Resultado |
|---|---|---|
| 1 | Verificación SHA-256 de la distribución (364 archivos) | ✔ Superada |
| 2 | Instalación limpia de la Demo, cargando la imagen de la aplicación desde el TAR (sin Docker Hub) | ✔ Superada (≈ 52 s) |
| 3 | Instalación limpia de la Institucional | ✔ Superada (≈ 37 s) |
| 4 | `docker/.env` y `CODIGO_INSTALACION.txt` con permisos 600; contraseñas generadas en el equipo | ✔ Superada |
| 5 | Base institucional limpia: 41 tablas, 66 claves foráneas, 6 CHECK, 134 índices, migraciones 0001–0007; 0 usuarios, pacientes, documentos, solicitudes, vehículos, ubicaciones y auditoría; catálogos y roles presentes | ✔ Superada |
| 6 | Asistente: código, institución, administrador, configuración, confirmación; asistente bloqueado después | ✔ Superada |
| 7 | Login, módulos (17 pantallas sin errores), rutas internas inaccesibles, carga de PDF con QR, acceso público por QR, token alterado rechazado | ✔ Demo 11/11 · Institucional 14/14 |
| 8 | Roles y permisos: el solicitante no entra a Administración; el administrador crea usuarios y asigna roles; nadie se asigna roles a sí mismo; cambio obligatorio de la contraseña inicial | ✔ Superada |
| 9 | Detener e iniciar; persistencia de los datos; estado del sistema | ✔ Superada |
| 10 | Corte abrupto de los contenedores (`docker kill`) y recuperación con INICIAR, sin pérdida de datos | ✔ Superada |
| 11 | Respaldo (sumas verificables, permisos 700), cambio posterior, cancelación sin escribir RESTAURAR, restauración, respaldo automático previo, permisos de la aplicación restablecidos | ✔ Superada |
| 12 | Aislamiento: volúmenes, bases y credenciales separados; un respaldo institucional no se restaura en la Demo | ✔ Superada |
| 13 | Demo: volver a los datos originales | ✔ Superada |
| 14 | Reconstrucción institucional: confirmación incorrecta sin efecto; con confirmación, respaldo previo y base limpia con un código nuevo; la Demo no se afecta | ✔ Superada |
| 15 | Sin recursos de Internet en la interfaz (fuentes e íconos locales; ninguna petición a otros dominios) | ✔ Superada |
| 16 | Política de reinicio automático `unless-stopped` configurada | ✔ Verificada en la configuración |

**Resumen de las pruebas de operación:** 23/23 (detener e iniciar, corte, respaldo y restauración, demo, aislamiento, reconstrucción).

## 4. Modalidad nativa en Linux (Ubuntu 24.04)

| # | Prueba | Resultado |
|---|---|---|
| 1 | Detección de la distribución e instalación de dependencias con apt | ✔ Superada |
| 2 | Instalación de la Demo y de la Institucional en el mismo MySQL (bases y usuarios distintos) | ✔ Superada |
| 3 | Configuración de Apache con las restricciones de la imagen; `/etc/sigsm-*.env` y el sitio con permisos 600 | ✔ Superada |
| 4 | Funcionalidad: Demo 11/11 · Institucional (asistente 14/14 y validación 14/14) | ✔ Superada |
| 5 | Detener e iniciar, estado, respaldo (formato portable), restauración, aislamiento entre bases, datos originales de la Demo | ✔ 9/9 |
| 6 | Restablecimiento de la contraseña por consola (la anterior deja de valer, cambio obligatorio, auditado) | ✔ Superada |
| 7 | Mecanismo de la modalidad nativa de **Windows** (servidor integrado de PHP con `router.php`), ejecutado en Linux | ✔ 11/11, y bloqueo de las carpetas internas |

**Problemas encontrados y corregidos durante estas pruebas:**

- comprobaciones con `grep -q` bajo `pipefail` que fallaban por SIGPIPE;
- sitio de Apache no rehabilitado al iniciar después de detener;
- carpeta del socket de MySQL inaccesible sin systemd;
- mensaje del código de instalación mostrado cuando ya no correspondía.

El contenedor de prueba requirió `--init` para que el posinstalador de MySQL terminara. Es un detalle del contenedor, no del instalador: un Ubuntu real usa systemd.

## 5. Pendientes (no ejecutadas)

| Prueba | Motivo | Cómo completarla |
|---|---|---|
| **Todos los scripts de Windows** (Docker Desktop y nativo) | No hay un equipo Windows en el entorno de prueba, ni PowerShell | Ejecutar en Windows 10/11 con Docker Desktop la misma lista de la sección 3, y la nativa con PHP y MySQL para Windows |
| Reinicio real del equipo | El reinicio del servicio Docker o del equipo requiere permisos de administrador que no estaban disponibles | Reiniciar con las instalaciones en marcha y comprobar que respondan sin ejecutar INICIAR |
| Funcionamiento con la red desconectada por completo | El equipo de prueba tenía Internet. Se comprobó que no se descarga nada (`pull_policy: never`, imágenes desde TAR, sin recursos externos) | Desconectar la red y repetir la instalación de la sección 3 |
| Ubuntu 22.04, Fedora, RHEL y derivados (nativo) | No probados | Ejecutar el instalador nativo y la validación en cada una |
| Lectura del QR con un teléfono físico en la red local (`--red`) | Se probó con decodificación automática y vista de teléfono, sin un teléfono físico | Instalar con `--red` y escanear desde un teléfono de la misma red |
| Publicación con HTTPS y dominio | Fuera del alcance de la distribución portátil | Ver `MANUAL_DOCKER.pdf`, sección 5 |

## 6. Limitaciones conocidas

- **MariaDB no está soportada.** Debian, openSUSE y Arch requieren Docker o MySQL 8 del repositorio oficial de MySQL.
- **La modalidad nativa requiere Internet** para instalar los paquetes, salvo que ya estén instalados. Docker Desktop y Docker Engine tampoco vienen incluidos.
- **La modalidad nativa de Windows** usa el servidor integrado de PHP: un solo equipo, uso de capacitación o evaluación.
- **El acceso desde la red local es por HTTP.** Para el uso con pacientes se recomienda HTTPS con un dominio.
- **La imagen de la aplicación se construyó** a partir de la imagen local de desarrollo `sigsm-app:2.0-dev`, que deriva de la oficial `php:8.3-apache` con PHP 8.3.37, porque la imagen oficial no estaba etiquetada en el equipo y no se descargó. El script `construir.sh` usa la oficial cuando está disponible.
- **Docker Desktop:** su licencia puede requerir una suscripción paga en organizaciones grandes.
