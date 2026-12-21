# Sistema Bodega

Gestión de bodegas con punto de venta y facturación electrónica SUNAT.
Laravel 13, Inertia 3, React 19, shadcn/ui y MySQL 8.4.

- Plan de desarrollo: [docs/PLAN_MAESTRO.md](docs/PLAN_MAESTRO.md)
- Endpoints de la API: [docs/ANEXO_A_ENDPOINTS.md](docs/ANEXO_A_ENDPOINTS.md)

## Instalación

Requiere PHP 8.3, Composer, Node 22 y MySQL 8.4 en marcha.

1. Crear las bases `sistema_bodega` y `sistema_bodega_test`.
2. Ejecutar `composer setup`.
3. Ajustar los datos de conexión en `.env` si MySQL no usa `root` sin contraseña.

## Uso diario

| Comando                   | Para qué sirve                                              |
| ------------------------- | ----------------------------------------------------------- |
| `composer dev`            | Levanta el servidor, la cola, las tareas programadas y Vite |
| `php artisan cola:estado` | Indica si la cola está procesando trabajos                  |
| `composer ci:check`       | Formato, tipos, análisis estático y pruebas                 |

Las pruebas usan `sistema_bodega_test` y borran su contenido.
