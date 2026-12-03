# S.I.G.S.M. — punto de entrada de los .bat de Windows. Uso: lanzar.ps1 <iniciar|detener|estado|respaldar|restaurar|reconstruir|reiniciar-demo|instalar-nativo> [opciones]
param([Parameter(Mandatory = $true)][string]$Accion, [string]$Carpeta, [string]$Php, [string]$Mysql, [switch]$Red)
. (Join-Path $PSScriptRoot 'comun.ps1')
. (Join-Path $DIR 'nativo\nativo.ps1')
try {
    switch ($Accion) {
        'iniciar'         { if ((Modo) -eq 'nativo') { Iniciar-Nativo } else { Iniciar-Docker -Red:$Red } }
        'detener'         { if ((Modo) -eq 'nativo') { Detener-Nativo } else { Detener-Docker } }
        'estado'          { if ((Modo) -eq 'nativo') { Estado-Nativo } else { Estado-Docker } }
        'respaldar'       { if ((Modo) -eq 'nativo') { Falla 'En modo nativo de Windows el respaldo se hace con MySQL Workbench o mysqldump (ver MANUAL_RESPALDOS_Y_RESTAURACION.pdf).' } else { Respaldar-Docker | Out-Null } }
        'restaurar'       { if (-not $Carpeta) { $Carpeta = Read-Host 'Carpeta del respaldo (por ejemplo respaldos\20261203-101500)' }; if (-not [IO.Path]::IsPathRooted($Carpeta)) { $Carpeta = Join-Path $DIR $Carpeta }; Restaurar-Docker $Carpeta }
        'reiniciar-demo'  { if ($TIPO -ne 'demo') { Falla 'Solo para la Demo.' }; Restaurar-Docker (Join-Path $DIR 'datos') }
        'reconstruir'     { Reconstruir-Docker }
        'instalar-nativo' { Instalar-Nativo -Php $Php -Mysql $Mysql -Red:$Red }
        default           { Falla "Acción desconocida: $Accion" }
    }
} catch {
    Write-Host ''; Write-Host "No se completó la operación: $($_.Exception.Message)" -ForegroundColor Red; exit 1
}
