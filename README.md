# Sistema de Bodega con Facturación

Gestión de bodegas con punto de venta, inventario multisucursal y facturación electrónica SUNAT (Perú).

Laravel 13, Inertia 3, React 19, shadcn/ui y MySQL 8.4.

- **Ventas:** punto de venta con lector de códigos, presentaciones, precios por cantidad, fiados y devoluciones.
- **Inventario:** stock por sucursal, lotes con vencimiento, transferencias y conteos físicos.
- **Facturación electrónica:** boletas, facturas y notas de crédito por API, con envío individual o resumen diario.
- **Multiempresa:** cada sucursal emite con el RUC, el régimen y las series de su empresa.
- **Gestión:** caja, compras, clientes, proveedores, reportes, roles y permisos, y auditoría.

Documentación técnica:

- Plan de desarrollo: [docs/PLAN_MAESTRO.md](docs/PLAN_MAESTRO.md)
- Endpoints de la API: [docs/ANEXO_A_ENDPOINTS.md](docs/ANEXO_A_ENDPOINTS.md)

---

## Índice

1. [Requisitos](#1-requisitos)
2. [Instalación local](#2-instalación-local)
3. [Instalación en Windows con Laragon](#3-instalación-en-windows-con-laragon)
4. [Primeros pasos dentro del sistema](#4-primeros-pasos-dentro-del-sistema)
5. [Procesos en segundo plano](#5-procesos-en-segundo-plano)
6. [Instalación en producción](#6-instalación-en-producción)
7. [Copias de seguridad](#7-copias-de-seguridad)
8. [Pruebas](#8-pruebas)
9. [Comandos útiles](#9-comandos-útiles)
10. [Solución de problemas](#10-solución-de-problemas)

---

## 1. Requisitos

| Herramienta | Versión             | Notas                                                                                          |
| ----------- | ------------------- | ---------------------------------------------------------------------------------------------- |
| PHP         | 8.3 o superior      | Extensiones: `intl`, `mbstring`, `pdo_mysql`, `openssl`, `dom`, `xmlreader`, `zip`, `fileinfo` |
| Composer    | 2.x                 |                                                                                                |
| Node.js     | 22 o superior       | Incluye `npm`                                                                                  |
| MySQL       | 8.4                 | `mysqldump` y `mysql` deben estar en el `PATH` para las copias de seguridad                    |
| Git         | Cualquiera reciente |                                                                                                |

Para emitir comprobantes también se necesita:

- Una cuenta en la **API de facturación electrónica**, con su URL, API key y API secret. Si aún no hay cuenta, se puede abrir desde el propio sistema.
- **Opcional:** un token de [APIsPERU](https://dniruc.apisperu.com), para completar clientes y proveedores por DNI o RUC.

## 2. Instalación local

### 2.1 Clonar el repositorio

```bash
git clone https://github.com/yorchavez9/SISTEMA-DE-BODEGA-CON-FACTURACION.git
cd SISTEMA-DE-BODEGA-CON-FACTURACION
```

### 2.2 Crear las bases de datos

Crea una base para el sistema y otra para las pruebas automáticas:

```sql
CREATE DATABASE sistema_bodega CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE sistema_bodega_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 2.3 Configurar el entorno

```bash
cp .env.example .env
```

Revisa en `.env` los datos de MySQL. Los valores por defecto son usuario `root` sin contraseña:

```dotenv
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sistema_bodega
DB_USERNAME=root
DB_PASSWORD=
```

Las credenciales de la API de facturación y de APIsPERU **no van en `.env`**: se configuran desde el sistema y se guardan cifradas.

### 2.4 Instalar

```bash
composer setup
```

Este comando hace todo lo siguiente, en orden:

1. Instala las dependencias de PHP.
2. Crea `.env` si no existe y genera `APP_KEY`.
3. Crea las tablas y los roles y permisos.
4. Instala las dependencias de Node y compila el frontend.

> **Importante:** no pierdas ni cambies `APP_KEY` una vez instalado. Con ella se cifran las credenciales guardadas; si cambia, habrá que volver a ingresarlas.

### 2.5 Crear el administrador principal

La primera vez que se abre el sistema, sin ningún usuario, aparece **Bienvenido**: quien se registra ahí queda como administrador principal y el registro se cierra para siempre. Las demás cuentas las crea el administrador en **Administración → Usuarios**.

También se puede crear desde la consola:

```bash
php artisan seguridad:crear-admin
```

Solo para desarrollo, si prefieres saltarte el registro, hay usuarios de prueba (`APP_ENV=local`):

```bash
php artisan db:seed --class=UsuariosDePruebaSeeder
```

| Usuario              | Contraseña | Rol           |
| -------------------- | ---------- | ------------- |
| `admin@bodega.test`  | `password` | Administrador |
| `cajero@bodega.test` | `password` | Cajero        |

### 2.6 Datos de demostración (opcional)

Carga un catálogo de bodega para probar ventas: 51 productos con stock, lotes, presentaciones y precios por cantidad, además de clientes y proveedores.

```bash
php artisan db:seed --class=DemoSeeder
```

Se puede ejecutar varias veces: no duplica nada. En producción no se ejecuta.

### 2.7 Levantar el sistema

```bash
composer dev
```

Levanta, a la vez, el servidor web, la cola de trabajos, las tareas programadas y Vite (con recarga en caliente). Abre <http://localhost:8000> e inicia sesión.

Si solo vas a usar el sistema sin modificar el frontend, compila una vez con `npm run build`. Luego basta con `php artisan serve`, más los procesos de la [sección 5](#5-procesos-en-segundo-plano).

## 3. Instalación en Windows con Laragon

1. Instala [Laragon](https://laragon.org) con PHP 8.3, MySQL 8.4 y Node 22.
2. Clona el repositorio dentro de `C:\laragon\www\`.
3. Pulsa **Start All** en Laragon para iniciar MySQL.
4. Crea las bases `sistema_bodega` y `sistema_bodega_test`, desde HeidiSQL (botón **Database**) o con el SQL de la sección 2.2.
5. Abre la terminal de Laragon en la carpeta del proyecto y ejecuta los pasos 2.3 a 2.7.

Laragon ya trae `mysqldump` en el `PATH` de su terminal. Si usas otra terminal, agrega `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin` al `PATH` de Windows.

## 4. Primeros pasos dentro del sistema

Con el administrador, en este orden:

1. **Configuración → Empresa:** completa los datos de tu empresa (el sistema trabaja con una sola empresa y todas sus sucursales; `MULTIEMPRESA=true` en `.env` habilita varias).
    - Si ya tiene cuenta en la API de facturación, conéctala en la pestaña **Facturación electrónica**. Luego, en **Datos**, pulsa **Traer de la API** para cargar el RUC, la razón social, la dirección y el régimen.
    - Si no tiene cuenta, ábrela desde **Facturación electrónica → Abrir cuenta**, con el certificado digital y la clave SOL.
2. **Régimen y boletas** (pestaña de la empresa): confirma el régimen tributario, el IGV y si las boletas se envían una por una o en resumen diario.
3. **Series:** crea las series de cada sucursal, por ejemplo `F001` y `B001`, y pulsa **Enviar a la API**.
4. **Configuración → Sucursales:** registra tus locales.
5. **Configuración → Conexiones:** guarda el token de APIsPERU (opcional).
6. **Configuración → Apariencia:** nombre del sistema, logo del menú e ícono de la pestaña (opcional).
7. **Administración → Usuarios:** crea a los cajeros y asígnales sus sucursales.
8. **Caja → Abrir caja**, y a vender desde **Vender**.

La campana del header avisa lo que falte, por ejemplo una conexión sin verificar o los procesos detenidos.

## 5. Procesos en segundo plano

El envío de comprobantes a SUNAT, el resumen diario de boletas y las copias de seguridad corren en segundo plano. **Sin ellos los comprobantes quedan pendientes.**

`composer dev` ya los incluye. Si levantas el sistema de otra forma, deja corriendo estos dos procesos:

```bash
php artisan queue:work          # cola de trabajos
php artisan schedule:work       # tareas programadas (en desarrollo)
```

| Tarea programada                               | Frecuencia    |
| ---------------------------------------------- | ------------- |
| Envíos pendientes a SUNAT y resumen diario     | Cada minuto   |
| Señal de vida de la cola                       | Cada minuto   |
| Copia de seguridad                             | Diaria, 02:00 |
| Verificación del kardex contra las existencias | Diaria, 03:00 |
| Limpieza del historial de llamadas a la API    | Diaria, 03:30 |

Para saber si la cola está trabajando:

```bash
php artisan cola:estado
```

## 6. Instalación en producción

### 6.1 Entorno

En el servidor, ajusta `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tu-dominio.com
DB_PASSWORD=una-contraseña-segura
```

El servidor web (Nginx o Apache) debe apuntar a la carpeta **`public/`** y servir el sitio por **HTTPS**.

### 6.2 Instalar o actualizar

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan seguridad:sincronizar
php artisan optimize
```

En producción **no** ejecutes `db:seed` ni `DemoSeeder`. Apenas termines de instalar, abre el sistema y crea el administrador principal en la pantalla **Bienvenido**, antes de compartir la dirección. Desde la consola:

```bash
php artisan seguridad:crear-admin
```

### 6.3 Tareas programadas (cron)

Agrega esta línea al crontab del usuario que ejecuta la aplicación (`crontab -e`):

```cron
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

En Windows Server, crea una tarea en el **Programador de tareas** que ejecute `php artisan schedule:run` cada minuto en la carpeta del proyecto.

### 6.4 Cola de trabajos (Supervisor)

Ejemplo de `/etc/supervisor/conf.d/bodega-cola.conf`:

```ini
[program:bodega-cola]
command=php /ruta/al/proyecto/artisan queue:work --sleep=3 --max-time=3600
autostart=true
autorestart=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/ruta/al/proyecto/storage/logs/cola.log
stopwaitsecs=3600
```

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start bodega-cola
```

Después de cada actualización, reinicia la cola para que tome el código nuevo:

```bash
php artisan queue:restart
```

### 6.5 Revisión final

```bash
php artisan sistema:revisar
```

Revisa si el sistema está listo para operar: el servidor, los procesos en segundo plano y las copias, la facturación de cada empresa y los accesos. Indica qué falta corregir y qué conviene revisar.

## 7. Copias de seguridad

Se crean solas cada día a las 02:00 en `storage/app/respaldos` (se puede cambiar con `RESPALDO_RUTA` en `.env`). Cada copia es un `.zip` con la base de datos y los archivos privados (`storage/app/private`). Para crear una a mano:

```bash
php artisan respaldo:crear
```

Para restaurar una copia sin tocar los datos actuales, se restaura en una base y una carpeta nuevas, y luego se apunta `.env` a ellas:

```bash
php artisan respaldo:restaurar ruta/a/la-copia.zip sistema_bodega_restaurada ruta/carpeta-nueva
```

Guarda copias fuera del servidor con regularidad.

## 8. Pruebas

Las pruebas usan la base `sistema_bodega_test` y **borran su contenido** en cada ejecución.

```bash
php artisan test          # solo las pruebas
composer test             # formato, análisis estático y pruebas
composer ci:check         # todo lo anterior más lint y tipos del frontend
```

## 9. Comandos útiles

| Comando                                  | Para qué sirve                                                           |
| ---------------------------------------- | ------------------------------------------------------------------------ |
| `composer dev`                           | Levanta el servidor, la cola, las tareas programadas y Vite              |
| `npm run build`                          | Compila el frontend                                                      |
| `php artisan cola:estado`                | Indica si la cola está procesando trabajos                               |
| `php artisan facturacion:procesar`       | Continúa ahora los envíos pendientes a SUNAT                             |
| `php artisan inventario:verificar`       | Compara las existencias con el kardex y con sus lotes                    |
| `php artisan seguridad:crear-admin`      | Crea un administrador                                                    |
| `php artisan seguridad:sincronizar`      | Crea los roles base y los permisos nuevos; se ejecuta en cada despliegue |
| `php artisan sistema:revisar`            | Revisa si el sistema está listo para producción                          |
| `php artisan respaldo:crear`             | Crea una copia de seguridad                                              |
| `php artisan db:seed --class=DemoSeeder` | Carga datos de demostración (no en producción)                           |

## 10. Solución de problemas

| Síntoma                                                         | Solución                                                                                                                      |
| --------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `Unable to locate file in Vite manifest`                        | Ejecuta `npm run build`, o deja corriendo `composer dev`.                                                                     |
| La página carga sin estilos o con el diseño viejo               | Si existe el archivo `public/hot` y Vite no está corriendo, bórralo y ejecuta `npm run build`.                                |
| «Procesos en segundo plano detenidos»                           | La cola o el programador no están corriendo: revisa la [sección 5](#5-procesos-en-segundo-plano) y `php artisan cola:estado`. |
| Los comprobantes quedan «pendientes»                            | Revisa lo anterior y que la conexión de la empresa esté **verificada** en Configuración → Empresas.                           |
| `SQLSTATE[HY000] [1045] Access denied`                          | Revisa `DB_USERNAME` y `DB_PASSWORD` en `.env`, y luego ejecuta `php artisan config:clear`.                                   |
| Error 419 (página expirada) al enviar un formulario             | La sesión venció: recarga la página. Si persiste, revisa que `APP_URL` coincida con la dirección que usas.                    |
| Las credenciales guardadas dejaron de funcionar tras reinstalar | Cambió `APP_KEY`. Vuelve a ingresar las credenciales en Configuración → Empresas → Facturación electrónica.                   |
| La copia de seguridad falla                                     | `mysqldump` no está en el `PATH`: ver la [sección 1](#1-requisitos).                                                          |
