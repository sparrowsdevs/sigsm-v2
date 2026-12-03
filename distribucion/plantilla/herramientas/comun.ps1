# S.I.G.S.M. — funciones comunes de los scripts de Windows (PowerShell 5.1 o superior).
# Modalidad Docker (Docker Desktop con WSL2) y modalidad nativa (PHP + MySQL instalados en Windows).
# No contiene secretos: las contraseñas se generan en cada equipo y quedan en docker\.env.
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version 2.0

$Script:DIR = Split-Path -Parent $PSScriptRoot
$Script:CONF = @{}
Get-Content (Join-Path $DIR 'instalacion.conf') | Where-Object { $_ -match '^\s*[A-Z_]+=' } | ForEach-Object {
    $k, $v = $_ -split '=', 2; $Script:CONF[$k.Trim()] = $v.Trim()
}
$Script:TIPO = $CONF['TIPO']; $Script:PROYECTO = $CONF['PROYECTO']; $Script:PUERTO = $CONF['PUERTO']
$Script:ENV_FILE = Join-Path $DIR 'docker\.env'
$Script:MARCA_DOCKER = Join-Path $DIR 'docker\.instalado'
$Script:MARCA_NATIVO = Join-Path $DIR 'nativo\.instalado'

function Info($m)  { Write-Host "» $m" -ForegroundColor Cyan }
function Ok($m)    { Write-Host "✔ $m" -ForegroundColor Green }
function Aviso($m) { Write-Host "! $m" -ForegroundColor Yellow }
function Falla($m) { Write-Host "✘ $m" -ForegroundColor Red; throw $m }

function Aleatorio {
    $b = New-Object byte[] 24
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b)
    -join ($b | ForEach-Object { $_.ToString('x2') })
}
function Modo { if (Test-Path $MARCA_NATIVO) { 'nativo' } else { 'docker' } }

# Ejecuta un programa externo y falla si devuelve error
function Ejecutar([string]$exe, [string[]]$argumentos) {
    & $exe @argumentos
    if ($LASTEXITCODE -ne 0) { Falla "Falló: $exe $($argumentos -join ' ')" }
}

# ------------------------------------------------------------------ Docker
function Requisitos-Docker {
    if (-not (Get-Command docker -ErrorAction SilentlyContinue)) { Falla 'No se encontró Docker. Instale Docker Desktop (con WSL2) — ver MANUAL_INSTALACION_WINDOWS.pdf — o use la instalación nativa.' }
    docker info *> $null
    if ($LASTEXITCODE -ne 0) { Falla 'Docker no responde. Abra Docker Desktop, espere a que diga «Engine running» y vuelva a intentar.' }
    docker compose version *> $null
    if ($LASTEXITCODE -ne 0) { Falla 'Falta Docker Compose v2 (viene con Docker Desktop).' }
}
function Compose([string[]]$a) {
    $base = @('compose', '--project-directory', (Join-Path $DIR 'docker'), '-f', (Join-Path $DIR 'docker\docker-compose.yml'), '--env-file', $ENV_FILE)
    & docker @($base + $a)
    if ($LASTEXITCODE -ne 0) { Falla "Falló: docker compose $($a -join ' ')" }
}
function Leer-Env([string]$clave) {
    $l = Get-Content $ENV_FILE | Where-Object { $_ -like "$clave=*" } | Select-Object -First 1
    if ($l) { ($l -split '=', 2)[1] } else { '' }
}

function Verificar-Sumas([string]$carpeta, [string[]]$soloArchivos) {
    $lineas = Get-Content (Join-Path $carpeta 'SHA256SUMS')
    foreach ($l in $lineas) {
        if ($l -notmatch '^([0-9a-f]{64})\s+\*?(.+)$') { continue }
        $esperado = $Matches[1]; $archivo = $Matches[2]
        if ($soloArchivos -and ($soloArchivos -notcontains $archivo)) { continue }
        $real = (Get-FileHash -Algorithm SHA256 (Join-Path $carpeta $archivo)).Hash.ToLower()
        if ($real -ne $esperado) { Falla "El archivo $archivo no coincide con su suma SHA-256 (está dañado)." }
    }
}

function Cargar-Imagenes {
    $pares = @(@($CONF['IMAGEN_APP'], 'sigsm-app.tar.gz'), @($CONF['IMAGEN_BD'], 'mysql.tar.gz'))
    foreach ($p in $pares) {
        docker image inspect $p[0] *> $null
        if ($LASTEXITCODE -eq 0) { continue }
        $carpeta = Join-Path $DIR 'docker\imagenes'
        Info "Verificando y cargando la imagen $($p[0]) (sin Internet; puede tardar unos minutos)…"
        Verificar-Sumas $carpeta @($p[1])
        Ejecutar docker @('load', '-i', (Join-Path $carpeta $p[1]))
        Ok "Imagen $($p[0]) cargada."
    }
}

function Generar-Env([switch]$Red) {
    if (Test-Path $ENV_FILE) { return }
    $ip = '127.0.0.1'; $url = "http://127.0.0.1:$PUERTO"
    if ($Red) {
        $ipLocal = (Get-NetIPAddress -AddressFamily IPv4 | Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' -and $_.PrefixOrigin -ne 'WellKnown' } | Select-Object -First 1).IPAddress
        $ip = '0.0.0.0'; $url = "http://${ipLocal}:$PUERTO"
    }
    $entorno = if ($TIPO -eq 'demo') { 'prueba' } else { 'produccion' }
    $contenido = @(
        "# Generado por S.I.G.S.M. en este equipo el $(Get-Date -Format 'yyyy-MM-dd HH:mm'). NO copiar ni compartir.",
        "SIGSM_PROYECTO=$PROYECTO", "SIGSM_IP=$ip", "SIGSM_PUERTO=$PUERTO", "SIGSM_URL_BASE=$url", "SIGSM_ENTORNO=$entorno",
        "DB_ROOT_PASSWORD=$(Aleatorio)", "DB_APP_PASSWORD=$(Aleatorio)", "DB_MIGRA_PASSWORD=$(Aleatorio)", "SIGSM_TOKEN=$(Aleatorio)"
    )
    [System.IO.File]::WriteAllLines($ENV_FILE, $contenido)   # UTF-8 sin BOM, fin de línea de Windows (Compose lo acepta)
    Proteger-Archivo $ENV_FILE
    Ok 'Configuración local generada (contraseñas aleatorias propias de este equipo).'
}

# Deja el archivo legible solo por el usuario actual (y SYSTEM/Administradores)
function Proteger-Archivo([string]$ruta) {
    & icacls $ruta /inheritance:r /grant:r "$($env:USERNAME):(R,W)" /grant:r 'SYSTEM:(F)' /grant:r '*S-1-5-32-544:(F)' *> $null
}

function Esperar-Salud([string]$servicio) {
    for ($i = 0; $i -lt 120; $i++) {
        $id = (& docker compose --project-directory (Join-Path $DIR 'docker') -f (Join-Path $DIR 'docker\docker-compose.yml') --env-file $ENV_FILE ps -q $servicio 2>$null)
        if ($id) {
            $estado = (& docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' $id 2>$null)
            if ($estado -eq 'healthy') { return }
        }
        Start-Sleep -Seconds 2
    }
    Falla "El servicio $servicio no quedó listo. Ejecute ESTADO_SISTEMA.bat"
}

function Usuarios-BD {
    Compose @('cp', (Join-Path $DIR 'aplicacion\database\usuarios-bd.sh'), 'db:/tmp/usuarios-bd.sh')
    Compose @('exec', '-T', '-e', "APP_PASS=$(Leer-Env 'DB_APP_PASSWORD')", '-e', "MIGRA_PASS=$(Leer-Env 'DB_MIGRA_PASSWORD')", 'db', 'sh', '-c', "sed -i 's/\r$//' /tmp/usuarios-bd.sh && sh /tmp/usuarios-bd.sh >/dev/null && rm -f /tmp/usuarios-bd.sh")
}

function Primera-Instalacion-Docker {
    Info "Primera instalación de S.I.G.S.M. ($TIPO) con Docker…"
    Compose @('up', '-d', 'db'); Esperar-Salud 'db'
    Usuarios-BD
    if ($TIPO -eq 'demo') {
        Info 'Restaurando los PDF de demostración…'
        Compose @('run', '--rm', '--no-deps', '-T', '-v', "$(Join-Path $DIR 'datos'):/datos:ro", '--entrypoint', 'sh', 'app', '-c',
            'tar -xzf /datos/documentos.tar.gz -C "/var/www/html/Modulo Documentacion/uploads/documentos" && chown -R www-data:www-data "/var/www/html/Modulo Documentacion/uploads/documentos"')
    }
    Compose @('run', '--rm', '--no-deps', '-T', 'app', 'php', '/opt/sigsm/database/migrar.php', 'aplicar')
    Usuarios-BD
    if ($TIPO -eq 'institucional') {
        $salida = & docker compose --project-directory (Join-Path $DIR 'docker') -f (Join-Path $DIR 'docker\docker-compose.yml') --env-file $ENV_FILE run --rm --no-deps -T app php /opt/sigsm/database/instalacion.php preparar-institucional
        $codigo = ($salida | Where-Object { $_ -like 'CODIGO_INSTALACION=*' } | Select-Object -First 1)
        if (-not $codigo) { Falla "No se pudo preparar la base institucional: $salida" }
        $codigo = ($codigo -split '=', 2)[1]
        $archivo = Join-Path $DIR 'CODIGO_INSTALACION.txt'
        [System.IO.File]::WriteAllLines($archivo, @('S.I.G.S.M. — Código de instalación (un solo uso)', '', "    $codigo", '',
            'Se pide en el asistente la primera vez que se abre el sistema.', 'Una vez completado el asistente deja de funcionar y este archivo puede borrarse.'))
        Proteger-Archivo $archivo
        Ok "Base institucional limpia preparada. Código de instalación en: $archivo"
    }
    Set-Content -Path $MARCA_DOCKER -Value (Get-Date -Format 's')
}

function Iniciar-Docker([switch]$Red) {
    Requisitos-Docker; Cargar-Imagenes; Generar-Env -Red:$Red
    if (-not (Test-Path $MARCA_DOCKER)) {
        if (Get-NetTCPConnection -LocalPort $PUERTO -State Listen -ErrorAction SilentlyContinue) { Falla "El puerto $PUERTO está ocupado. Cambie PUERTO en instalacion.conf antes de instalar." }
        Primera-Instalacion-Docker
    }
    Compose @('up', '-d'); Esperar-Salud 'app'
    $url = Leer-Env 'SIGSM_URL_BASE'
    Ok "S.I.G.S.M. ($TIPO) está funcionando en: $url"
    if ($TIPO -eq 'institucional') {
        $estado = & docker compose --project-directory (Join-Path $DIR 'docker') -f (Join-Path $DIR 'docker\docker-compose.yml') --env-file $ENV_FILE exec -T app php /opt/sigsm/database/instalacion.php estado 2>$null
        if ($estado -match 'pendiente') { Info 'Falta la configuración inicial: abra la dirección y complete el asistente con el código de CODIGO_INSTALACION.txt' }
    }
    Start-Process "$url/index.php"
}
function Detener-Docker { Requisitos-Docker; if (-not (Test-Path $ENV_FILE)) { Aviso 'No está instalado en este equipo.'; return }; Compose @('stop'); Ok "S.I.G.S.M. ($TIPO) detenido. Los datos se conservan." }
function Estado-Docker {
    Requisitos-Docker
    if (-not (Test-Path $ENV_FILE)) { Aviso "S.I.G.S.M. ($TIPO) todavía no se instaló (ejecute INICIAR_WINDOWS.bat)."; return }
    Compose @('ps')
    $url = Leer-Env 'SIGSM_URL_BASE'
    try { $r = Invoke-WebRequest -UseBasicParsing -MaximumRedirection 0 -Uri "$url/index.php" -ErrorAction Stop; Ok "Responde en $url (HTTP $($r.StatusCode))" }
    catch { if ($_.Exception.Response) { Ok "Responde en $url (HTTP $([int]$_.Exception.Response.StatusCode))" } else { Aviso "No responde en $url" } }
}

function Respaldar-Docker {
    Requisitos-Docker
    $destino = Join-Path $DIR ("respaldos\" + (Get-Date -Format 'yyyyMMdd-HHmmss'))
    New-Item -ItemType Directory -Force $destino | Out-Null
    Info 'Respaldando la base de datos…'
    Compose @('exec', '-T', 'db', 'sh', '-c', 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers --set-gtid-purged=OFF --databases database_clinicas 2>/dev/null | gzip > /tmp/base.sql.gz && gunzip -t /tmp/base.sql.gz')
    Compose @('cp', 'db:/tmp/base.sql.gz', (Join-Path $destino 'base.sql.gz'))
    Compose @('exec', '-T', 'db', 'rm', '-f', '/tmp/base.sql.gz')
    Info 'Respaldando los documentos PDF…'
    Compose @('exec', '-T', 'app', 'sh', '-c', 'cd "/var/www/html/Modulo Documentacion/uploads/documentos" && tar -czf /tmp/documentos.tar.gz .')
    Compose @('cp', 'app:/tmp/documentos.tar.gz', (Join-Path $destino 'documentos.tar.gz'))
    Compose @('exec', '-T', 'app', 'rm', '-f', '/tmp/documentos.tar.gz')
    [System.IO.File]::WriteAllLines((Join-Path $destino 'RESPALDO.txt'), @("tipo=$TIPO", "version=$($CONF['VERSION'])", "fecha=$(Get-Date -Format s)", 'modo=docker'))
    $sumas = foreach ($a in 'base.sql.gz', 'documentos.tar.gz', 'RESPALDO.txt') { "$((Get-FileHash -Algorithm SHA256 (Join-Path $destino $a)).Hash.ToLower())  $a" }
    [System.IO.File]::WriteAllLines((Join-Path $destino 'SHA256SUMS'), $sumas)
    Ok "Respaldo listo: $destino"
    return $destino
}

function Restaurar-Docker([string]$origen) {
    Requisitos-Docker
    if (-not ((Test-Path (Join-Path $origen 'base.sql.gz')) -and (Test-Path (Join-Path $origen 'documentos.tar.gz')))) { Falla "La carpeta $origen no contiene un respaldo de S.I.G.S.M." }
    Verificar-Sumas $origen $null
    if (-not (Select-String -Path (Join-Path $origen 'RESPALDO.txt') -Pattern "^tipo=$TIPO$" -Quiet)) { Falla "Ese respaldo no es de la instalación «$TIPO»: no se mezclan Demo e Institucional." }
    Aviso "Esto REEMPLAZA la base y los documentos actuales de S.I.G.S.M. ($TIPO) por el respaldo $origen."
    $r = Read-Host 'Antes se hará un respaldo automático del estado actual. Escriba RESTAURAR para continuar'
    if ($r -ne 'RESTAURAR') { Falla 'Cancelado. No se modificó nada.' }
    Respaldar-Docker | Out-Null
    Compose @('up', '-d', 'db'); Esperar-Salud 'db'; Compose @('stop', 'app')
    Compose @('cp', (Join-Path $origen 'base.sql.gz'), 'db:/tmp/base.sql.gz')
    Compose @('exec', '-T', 'db', 'sh', '-c', 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS database_clinicas" 2>/dev/null && gunzip -c /tmp/base.sql.gz | mysql -uroot -p"$MYSQL_ROOT_PASSWORD" 2>/dev/null && rm -f /tmp/base.sql.gz')
    Usuarios-BD
    Compose @('run', '--rm', '--no-deps', '-T', '-v', "$((Resolve-Path $origen).Path):/respaldo:ro", '--entrypoint', 'sh', 'app', '-c',
        'd="/var/www/html/Modulo Documentacion/uploads/documentos"; find "$d" -mindepth 1 -name "doc_*.pdf" -delete; tar -xzf /respaldo/documentos.tar.gz -C "$d"; chown -R www-data:www-data "$d"')
    Compose @('up', '-d'); Esperar-Salud 'app'
    Ok "Restauración completa desde $origen"
}

function Reconstruir-Docker {
    Requisitos-Docker
    if (-not (Test-Path $ENV_FILE)) { Falla 'No hay una instalación para reconstruir.' }
    Aviso "Se BORRARÁN la base de datos y los documentos de S.I.G.S.M. ($TIPO, proyecto $PROYECTO) en este equipo."
    $r = Read-Host "Escriba exactamente  RECONSTRUIR $PROYECTO  para continuar"
    if ($r -ne "RECONSTRUIR $PROYECTO") { Falla 'Cancelado. No se modificó nada.' }
    $resp = Respaldar-Docker
    if (-not (Test-Path (Join-Path $resp 'SHA256SUMS'))) { Falla 'No se pudo respaldar: no se borra nada.' }
    Compose @('down', '-v')
    Remove-Item -Force -ErrorAction SilentlyContinue $MARCA_DOCKER, (Join-Path $DIR 'CODIGO_INSTALACION.txt')
    Ok "Instalación eliminada (respaldo en $resp). Ejecute INICIAR_WINDOWS.bat para crear una nueva."
}
