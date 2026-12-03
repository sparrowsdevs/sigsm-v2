@echo off
rem S.I.G.S.M. - Respaldar
chcp 65001 >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0herramientas\lanzar.ps1" -Accion respaldar %*
echo.
pause
