# Puesta en producción

El sistema necesita **tres cosas encendidas** todo el tiempo:

| Qué | Para qué | Si se detiene |
|---|---|---|
| Servidor web con PHP | Las pantallas | Nadie puede vender |
| Cola (`queue:work`) | Enviar comprobantes a la API | Se sigue vendiendo; los comprobantes esperan y salen al volver |
| Tareas programadas (`schedule`) | Reintentos, resumen diario de boletas, copia de las 02:00, verificación del stock | Igual que la cola, más: no hay copias |

`php artisan sistema:revisar` comprueba todo lo de esta guía. Ejecútalo al terminar de instalar y después de cada actualización.

## Elegir dónde instalar

| | Servidor en internet (VPS) | Computadora de la bodega |
|---|---|---|
| Acceso | Desde cualquier lugar | Solo desde la red de la bodega |
| Varias sucursales | Sí | Solo si todas están en la misma red |
| Sin internet | No se puede vender | Se vende; los comprobantes salen al volver la conexión |
| Si se apaga o se malogra | Lo cubre el proveedor | Se detiene todo; hace falta un UPS y copias fuera del equipo |
| HTTPS | Obligatorio | Opcional dentro de la red |
| Costo | Mensual | El equipo |

Con más de una sucursal en lugares distintos, el servidor en internet es lo práctico.

## Requisitos

- PHP 8.3 con: `intl`, `mbstring`, `pdo_mysql`, `zip`, `xmlreader`, `dom`, `curl`, `openssl`, `fileinfo`. `composer check-platform-reqs` dice si falta alguna.
- MySQL 8.0 o superior, con un usuario propio dueño de la base (no `root`).
- Composer 2. Node 20 o superior solo para compilar las pantallas.
- `mysqldump` y `mysql` disponibles, para las copias.

## Instalación (común)

```bash
git clone <repositorio> bodega && cd bodega
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

Edita `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
MULTIEMPRESA=false                    # una empresa con varias sucursales
APP_URL=https://bodega.ejemplo.pe     # o http://192.168.1.10 en la red de la bodega
LOG_LEVEL=warning
DB_DATABASE=sistema_bodega
DB_USERNAME=bodega                    # un usuario propio, no root
DB_PASSWORD=<contraseña larga>
SESSION_SECURE_COOKIE=true            # solo con HTTPS
SESSION_ENCRYPT=true                  # la sesión se guarda cifrada en la base
TRUSTED_PROXIES=                      # solo si hay un proxy delante (IP del proxy); vacío si no
INERTIA_SSR_ENABLED=false
RESPALDO_RUTA=/ruta/fuera/del/equipo  # disco externo o carpeta sincronizada
RESPALDO_CLAVE=<clave larga>
# Correo para enviar comprobantes a los clientes (opcional).
MAIL_MAILER=smtp
MAIL_HOST=smtp.tu-proveedor.com
MAIL_PORT=587
MAIL_USERNAME=<usuario>
MAIL_PASSWORD=<contraseña de aplicación>
MAIL_FROM_ADDRESS=comprobantes@tu-dominio.pe
MAIL_FROM_NAME="Tu bodega"
```

**Enviar el comprobante al cliente.** El enlace que va por WhatsApp abre el PDF
solo si el sistema está en internet: usa la dirección de `APP_URL` (con HTTPS) y
vence a los 90 días. Con el sistema solo en la red de la bodega, el cliente no
podrá abrirlo; el correo sí funciona, porque lleva el PDF y el XML adjuntos. Sin
`MAIL_*` configurado, el sistema no ofrece el correo. El correo sale por la cola:
si falla, se ve en `php artisan queue:failed`.

Guarda una copia de `.env` fuera del equipo: sin su `APP_KEY` no se leen las credenciales de la API ni la verificación en dos pasos. Guarda aparte también `RESPALDO_CLAVE`: sin ella no se abren las copias.

```bash
php artisan migrate --force
php artisan seguridad:sincronizar
php artisan optimize
```

Al abrir el sistema por primera vez, sin ningún usuario, aparece **Bienvenido**:
quien se registra ahí queda como administrador principal y el registro se
cierra para siempre. Hazlo apenas termines de instalar, antes de compartir la
dirección. (Desde la consola, `php artisan seguridad:crear-admin` hace lo mismo.)

Las carpetas `storage` y `bootstrap/cache` deben poder escribirse por el usuario del servidor web.

## Opción A: servidor Linux

Los archivos están en `deploy/linux`. Cambia en ellos el dominio y la ruta `/var/www/bodega`.

1. **Servidor web:** copia `nginx-bodega.conf` a `/etc/nginx/sites-available/bodega`, enlázalo en `sites-enabled` y recarga nginx.
2. **HTTPS:** `certbot --nginx -d bodega.ejemplo.pe`. Certbot renueva el certificado solo.
3. **Cola:** copia `supervisor-bodega.conf` a `/etc/supervisor/conf.d/` y ejecuta `supervisorctl reread && supervisorctl update`.
4. **Tareas programadas:** `crontab -u www-data -e` y pega la línea de `deploy/linux/cron`.
5. En `php.ini` de FPM: `upload_max_filesize = 10M` y `post_max_size = 10M`.

Para actualizar: `bash deploy/linux/actualizar.sh`. Pone el sistema en mantenimiento, instala, migra y reinicia la cola.

## Opción B: computadora de la bodega (Windows)

1. Instala Laragon (incluye PHP, MySQL y Apache) y copia el sistema en `C:\laragon\www\bodega`.
2. Configura Laragon para iniciar con Windows y arrancar Apache y MySQL.
3. En el Programador de tareas crea dos tareas, una para `deploy\windows\cola.bat` y otra para `deploy\windows\tareas.bat`:
   - Desencadenador: *Al iniciar el sistema*.
   - *Ejecutar tanto si el usuario inició sesión como si no*.
   - Quita *Detener la tarea si se ejecuta durante más de*.
4. Dale a la computadora una IP fija en el router. Las demás cajas entran con `http://<esa IP>`.
5. En las opciones de energía, que **no se suspenda**. Conéctala a un UPS.
6. `RESPALDO_RUTA` debe apuntar a un disco externo o a una carpeta que se sincronice con la nube.

## El día de salida

Primero en beta, después en producción. Todo se configura en
**Configuración › Empresa** (en una instalación nueva, primero se registra la
empresa; después ese menú lleva directo a ella):

1. **Pestaña «Datos»:** RUC, razón social, dirección y ubigeo. **«Régimen y
   boletas»:** régimen, IGV y si las boletas salen una por una o por resumen
   diario. Confírmalos con tu contador.
2. **Pestaña «Facturación electrónica»:** API key y secret, entorno «Pruebas
   (beta)», y *Probar conexión* hasta que diga «Verificada».
3. **Pestaña «Series»:** *Traer de la API* trae las series que ya tienes, con
   su último número. Si falta alguna (también la de notas de crédito de
   boletas, que empieza con B), créala ahí.
4. **Configuración › Conexiones** (opcional): el token de APIsPERU, para
   completar los datos de un cliente con su DNI o RUC.
5. **Pruebas en beta:** sigue `docs/PRUEBAS_BETA.md` de principio a fin y no
   sigas mientras algo no coincida.
6. **Pasar a producción:** en «Facturación electrónica», las credenciales de
   **producción**, entorno «Producción» y la casilla «Quiero emitir
   comprobantes reales». Prueba la conexión. En «Series», *Traer de la API*
   otra vez: cada entorno tiene sus series. Si antes emitías desde otro
   sistema, la serie debe continuar desde el **último número que ya
   emitiste**, sin repetir.
7. **Datos iniciales:** productos, stock y deudas desde Excel (Productos y
   Clientes, *Cargar desde Excel*). Empieza con 5 o 10 filas.
8. **Seguridad:** verificación en dos pasos de los administradores (perfil,
   Seguridad). Nunca ejecutes `UsuariosDePruebaSeeder` en producción; si
   alguna cuenta de prueba quedó, desactívala, y que nadie use una
   contraseña conocida como «password». **Correo:** `MAIL_*` con un remitente
   de la bodega, o no salen los comprobantes ni la recuperación de contraseña.
9. `php artisan sistema:revisar` sin nada por corregir: también avisa de
   cuentas de prueba, contraseñas conocidas y correo sin configurar.
10. Prueba la impresora de tickets (58 u 80 mm, en Configuración › Tickets) y
    el lector de códigos en cada caja.
11. Abre caja, vende, emite la primera boleta real, comprueba en Comprobantes
    que fue aceptada y cierra la caja.

## Vigilancia

- `https://<dirección>/up` responde 200 mientras la aplicación funcione. Sirve para un monitor externo gratuito que avise por correo.
- La pantalla de Inicio avisa si la cola está detenida o, en producción, si no hay una copia reciente.
- `php artisan cola:estado` y `php artisan inventario:verificar` se pueden ejecutar a mano.
- Errores: `storage/logs/laravel.log`. Cuando algo falla, la pantalla de error muestra un código de referencia: búscalo en ese archivo.
- Copias: ver `docs/RESPALDOS.md`. Restaura una de prueba cada pocos meses.

## Impresión directa del ticket (computadora de la caja)

El navegador siempre muestra su ventana de impresión, salvo que se abra con
`--kiosk-printing`: entonces imprime en la impresora predeterminada sin
preguntar. No se instala nada. Los pasos, con la ubicación lista para copiar,
están en **Configuración → Tickets → Imprimir sin preguntar**:

1. Impresora térmica como predeterminada en Windows.
2. Acceso directo con `"…\chrome.exe" --kiosk-printing --app=https://tu-dominio/vender`
   (o `msedge.exe`).
3. Cerrar el navegador antes de abrirlo desde el acceso directo; si ya está
   abierto, la opción no se toma.
4. Activar «Imprimir al terminar cada venta».

El cajón de dinero se abre desde el controlador de la impresora (opción
«Cash drawer» o «Cajón» del fabricante).
