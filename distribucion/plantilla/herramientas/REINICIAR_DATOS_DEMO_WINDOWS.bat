@echo off
rem S.I.G.S.M. - Volver los datos de la Demo al estado original
chcp 65001 >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0lanzar.ps1" -Accion reiniciar-demo %*
echo.
pause
