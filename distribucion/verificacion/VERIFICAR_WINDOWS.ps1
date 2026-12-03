# Verifica que ningún archivo de la distribución esté dañado o alterado (SHA-256).
$raiz = Split-Path -Parent $PSScriptRoot
$lineas = Get-Content (Join-Path $PSScriptRoot 'SHA256SUMS.txt')
$malos = 0; $i = 0
foreach ($l in $lineas) {
    if ($l -notmatch '^([0-9a-f]{64})\s+\*?\./(.+)$') { continue }
    $i++; $ruta = Join-Path $raiz ($Matches[2] -replace '/', '\')
    if (-not (Test-Path -LiteralPath $ruta)) { Write-Host "FALTA: $($Matches[2])" -ForegroundColor Red; $malos++; continue }
    if ((Get-FileHash -Algorithm SHA256 -LiteralPath $ruta).Hash.ToLower() -ne $Matches[1]) { Write-Host "DIFERENTE: $($Matches[2])" -ForegroundColor Red; $malos++ }
    if ($i % 200 -eq 0) { Write-Host "  $i archivos…" }
}
if ($malos -eq 0) { Write-Host "✔ Los $i archivos coinciden con sus sumas SHA-256." -ForegroundColor Green } else { Write-Host "✘ $malos archivo(s) dañados o modificados. No instale desde esta copia." -ForegroundColor Red; exit 1 }
