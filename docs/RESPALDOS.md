# Copias de seguridad

## Qué se guarda

`php artisan respaldo:crear` escribe un zip con:

- `base.sql`: toda la base de datos, tomada en un mismo instante y sin detener las ventas.
- `archivos/`: lo que hay en `storage/app/private` (XML, CDR, PDF y logo).

Se ejecuta sola a las 02:00 si las tareas programadas están activas. Cada copia se vuelve a leer completa antes de darla por buena, y las de más de 14 días se borran. En producción, la pantalla de Inicio avisa si la última tiene más de 30 horas.

**No incluye el archivo `.env`.** Guárdalo aparte: sin su `APP_KEY` no se pueden leer las credenciales de la API ni los códigos de verificación en dos pasos. Las credenciales se pueden volver a escribir en Configuración; lo demás se recupera completo.

## Configuración (`.env`)

| Variable | Uso |
|---|---|
| `RESPALDO_RUTA` | Carpeta de las copias. **Debe quedar fuera del servidor** (otro disco, carpeta sincronizada). Por defecto es `storage/app/respaldos`, que no protege si se pierde el equipo |
| `RESPALDO_CLAVE` | Cifra el zip con AES-256. Recomendado: la copia lleva datos de clientes. Si se pierde, las copias no se pueden abrir |
| `RESPALDO_DIAS` | Días que se conservan (14) |
| `RESPALDO_MYSQL` | Carpeta de `mysqldump` y `mysql`, solo si no se encuentran solos |

## Restaurar

El comando nunca escribe sobre datos existentes: pide una base vacía o nueva y una carpeta nueva.

```bash
php artisan respaldo:restaurar "D:/copias/respaldo-20261221-020000.zip" sistema_bodega_recuperada "D:/recuperado"
```

Para empezar a usar lo restaurado:

1. `php artisan down`, y detén el proceso de la cola.
2. Copia `D:/recuperado/archivos` a `storage/app/private`. Guarda antes la carpeta anterior con otro nombre.
3. En `.env`: `DB_DATABASE=sistema_bodega_recuperada`, con la `APP_KEY` original.
4. `php artisan config:clear`, `php artisan migrate --force` y `php artisan inventario:verificar`.
5. **Antes de reanudar la cola**, compara el último número de cada serie (Configuración, Comprobantes) con el último emitido en la API. Lo emitido después de la copia ya existe en SUNAT y no está en la base restaurada: si la numeración retrocede, el sistema usaría números ya ocupados. Los detecta y no los da por propios, pero esas ventas quedarían detenidas hasta corregirlo.
6. `php artisan up`, y vuelve a iniciar la cola.

Prueba una restauración cada pocos meses. Una copia que nunca se restauró no es una garantía.
