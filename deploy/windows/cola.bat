@echo off
rem Envía los comprobantes a la API. Se programa "Al iniciar el sistema" en el
rem Programador de tareas. Si el proceso termina, vuelve a empezar.
cd /d "%~dp0..\.."
:inicio
php artisan queue:work --sleep=3 --max-time=3600
timeout /t 5 /nobreak >nul
goto inicio
