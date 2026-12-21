@echo off
rem Tareas programadas: latido de la cola, reintentos, resumen diario, copia de
rem las 02:00 y verificación de stock. Se programa "Al iniciar el sistema".
cd /d "%~dp0..\.."
:inicio
php artisan schedule:work
timeout /t 5 /nobreak >nul
goto inicio
