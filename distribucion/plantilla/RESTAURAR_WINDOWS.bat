@echo off
rem S.I.G.S.M. - Restaurar un respaldo
chcp 65001 >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0herramientas\lanzar.ps1" -Accion restaurar %*
echo.
pause
