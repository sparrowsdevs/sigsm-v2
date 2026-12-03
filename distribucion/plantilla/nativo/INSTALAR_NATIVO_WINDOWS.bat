@echo off
rem S.I.G.S.M. - Instalación nativa (sin Docker)
chcp 65001 >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0..\herramientas\lanzar.ps1" -Accion instalar-nativo %*
echo.
pause
