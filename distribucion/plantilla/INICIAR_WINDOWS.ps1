# S.I.G.S.M. - iniciar desde PowerShell (equivale a INICIAR_WINDOWS.bat). Opcion: -Red
param([switch]$Red)
& (Join-Path $PSScriptRoot "herramientas\lanzar.ps1") -Accion iniciar -Red:$Red
