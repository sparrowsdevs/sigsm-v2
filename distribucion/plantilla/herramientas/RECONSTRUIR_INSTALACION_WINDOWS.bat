@echo off
rem S.I.G.S.M. - Reconstruir la instalación (borra datos, con respaldo previo)
chcp 65001 >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0lanzar.ps1" -Accion reconstruir %*
echo.
pause
