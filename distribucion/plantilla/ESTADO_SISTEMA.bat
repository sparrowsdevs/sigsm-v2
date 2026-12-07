@echo off
rem S.I.G.S.M. - Estado del sistema
chcp 65001 >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0herramientas\lanzar.ps1" -Accion estado %*
echo.
pause
