# S.I.G.S.M. — instalación NATIVA en Windows (sin Docker): PHP para Windows + MySQL 8 para Windows.
# Usa el servidor web integrado de PHP en 127.0.0.1: pensado para CAPACITACIÓN o EVALUACIÓN en un solo
# equipo. Para un uso institucional con varios usuarios use Docker Desktop o un servidor Linux.
# Requisitos (se instalan aparte, ver MANUAL_INSTALACION_NATIVA.pdf): PHP 8.1+ (x64, NTS) con pdo_mysql,
# mbstring, fileinfo y openssl habilitadas; MySQL Server 8.0.16+ en ejecución y su contraseña de root.
$Script:ENV_NATIVO = Join-Path $DIR 'nativo\sigsm.env'
$Script:PID_FILE = Join-Path $DIR 'nativo\servidor.pid'
$Script:NOMBRE_BD = "sigsm_$TIPO"

function Buscar-Programa([string]$nombre, [string[]]$patrones) {
    $c = Get-Command $nombre -ErrorAction SilentlyContinue
    if ($c) { return $c.Source }
    foreach ($p in $patrones) { $r = Get-ChildItem -Path $p -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1; if ($r) { return $r.FullName } }
    return $null
}

function Variables-Nativas {
    $h = @{}
    Get-Content $ENV_NATIVO | Where-Object { $_ -match '^[A-Z_]+=' } | ForEach-Object { $k, $v = $_ -split '=', 2; $h[$k] = $v }
    return $h
}

function Instalar-Nativo([string]$Php, [string]$Mysql, [switch]$Red) {
    if (Test-Path $MARCA_DOCKER) { Falla 'Esta carpeta ya se instaló con Docker. No se mezclan modalidades.' }
    if (Test-Path $MARCA_NATIVO) { Info 'Ya está instalado en modo nativo.'; Iniciar-Nativo; return }
    if (-not $Php) { $Php = Buscar-Programa 'php' @('C:\php*\php.exe', 'C:\Program Files\PHP*\php.exe', 'C:\tools\php*\php.exe') }
    if (-not $Mysql) { $Mysql = Buscar-Programa 'mysql' @('C:\Program Files\MySQL\MySQL Server 8*\bin\mysql.exe') }
    if (-not $Php -or -not (Test-Path $Php)) { Falla 'No se encontró php.exe. Indique la ruta: -Php C:\php\php.exe' }
    if (-not $Mysql -or -not (Test-Path $Mysql)) { Falla 'No se encontró mysql.exe (MySQL Server 8). Indique la ruta: -Mysql "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe"' }
    & $Php -r 'exit(version_compare(PHP_VERSION, "8.1.0", ">=") ? 0 : 1);'; if ($LASTEXITCODE -ne 0) { Falla 'Se necesita PHP 8.1 o superior.' }
    $mods = & $Php -m
    foreach ($e in 'pdo_mysql', 'mbstring', 'fileinfo', 'openssl') { if ($mods -notcontains $e) { Falla "Falta la extensión de PHP «$e»: habilítela en php.ini (extension=$e)." } }
    $verMysql = & $Mysql --version
    if ($verMysql -match 'MariaDB') { Falla 'Se encontró MariaDB: S.I.G.S.M. requiere MySQL 8.0.16 o superior.' }
    Ok "PHP: $Php · MySQL: $verMysql"

    $root = Read-Host 'Contraseña del usuario root de MySQL (no se guarda)' -AsSecureString
    $rootPlano = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($root))
    $cnf = Join-Path $env:TEMP ("sigsm-" + [guid]::NewGuid().ToString('N') + '.cnf')
    [System.IO.File]::WriteAllLines($cnf, @('[client]', 'user=root', "password=$rootPlano", 'host=127.0.0.1', 'default-character-set=utf8mb4'))
    Proteger-Archivo $cnf
    try {
        function SQL([string]$consulta) { & $Mysql "--defaults-extra-file=$cnf" -N -e $consulta; if ($LASTEXITCODE -ne 0) { Falla "Error de MySQL: $consulta" } }
        if ((SQL "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$NOMBRE_BD'") -ne '0') { Falla "Ya existe la base $NOMBRE_BD. No se sobrescribe." }
        $app = Aleatorio; $migra = Aleatorio; $token = Aleatorio
        $ip = '127.0.0.1'; if ($Red) { Aviso 'El servidor integrado de PHP solo se publica en 127.0.0.1 por seguridad: --Red no aplica en modo nativo de Windows.' }
        $entorno = if ($TIPO -eq 'demo') { 'prueba' } else { 'produccion' }
        [System.IO.File]::WriteAllLines($ENV_NATIVO, @("PHP=$Php", "SIGSM_DB_HOST=127.0.0.1", 'SIGSM_DB_PORT=3306', "SIGSM_DB_NAME=$NOMBRE_BD",
            "SIGSM_DB_USER=sigsm_${TIPO}_app", "SIGSM_DB_PASS=$app", "SIGSM_MIGRA_USER=sigsm_${TIPO}_migra", "SIGSM_MIGRA_PASS=$migra",
            "SIGSM_TOKEN=$token", "SIGSM_URL_BASE=http://${ip}:$PUERTO", "SIGSM_ENTORNO=$entorno"))
        Proteger-Archivo $ENV_NATIVO

        Info "Creando la base $NOMBRE_BD…"
        $tmpSql = Join-Path $env:TEMP ("sigsm-" + [guid]::NewGuid().ToString('N') + '.sql')
        if ($TIPO -eq 'demo') {
            # El volcado de la demo está comprimido: se descomprime con .NET
            $in = [System.IO.File]::OpenRead((Join-Path $DIR 'datos\base.sql.gz')); $gz = New-Object System.IO.Compression.GZipStream($in, [System.IO.Compression.CompressionMode]::Decompress)
            $out = [System.IO.File]::Create($tmpSql); $gz.CopyTo($out); $out.Close(); $gz.Close(); $in.Close()
        } else { Copy-Item (Join-Path $DIR 'aplicacion\database\query\sigsm-docker.sql') $tmpSql }
        $texto = [System.IO.File]::ReadAllText($tmpSql)
        $texto = [regex]::Replace($texto, '(?m)^(CREATE DATABASE( IF NOT EXISTS| /\*!32312 IF NOT EXISTS\*/)? |USE )`?database_clinicas`?', "`$1``$NOMBRE_BD``")
        [System.IO.File]::WriteAllText($tmpSql, $texto, (New-Object System.Text.UTF8Encoding($false)))
        cmd /c "`"$Mysql`" --defaults-extra-file=`"$cnf`" < `"$tmpSql`""
        if ($LASTEXITCODE -ne 0) { Falla 'No se pudo importar la base.' }
        Remove-Item $tmpSql -Force

        $grants = "CREATE USER IF NOT EXISTS 'sigsm_${TIPO}_migra'@'127.0.0.1' IDENTIFIED BY '$migra'; GRANT ALL PRIVILEGES ON ``$NOMBRE_BD``.* TO 'sigsm_${TIPO}_migra'@'127.0.0.1';" +
                  "CREATE USER IF NOT EXISTS 'sigsm_${TIPO}_app'@'127.0.0.1' IDENTIFIED BY '$app';"
        SQL $grants | Out-Null
        $vars = Variables-Nativas
        foreach ($k in $vars.Keys) { if ($k -like 'SIGSM_*') { [Environment]::SetEnvironmentVariable($k, $vars[$k], 'Process') } }
        $env:SIGSM_DB_HOST = '127.0.0.1'
        & $Php (Join-Path $DIR 'aplicacion\database\migrar.php') aplicar; if ($LASTEXITCODE -ne 0) { Falla 'Fallaron las migraciones.' }
        Permisos-App $Mysql $cnf
        if ($TIPO -eq 'demo') {
            $up = Join-Path $DIR 'aplicacion\Modulo Documentacion\uploads\documentos'
            & tar -xzf (Join-Path $DIR 'datos\documentos.tar.gz') -C $up; if ($LASTEXITCODE -ne 0) { Falla 'No se pudieron extraer los documentos de la demo (tar de Windows 10 1803 o superior).' }
            New-Item -ItemType Directory -Force (Join-Path $DIR 'aplicacion\database\datos-prueba') | Out-Null
            Copy-Item (Join-Path $DIR 'datos\usuarios-prueba.php') (Join-Path $DIR 'aplicacion\database\datos-prueba\usuarios-prueba.php') -Force
        } else {
            $salida = & $Php (Join-Path $DIR 'aplicacion\database\instalacion.php') preparar-institucional
            $codigo = ($salida | Where-Object { $_ -like 'CODIGO_INSTALACION=*' } | Select-Object -First 1)
            if (-not $codigo) { Falla "No se pudo preparar la base institucional: $salida" }
            $archivo = Join-Path $DIR 'CODIGO_INSTALACION.txt'
            [System.IO.File]::WriteAllLines($archivo, @('S.I.G.S.M. — Código de instalación (un solo uso)', '', "    $(($codigo -split '=', 2)[1])", '', 'Se pide en el asistente la primera vez que se abre el sistema.'))
            Proteger-Archivo $archivo
            Ok "Código de instalación en: $archivo"
        }
    } finally { Remove-Item $cnf -Force -ErrorAction SilentlyContinue }
    Set-Content -Path $MARCA_NATIVO -Value (Get-Date -Format 's')
    Iniciar-Nativo
}

# Permisos mínimos del usuario de la aplicación, tabla por tabla (equivalente a usuarios-bd.sh)
function Permisos-App([string]$Mysql, [string]$cnf) {
    $tablas = & $Mysql "--defaults-extra-file=$cnf" -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$NOMBRE_BD' AND table_type='BASE TABLE'"
    $u = "'sigsm_${TIPO}_app'@'127.0.0.1'"
    $sql = "REVOKE ALL PRIVILEGES, GRANT OPTION FROM $u;"
    foreach ($t in $tablas) {
        switch ($t) {
            'auditoria'      { $sql += "GRANT SELECT, INSERT ON ``$NOMBRE_BD``.``$t`` TO $u;" }
            'schema_version' { $sql += "GRANT SELECT ON ``$NOMBRE_BD``.``$t`` TO $u;" }
            'rol_permiso'    { $sql += "GRANT SELECT, INSERT, UPDATE, DELETE ON ``$NOMBRE_BD``.``$t`` TO $u;" }
            default          { $sql += "GRANT SELECT, INSERT, UPDATE ON ``$NOMBRE_BD``.``$t`` TO $u;" }
        }
    }
    & $Mysql "--defaults-extra-file=$cnf" -e $sql; if ($LASTEXITCODE -ne 0) { Falla 'No se pudieron asignar los permisos del usuario de la aplicación.' }
}

function Iniciar-Nativo {
    $vars = Variables-Nativas
    if ((Test-Path $PID_FILE) -and (Get-Process -Id ([int](Get-Content $PID_FILE)) -ErrorAction SilentlyContinue)) { Ok "Ya está funcionando en $($vars['SIGSM_URL_BASE'])"; Start-Process "$($vars['SIGSM_URL_BASE'])/index.php"; return }
    foreach ($k in $vars.Keys) { if ($k -like 'SIGSM_*') { [Environment]::SetEnvironmentVariable($k, $vars[$k], 'Process') } }
    $app = Join-Path $DIR 'aplicacion'
    $p = Start-Process -FilePath $vars['PHP'] -ArgumentList @('-d', 'upload_max_filesize=12M', '-d', 'post_max_size=14M', '-d', 'date.timezone=America/Montevideo', '-d', 'display_errors=0',
        '-S', "127.0.0.1:$PUERTO", '-t', "`"$app`"", "`"$(Join-Path $DIR 'nativo\router.php')`"") -WindowStyle Minimized -PassThru
    Set-Content -Path $PID_FILE -Value $p.Id
    Start-Sleep -Seconds 2
    Ok "S.I.G.S.M. ($TIPO, nativo) está funcionando en: $($vars['SIGSM_URL_BASE'])  (no cierre la ventana minimizada de PHP)"
    Start-Process "$($vars['SIGSM_URL_BASE'])/index.php"
}
function Detener-Nativo {
    if ((Test-Path $PID_FILE)) { Stop-Process -Id ([int](Get-Content $PID_FILE)) -ErrorAction SilentlyContinue; Remove-Item $PID_FILE -Force }
    Ok "S.I.G.S.M. ($TIPO, nativo) detenido. MySQL y los datos siguen intactos."
}
function Estado-Nativo {
    $vars = Variables-Nativas
    $vivo = (Test-Path $PID_FILE) -and (Get-Process -Id ([int](Get-Content $PID_FILE)) -ErrorAction SilentlyContinue)
    if ($vivo) { Ok "Modo nativo · funcionando en $($vars['SIGSM_URL_BASE'])" } else { Aviso 'Modo nativo · detenido (ejecute INICIAR_WINDOWS.bat)' }
}
