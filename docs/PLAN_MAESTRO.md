# Plan maestro: sistema de gestión para bodega con facturación electrónica SUNAT

Versión 2, 2026-12-21: incorpora las decisiones del propietario. Alcance: análisis y diseño, sin código.
Fuente del contrato: la colección Postman "API FACTURACION SUNAT PERU" de la raíz del proyecto. No se llamó a la API.

**Convenciones**
- **[API]**: consta en la colección.
- **[Verificar]**: la colección no lo aclara; se prueba en beta antes de programar sobre ello.
- **[Contador]**: regla tributaria que debe confirmar el contador del negocio.

---

## 1. Resumen ejecutivo

Se construirá un monolito Laravel + Inertia + React para operar una bodega: POS, inventario, compras, caja, fiados y reportes. La emisión electrónica se delega a la API existente, que firma, envía a SUNAT y genera PDF, XML y CDR.

**Conclusiones principales**

1. **La API cubre lo fiscal que necesita una bodega:** facturas, boletas, notas, resumen diario, bajas y descargas. La consulta de DNI y RUC usará otro servicio, APIsPERU (sección 10.8).
2. **No cubre la operación:** no hay endpoints de stock, compras de mercadería, caja, usuarios ni utilidades. Todo eso es interno.
3. **El contrato está incompleto.** De 352 peticiones solo una guarda respuesta de ejemplo. No se conocen los campos dentro de `datos`, los códigos HTTP ni la forma exacta de los errores. Hace falta una verificación en beta antes de la Fase 9.
4. **El envío es asíncrono.** Que la API acepte la petición no significa que SUNAT aceptó el comprobante. Venta y comprobante tendrán estados separados.
5. **El mayor riesgo es duplicar comprobantes tras un timeout.** Se mitiga reservando el correlativo en nuestra base y consultando antes de reintentar.
6. **La venta no depende de la API.** Se confirma localmente y el comprobante se emite en segundo plano. Si el sistema se aloja en internet, el POS sí necesita conexión con el servidor.

**Decisiones del propietario**

| Tema | Decisión | Dónde se detalla |
|---|---|---|
| Régimen tributario | Lo elige el usuario en un select de Configuración | 13.5 |
| IGV | Lo elige el usuario en un select de Configuración | 13.5 |
| Envío de boletas | Individual o resumen diario. Valor global en Configuración, modificable en el POS y en Ventas | 11.6 |
| Sucursales | Multisucursal desde el inicio | 5.3 |
| Stock | Se vende hasta llegar a 0; sin stock se bloquea para todos los roles. El mínimo solo alerta | 13.6 |
| Consulta de DNI y RUC | API de APIsPERU, con token configurable desde el sistema | 10.8 |

---

## 2. Análisis de la colección Postman

### 2.1 Datos generales

| Aspecto | Hallazgo |
|---|---|
| Tamaño | 352 peticiones, 229 endpoints únicos, 26 áreas numeradas |
| URL base | Variable `base_url`: `https://sunat.kodevo.es/api/v1` (producción) o `http://api-pro.test/api/v1` (local) |
| Entorno SUNAT | Campo `entorno` de la empresa: `beta` o `production` |
| Autenticación | Headers `X-Api-Key` y `X-Api-Secret`, por empresa |
| Otros headers | `Accept: application/json`; `Content-Type: application/json` si hay cuerpo JSON |
| Subida de archivos | `multipart/form-data` en registro, certificado y logo |
| Sin credenciales, según su descripción | `/registro`, `/planes`, `/credenciales/recuperar`, `/credenciales/recuperar/verificar`, `(base_api)/health` |

El `api_secret` se entrega al registrar la empresa y, según la colección, no se puede recuperar: si se pierde, hay que generar uno nuevo.

### 2.2 Formato de respuesta

```json
{
  "estado": "exito | error",
  "mensaje": "texto",
  "datos": {},
  "meta": {},
  "errores": {}
}
```

`meta` aparece en listados paginados y `errores` en fallos de validación. La única respuesta guardada es la de `POST /facturas/enviar-pendientes` (HTTP 200, `datos.enviadas`).

### 2.3 Estados de un comprobante

`pendiente` → `enviado` → `aceptado` o `rechazado`

- Crear con `enviar_automatico: false` deja el documento en `pendiente`.
- `POST /{recurso}/{id}/enviar` encola el envío y pasa a `enviado`.
- `PUT` solo funciona si no está aceptado, y **reenvía automáticamente** a SUNAT.
- Un aceptado se corrige con nota de crédito o baja, nunca con edición.

### 2.4 Campos para emitir

La colección no declara qué campos son obligatorios. Se infiere de su frecuencia: "constante" significa que aparece en todos los ejemplos de creación.

**Factura, `POST /facturas` (23 ejemplos) y boleta, `POST /boletas` (8 ejemplos)**

| Campo | Factura | Boleta | Notas |
|---|---|---|---|
| `serie` | Constante | Constante | F001, B001 |
| `correlativo` | 1 ejemplo, y en `/masivo` | No aparece | Si se omite, se entiende que lo asigna la API **[Verificar]** |
| `fecha_emision` | Constante | Constante | AAAA-MM-DD |
| `cliente.tipo_doc`, `num_doc`, `razon_social` | Constante | Constante | Catálogo 06 |
| `cliente.direccion` | Ocasional | Ocasional | |
| `items[]` | Constante | Constante | |
| `tipo_operacion` | Constante | Ocasional | 0101 venta interna; 0113 automático en NRUS |
| `tipo_moneda` | Constante | Ocasional | PEN |
| `forma_pago` | Ocasional | Ocasional | `Contado` o `Credito` |
| `cuotas[].monto`, `fecha_pago` | Con crédito | No aparece | La suma debe cuadrar con el total |
| `fecha_vencimiento` | Con crédito | No aparece | |
| `descuentos_globales[]` | Ocasional | No aparece | `cod_tipo` 02 afecta la base; 03 no |
| `enviar_automatico` | Ocasional | Ocasional | Se enviará siempre explícito |
| `solo_registro` | No aparece | Ocasional | Reserva la boleta para el resumen diario |

**Ítems**

| Campo | Uso |
|---|---|
| `descripcion`, `unidad`, `cantidad`, `precio_unitario`, `tip_afe_igv` | Constantes. En gravados, los ejemplos usan `precio_unitario` **con IGV incluido** |
| `codigo` | Constante en facturas y boletas, casi ausente en notas |
| `cod_producto_sunat` | Opcional, catálogo 25 |
| `mto_valor_unitario` | Valor sin IGV; usado en gratuitos y bolsas |
| `porcentaje_igv` | Usado en gratuitos e IVAP |
| `descuentos[]` | Descuento por línea, `cod_tipo` 00 |
| `factor_icbper` | Impuesto a bolsas plásticas |
| `porcentaje_isc`, `tip_sis_isc` | ISC |

Los ejemplos nunca envían subtotal, IGV ni total: los calcula la API.

**Notas de crédito y débito.** Constantes: `serie`, `fecha_emision`, `doc_afectado_tipo`, `doc_afectado_serie`, `doc_afectado_correlativo`, `cod_motivo`, `des_motivo`, `cliente`, `items`.

- Motivos NC: 01 anulación, 02 error de RUC, 03 corrección de descripción, 04 descuento global, 05 descuento por ítem, 06 devolución total, 07 devolución parcial, 08 bonificación, 09 ajuste, 10 otros.
- Motivos ND: 01 intereses, 02 aumento de valor, 03 penalidades.
- Series vistas: FC01 y FD01 para facturas; BC01 y BD01 para boletas.

### 2.5 Reglas de negocio declaradas

- Nuevo RUS emite solo boletas: ni facturas ni notas.
- Consumidor final sin DNI: `tipo_doc` 0, `num_doc` 99999999, para boletas menores a S/ 700.
- Las boletas aceptadas se anulan por **resumen diario** con `anular[]`, que usa el ID de la API.
- Facturas y notas se anulan por **comunicación de baja**, que usa tipo, serie y correlativo.
- Plazo de baja y de resumen: 7 días desde la emisión.
- `POST /facturas/masivo` admite hasta 100 facturas y responde `creadas` y `errores` por índice.
- `DELETE /boletas/{id}` solo procede si no fue aceptada. No hay equivalente para facturas.
- El plan de suscripción tiene un cupo mensual, consultable en `/suscripcion/uso`.

### 2.6 Información faltante

| # | Vacío | Consecuencia | Tratamiento |
|---|---|---|---|
| L1 | Campos de `datos` al crear y consultar | No se puede mapear ID, estado ni mensaje SUNAT | Capturar respuestas reales en beta |
| L2 | Códigos HTTP y estructura de `errores` | No se distingue un error corregible de uno transitorio | Provocar errores en beta |
| L3 | Idempotencia: se menciona, sin header ni reglas | Riesgo de duplicados | Correlativo local y consulta previa |
| L4 | Conducta ante un correlativo repetido | Igual que L3 | Prueba específica |
| L5 | `webhook_url` sin payload, eventos ni firma | No se puede validar el origen | Usar consulta periódica |
| L6 | Límites de peticiones y tiempos de respuesta | Riesgo de bloqueo | Medir y limitar la cola |
| L7 | Si el PDF existe antes de la aceptación | Afecta el ticket en mostrador | Prueba específica |
| L8 | Contingencia: el ejemplo solo usa `enviar_automatico: false` | No hay un modo offline demostrado | No prometerlo |
| L9 | Boleta al crédito: sin ejemplo | Afecta los fiados | Probar; si no se admite, decidir el tratamiento con el contador |
| L10 | Base del descuento: con o sin IGV | Descuadre de totales | Comparar con PDF y XML |
| L11 | Estado final de un documento anulado | Afecta la bandeja de comprobantes | Capturar en beta |
| L12 | Cómo se asocia un comprobante a su sucursal: ningún ejemplo de emisión envía `sucursal_id`, aunque sí se filtra por él y las series lo tienen | Dirección y local del emisor en el comprobante | Probar si se deduce de la serie |
| L13 | Cómo retirar `igv_rate_override` para volver a la tasa del régimen | Cambio de IGV irreversible | Probar en beta |

### 2.7 Inconsistencias detectadas

- El régimen NRUS se escribe `rus` en la carpeta 02 y `nrus` en una nota de boletas. Usar `rus`.
- El PDF se pide con `formato=a4` y también con `format=ticket-80`. Probar cuál tiene efecto.
- La paginación usa `por_pagina`, pero retenciones y percepciones usan `per_page`.
- Los planes aparecen como free/basic/premium/business y como free/pro/business. Leerlos de `/planes`.
- "Las series no se eliminan", pero existe `DELETE /series/{id}`. Solo se desactivarán.
- El ejemplo de sucursal principal usa `cod_local` 0002, aunque la nota exige 0000.
- El ejemplo de ICBPER usa factor 0.20. La tasa general desde 2023 es S/ 0.50 por bolsa **[Contador]**. Será configurable.
- Un ejemplo de NC por devolución parcial usa motivo 06; según el catálogo corresponde 07.
- El ejemplo de crédito tiene una cuota posterior a `fecha_vencimiento`.
- Las descripciones de `GET /empresa/credenciales` y de su regeneración corresponden a otro endpoint.
- El cuerpo de `PUT /empresa` incluye un comentario `//`: no es JSON válido.

---

## 3. Inventario de endpoints y funcionalidades SUNAT

El listado de los 229 endpoints está en [ANEXO_A_ENDPOINTS.md](ANEXO_A_ENDPOINTS.md). Este es el mapa de lo solicitado:

| # | Funcionalidad | Endpoints | ¿Disponible? |
|---|---|---|---|
| 1 | Empresa | `POST /registro`, `GET/PUT /empresa`, `POST /empresa/logo`, `POST /empresa/certificado`, `/sucursales`, `/series` | Sí |
| 2 | Facturas | `POST/GET /facturas`, `GET/PUT /facturas/{id}`, `POST /facturas/masivo` | Sí |
| 3 | Boletas | `POST/GET /boletas`, `GET/PUT/DELETE /boletas/{id}` | Sí |
| 4 | Notas de crédito | `POST/GET /notas-credito`, `GET/PUT /notas-credito/{id}` | Sí |
| 5 | Notas de débito | `POST/GET /notas-debito`, `GET/PUT /notas-debito/{id}` | Sí |
| 6 | PDF | `GET /{recurso}/{id}/pdf`; formatos vistos: a4, a5, ticket-80, ticket-58 | Sí |
| 7 | XML | `GET /{recurso}/{id}/xml` | Sí |
| 8 | CDR | `GET /{recurso}/{id}/cdr`, `POST /consultar-cdr` | Sí |
| 9 | Envío a SUNAT | `POST /{recurso}/{id}/enviar`, `/reenviar` en facturas, boletas, notas y liquidaciones, `POST /facturas/enviar-pendientes` | Sí |
| 10 | Resumen diario | `POST/GET /resumenes`, `GET /resumenes/{id}/estado` | Sí |
| 11 | Comunicación de baja | `POST/GET /anulaciones`, `GET /anulaciones/{id}/estado` | Sí |
| 12 | Estado | `GET /{recurso}/{id}`, `GET /consultar-cpe`, `GET /sunat/estado` | Sí |
| 13 | Documento de identidad | `GET /buscar-documento?tipo=&numero=` | Sí, pero no se usará: se eligió APIsPERU |
| 14 | Exportación | `GET /comprobantes/exportar-zip`, `GET /reportes/registro-ventas` | Sí |
| 15 | Otros documentos | Guías, retenciones, percepciones, reversiones, liquidaciones de compra | Sí, fuera del MVP |
| 16 | SIRE | Registro de compras (RCE). No hay endpoints para el de ventas | Parcial |
| 17 | Documentos internos | `/cotizaciones`, `/notas-venta` | Sí, no se usarán |

**Bloqueados en nuestro cliente HTTP:** `DELETE /empresa` (irreversible), `/bridge/*` y `/debug/*` (internos) y los alias `(base_api)/sunat/*`, que duplican rutas de `/v1`.

---

## 4. Matriz de endpoints y módulos

| Módulo | Endpoints | Dependencia de la API | Fase |
|---|---|---|---|
| Configuración | `/empresa` (incluye `tax_regime` e `igv_rate_override`), `/empresa/logo`, `/empresa/certificado`, `/sucursales`, `/series`, `/suscripcion/uso` | Media | 3 y 9 |
| Clientes y proveedores | Ninguno de esta API; usa APIsPERU `/dni/{numero}` y `/ruc/{numero}` | Nula: permite carga manual | 5 |
| Compras | `/consultar-cpe` para validar la factura del proveedor | Opcional | Posterior |
| POS | Ninguno directo; encola la emisión | Nula al vender | 7 |
| Comprobantes | `/facturas`, `/boletas` y sus `/pdf`, `/xml`, `/cdr`, `/enviar` | **Total** | 9 |
| Devoluciones y anulaciones | `/notas-credito`, `/anulaciones`, `/resumenes` | **Total** en lo fiscal | 9 |
| Productos | `/catalogos/producto-sunat` | Opcional | Posterior |
| Reporte para el contador | `/reportes/registro-ventas`, `/comprobantes/exportar-zip` | Total | Posterior |
| Dashboard y reportes | Ninguno | Nula | 10 |
| Inventario, caja, usuarios | Ninguno | Nula | 2, 4, 8 |

**No se usarán:**
- `/panel/*`: no conoce los costos, la caja ni las ventas internas.
- `/clientes` y `/{recurso}/{id}/pagos`: duplicarían datos cuya fuente es nuestra base.
- `/notas-venta` y `/cotizaciones`: son documentos internos que resolvemos localmente.

---

## 5. Análisis funcional de la bodega

### 5.1 Particularidades que condicionan el diseño

| Realidad | Respuesta del sistema |
|---|---|
| Ventas pequeñas y muy frecuentes | POS por teclado y lector, sin recargas |
| Compra por caja, venta por unidad | Presentaciones con factor de conversión |
| Venta a granel | Cantidades con 3 decimales; venta por importe ("S/ 2 de azúcar") |
| Fiado | Crédito por cliente con límite, abonos y estado de cuenta |
| Yape y Plin | Métodos de pago con referencia; pago mixto |
| Vencimientos | Lotes opcionales por producto |
| Productos sin código de barras | Código interno y accesos rápidos |
| Falta de monedas de 1 y 5 céntimos | Redondeo del efectivo, separado del total del comprobante |
| Internet inestable | Emisión diferida |

### 5.2 Roles

| Operación | Administrador | Cajero | Vendedor |
|---|---|---|---|
| Vender y cobrar | Sí | Sí | Solo prepara; cobra el cajero |
| Descuento | Sí | Hasta un tope | No |
| Abrir y cerrar caja | Sí | La propia | No |
| Anular o devolver | Sí | Con autorización | No |
| Ver costos y utilidad | Sí | No | No |
| Compras y ajustes de stock | Sí | No | No |
| Configuración, credenciales y usuarios | Sí | No | No |

Son valores iniciales: los permisos se editan por rol. El vendedor deja la venta en espera y el cajero la recupera y la cobra.

### 5.3 Operación multisucursal

- **Una empresa, un RUC, varias sucursales.** Catálogo, precios, clientes y proveedores se comparten. Una sucursal puede tener precios propios (ver *Precios por sucursal*).
- **Propio de cada sucursal:** stock, stock mínimo y máximo, costo promedio, cajas, series, ventas y compras.
- Cada usuario se asigna a una o varias sucursales. Si tiene más de una, elige la activa en la cabecera; el administrador también puede ver el consolidado.
- El servidor valida la sucursal activa en cada operación. No basta con filtrarla en pantalla.
- El POS vende solo stock de su sucursal, pero muestra la disponibilidad en las demás.
- **Transferencias:** la sucursal de origen envía (sale stock), la de destino confirma lo recibido (entra stock). Las diferencias quedan registradas con motivo.
- El traslado físico puede requerir guía de remisión. **Hecho (2026-12-22):** desde la transferencia en camino se emite la guía remitente (motivo 04, vehículo propio); ver la Fase 13.
- El fiado y su límite son por cliente en toda la empresa.

---

## 6. Módulos y funcionalidades

| Módulo | Funcionalidades iniciales | Después |
|---|---|---|
| **Dashboard** | Ventas de hoy y del mes, ingresos y egresos, caja abierta, stock bajo, comprobantes con problemas, más vendidos | Comparativos y metas |
| **Productos** | Categorías y subcategorías, marcas, unidades SUNAT, varios códigos de barras, presentaciones, precios, stock mínimo y máximo, tratamiento tributario, estado | Importación Excel, etiquetas, precios por volumen, catálogo SUNAT |
| **Inventario** | Stock por sucursal, entradas, salidas, ajustes con motivo, transferencias entre sucursales, kardex, alertas, valoración a costo promedio | Lotes y vencimientos, conteo físico |
| **POS** | Búsqueda, lector, cantidades, descuentos, pago mixto, crédito, ventas en espera, ticket | Balanza, pantalla de cliente |
| **Compras** | Registro con costos, ingreso a stock, historial, cuentas por pagar | Órdenes de compra, validación del CPE |
| **Clientes** | DNI/RUC con consulta a APIsPERU, historial, límite de crédito, abonos | Recordatorios |
| **Caja** | Apertura, ingresos, egresos, arqueo por denominación, diferencia, historial | Traspasos entre cajas |
| **Comprobantes** | Emisión, estados, descargas, reintento, nota de crédito, baja, boletas individuales o por resumen diario | Nota de débito, guías |
| **Reportes** | Ventas por fecha, producto, categoría y usuario; compras; utilidad; inventario; caja; comprobantes | Registro de ventas en Excel |
| **Usuarios** | Roles, permisos, historial de actividad | Doble factor |
| **Configuración** | Empresa, logo, régimen e IGV, sucursales, series, modo de envío de boletas, impresión, métodos de pago, inventario, conexión API SUNAT, token de APIsPERU | Asistente de certificado |

La nota de débito se usa poco en una bodega. Por eso queda para después, aunque la API la soporte.

---

## 7. Arquitectura monolítica

### 7.1 Tecnología

| Capa | Elección | Motivo |
|---|---|---|
| Backend | Laravel 13 sobre PHP 8.3 | PHP 8.3.30 ya está en Laragon |
| Frontend | Starter kit oficial de React (Inertia, TypeScript, Tailwind, shadcn/ui) | Trae autenticación y layout |
| Base de datos | MySQL 8.4 InnoDB | Instalada; bloqueo por fila |
| Permisos | `spatie/laravel-permission` | Paquete habitual en Laravel |
| Colas, caché y sesión | Driver `database` | Evita depender de Redis al inicio |
| Pruebas | PHPUnit y Playwright | PHPUnit viene en el starter kit; Playwright cubre los flujos del POS |

### 7.2 Responsabilidades

| Pieza | Responsabilidad |
|---|---|
| Controller | Recibe, autoriza, llama a una Action y responde con Inertia |
| Form Request | Valida formato y permisos de entrada |
| Action | Un caso de uso con su transacción: `RegistrarVenta`, `CerrarCaja` |
| Service | Lógica compartida: `StockService`, `CalculadoraTributaria` |
| Policy | Autorización sobre un registro concreto |
| Job | Trabajo con la API: emitir, consultar, descargar |
| Event y Listener | Efectos secundarios no críticos, como avisos |
| Middleware | Usuario activo, sucursal activa, caja abierta, datos compartidos de Inertia |
| Query class | Reportes con SQL complejo |

**Reglas**
- Stock, pagos, caja y auditoría de operaciones sensibles se escriben **dentro de la Action**, nunca en listeners: deben confirmarse o revertirse juntos.
- No se crean repositories sobre Eloquent. La única interfaz es la de la API de facturación, para poder simularla en pruebas.
- Los Jobs de emisión se despachan con `afterCommit`.
- Las excepciones de dominio (`StockInsuficiente`, `CajaCerrada`) se traducen a mensajes en un solo lugar.

---

## 8. Estructura de directorios

Cada módulo contiene, según necesite: `Actions`, `Http`, `Models`, `Policies`, `Services` y `Enums`.

```text
app/
├── Modules/
│   ├── Catalogo/        # productos, categorías, marcas, unidades
│   ├── Inventario/
│   ├── Ventas/          # POS, ventas, devoluciones
│   ├── Compras/
│   ├── Terceros/        # clientes, proveedores, consulta DNI/RUC
│   ├── Caja/
│   ├── Facturacion/
│   │   ├── Contracts/   # FacturadorElectronico
│   │   ├── Client/      # cliente HTTP y registro sin secretos
│   │   ├── Payloads/    # factura, boleta, NC, baja
│   │   ├── Jobs/        # emitir, consultar estado, descargar
│   │   └── Enums/       # EstadoComprobante
│   ├── Reportes/
│   ├── Seguridad/       # usuarios, roles, auditoría
│   └── Configuracion/
├── Exceptions/
└── Support/             # dinero, cantidad

resources/js/
├── components/ui/       # shadcn/ui
├── components/shared/   # DataTable, MoneyInput, EstadoBadge, ConfirmDialog
├── features/pos/        # carrito, búsqueda, cobro, atajos
├── layouts/             # AppLayout, PosLayout
├── pages/               # una carpeta por módulo
└── lib/                 # formato, permisos

tests/{Unit,Feature,Contract,Browser}
```

---

## 9. Diseño de base de datos

### 9.1 Convenciones

- Clave primaria `BIGINT UNSIGNED`; claves foráneas con `RESTRICT` en datos transaccionales.
- Dinero `DECIMAL(12,2)`; costos y precios unitarios `DECIMAL(14,6)`; cantidades `DECIMAL(14,3)`. Nunca `FLOAT`.
- Todas las tablas llevan `created_at` y `updated_at`; las transaccionales, además, `user_id`.
- Ventas, pagos, movimientos y comprobantes no se borran: se anulan o se compensan.
- El detalle de venta copia nombre, precio, costo e impuesto del momento.

En las tablas siguientes, UQ es índice único, IX es índice y FK es clave foránea.

### 9.2 Tablas

**Seguridad y configuración**

| Tabla | Campos principales | Restricciones |
|---|---|---|
| `users` | name, email, password, activo | UQ email |
| `sucursal_user` | sucursal_id, user_id, predeterminada | UQ (sucursal_id, user_id) |
| `roles`, `permissions` y pivotes | Los del paquete spatie | |
| `auditorias` | user_id, accion, entidad_tipo, entidad_id, antes JSON, despues JSON, ip | IX (entidad_tipo, entidad_id), IX created_at |
| `empresa` | ruc CHAR(11), razon_social, nombre_comercial, direccion, ubigeo CHAR(6), regimen, nrus_categoria nullable, igv_tasa DECIMAL(5,2), modo_envio_boletas, hora_resumen, sincronizada_at, logo_path | Una fila |
| `sucursales` | nombre, cod_local CHAR(4), direccion, ubigeo, telefono, es_principal, activa, api_sucursal_id | UQ cod_local; la principal usa 0000 |
| `configuraciones` | clave, valor JSON | UQ clave |
| `conexiones_facturacion` | base_url, api_key cifrada, api_secret cifrado, entorno, activa, verificada_at | |
| `conexion_documentos` | token cifrado, activa, verificada_at | Una fila |
| `series` | sucursal_id, tipo_comprobante CHAR(2), serie CHAR(4), ultimo_correlativo, entorno, activa | UQ (entorno, tipo_comprobante, serie) |
| `metodos_pago` | nombre, tipo, afecta_efectivo, requiere_referencia, activo | UQ nombre |

**Catálogo e inventario**

| Tabla | Campos principales | Restricciones |
|---|---|---|
| `categorias` | parent_id nullable, nombre, activo | FK a sí misma, máximo 2 niveles |
| `marcas` | nombre | UQ nombre |
| `unidades_medida` | codigo_sunat (NIU, KGM...), nombre, permite_decimales | UQ codigo_sunat |
| `productos` | codigo_interno, nombre, categoria_id, marca_id, unidad_id, tip_afe_igv CHAR(2), porcentaje_isc, tip_sis_isc, afecto_icbper, cod_producto_sunat, precio_venta, es_servicio, controla_lotes, activo | UQ codigo_interno, IX nombre |
| `producto_presentaciones` | producto_id, nombre, unidad_id, factor, precio_venta | factor > 0 |
| `producto_codigos` | producto_id, presentacion_id nullable, codigo | UQ codigo |
| `existencias` | producto_id, sucursal_id, cantidad, stock_minimo, stock_maximo, costo_promedio | UQ (producto_id, sucursal_id), CHECK cantidad ≥ 0 |
| `lotes` | producto_id, sucursal_id, codigo, vence_el, cantidad | IX vence_el |
| `movimientos_stock` | producto_id, sucursal_id, lote_id, tipo, cantidad con signo, costo_unitario, saldo_cantidad, saldo_costo, origen_tipo, origen_id, motivo, user_id | IX (producto_id, sucursal_id, id) |
| `transferencias` | sucursal_origen_id, sucursal_destino_id, estado (enviada, recibida, anulada), enviada_at, recibida_at, user_envia_id, user_recibe_id | origen ≠ destino |
| `transferencia_detalles` | transferencia_id, producto_id, cantidad_enviada, cantidad_recibida, costo_unitario, motivo_diferencia | |

**Terceros y compras**

| Tabla | Campos principales | Restricciones |
|---|---|---|
| `clientes` | tipo_doc, num_doc, nombre, direccion, telefono, email, limite_credito, activo | UQ (tipo_doc, num_doc) |
| `proveedores` | tipo_doc, num_doc, razon_social, contacto, telefono | UQ (tipo_doc, num_doc) |
| `compras` | proveedor_id, sucursal_id, user_id, tipo_comprobante, serie, numero, fecha, condicion, vence_el, igv_tasa, importes_con_igv, credito_fiscal, subtotal, impuestos, total, saldo, vigente, anulada_at, motivo_anulacion | UQ (proveedor_id, tipo_comprobante, serie, numero, vigente), 0 ≤ saldo ≤ total |
| `compra_detalles` | compra_id, producto_id, presentacion (nombre copiado), cantidad, factor, importe, costo_unitario | |
| `pagos_proveedor` | compra_id, metodo_pago_id, sesion_caja_id, user_id, monto, referencia, anulado_at | monto > 0; sesion_caja_id nulo si el dinero no salió de una caja |

**Ventas y caja**

| Tabla | Campos principales | Restricciones |
|---|---|---|
| `cajas` | sucursal_id, nombre, activa | |
| `sesiones_caja` | caja_id, user_id, monto_apertura, abierta_at, cerrada_at, efectivo_esperado, efectivo_contado, diferencia, arqueo JSON, motivo_diferencia, user_cierra_id, caja_abierta_id | UQ caja_abierta_id |
| `movimientos_caja` | sesion_caja_id, metodo_pago_id, tipo, monto con signo, origen_tipo, origen_id, concepto, user_id | IX sesion_caja_id |
| `ventas_en_espera` | sucursal_id, user_id, cliente_id, nota, lineas JSON (sin precios) | |
| `ventas` | uuid, sucursal_id, sesion_caja_id, cliente_id, user_id, tipo_documento, modo_envio, igv_tasa, subtotal, descuento, impuestos, icbper, total, redondeo, saldo, devuelto, vence_el | UQ uuid, IX (sucursal_id, created_at), saldo y devuelto ≤ total |
| `venta_detalles` | venta_id, producto_id, descripcion, presentacion, unidad_sunat, cantidad, devuelta, factor, precio_unitario, descuento, tip_afe_igv, base, impuesto, icbper, total, costo_unitario | 0 ≤ devuelta ≤ cantidad |
| `venta_pagos` | venta_id, metodo_pago_id, monto, recibido, vuelto, referencia | |
| `abonos` | venta_id, metodo_pago_id, sesion_caja_id, user_id, monto, referencia, anulado_at | |
| `devoluciones` | venta_id, user_id, metodo_pago_id, motivo, total, reembolso | |
| `devolucion_detalles` | devolucion_id, venta_detalle_id, cantidad, importe, reingresa_stock | |

`caja_abierta_id` es una columna generada: vale `caja_id` mientras `cerrada_at` es nulo. Así MySQL impide dos sesiones abiertas en la misma caja.

**Facturación electrónica**

| Tabla | Campos principales | Restricciones |
|---|---|---|
| `comprobantes` | sucursal_id, venta_id, devolucion_id, comprobante_afectado_id, resumen_id nullable, tipo CHAR(2), modo_envio (individual o resumen), serie_id, serie, correlativo, entorno, fecha_emision, cod_motivo, total, api_id, estado, payload JSON, mensaje_sunat, intentos, proximo_intento_at, aceptado_at, xml_path, cdr_path, pdf_path | UQ (entorno, tipo, serie, correlativo), IX (estado, proximo_intento_at), IX (modo_envio, fecha_emision, estado) |
| `resumenes_diarios` | fecha_resumen, api_id, estado, automatico, mensaje_sunat, xml_path, cdr_path, user_id | IX (fecha_resumen, estado) |
| `anulaciones_electronicas` | comprobante_id, devolucion_id, motivo, clave, api_id, estado, mensaje | UQ (devolucion_id) |
| `comprobante_eventos` | comprobante_id, user_id, estado, mensaje | Línea de tiempo; no se modifica |
| `api_logs` | comprobante_id, metodo, ruta, http_status, duracion_ms, request JSON, response JSON, error | Sin headers de autenticación; depuración a 90 días |

### 9.3 Relaciones clave

```text
venta 1─N venta_detalles N─1 producto 1─N existencias (una por sucursal)
venta 1─N venta_pagos              producto 1─N movimientos_stock
venta 1─N comprobantes 1─N comprobantes (notas que lo afectan)
resumen_diario 1─N comprobantes (boletas)
sucursal 1─N existencias, cajas, series, ventas, compras
sucursal N─N users
venta 1─N abonos
compra 1─N pagos_proveedor
sesion_caja 1─N ventas y movimientos_caja
```

### 9.4 Consistencia transaccional

`RegistrarVenta` ejecuta en **una sola transacción**:

1. Comprobar el `uuid`. Si ya existe, devolver esa venta.
2. Bloquear la sesión de caja y confirmar que sigue abierta.
3. Bloquear `existencias` con `FOR UPDATE`, **ordenadas por producto_id** para reducir interbloqueos.
4. Validar stock según 13.6 y recalcular importes en el servidor.
5. Guardar venta, detalles y pagos.
6. Descontar stock y escribir el kardex.
7. Registrar el movimiento de caja o la cuenta por cobrar.
8. Bloquear la serie, reservar el correlativo y crear el comprobante en `por_emitir`.
9. Confirmar y despachar el Job.

**Ninguna llamada HTTP ocurre dentro de la transacción.** El bloqueo de la serie va al final para retenerlo el menor tiempo posible.

`existencias.cantidad` es un saldo rápido; `movimientos_stock` es la verdad. Una tarea nocturna los compara y avisa si difieren.

---

## 10. Estrategia de integración con la API SUNAT

### 10.1 Componentes

```text
Action → Job → FacturadorElectronico (interfaz)
                 ├── ApiSunatClient     → API real
                 └── FacturadorSimulado → desarrollo y pruebas
```

El cliente centraliza la URL, los headers, los timeouts, el registro y la conversión de errores.

### 10.2 Credenciales

- El administrador ingresa URL, API key y API secret desde Configuración.
- Se guardan con el cast `encrypted` de Laravel. La interfaz solo muestra los últimos 4 caracteres.
- Nunca se envían como props de Inertia ni se escriben en logs.
- El botón "Probar conexión" llama a `GET /empresa` y compara el RUC con el configurado.
- La URL exige HTTPS fuera de desarrollo y rechaza direcciones internas.
- La clave SOL, el certificado y su contraseña se transmiten a la API y **no se almacenan**.
- `APP_KEY` se respalda aparte: sin ella las credenciales guardadas no se pueden descifrar.
- Pasar a producción pide confirmación y usa numeración separada de beta.

### 10.3 Estados locales

| Estado | Significado | Siguiente paso |
|---|---|---|
| `por_emitir` | Registrado aquí, aún sin enviar a la API | Job de emisión |
| `emitiendo` | Petición en curso | Respuesta o timeout |
| `incierto` | No se sabe si la API lo recibió | **Consultar**, nunca reenviar a ciegas |
| `error_datos` | La API rechazó los datos | Corregir y reintentar con el mismo número |
| `pendiente`, `enviado` | Estados propios de la API | Consulta periódica |
| `aceptado` | Aceptación confirmada | Descargar XML, CDR y PDF |
| `rechazado` | SUNAT lo rechazó | Corregir con `PUT` o revisar |
| `anulando`, `anulado` | Baja en proceso o confirmada | Consulta de la baja |

Solo `aceptado` se muestra como emitido con éxito.

### 10.4 Prevención de duplicados

1. **Doble clic en el POS:** `uuid` generado al abrir el cobro, con índice único.
2. **Doble Job:** Job único por comprobante y cambio de estado condicionado.
3. **Proceso interrumpido:** un comprobante que queda demasiado tiempo en `emitiendo` pasa a `incierto`.
4. **Timeout:** pasa a `incierto` y se busca con `GET /facturas?serie=&correlativo=`.
   - Si existe, se vincula su ID.
   - Si no existe, se reenvía con el **mismo correlativo**.
5. **Numeración:** el correlativo se reserva localmente y se envía explícito. Las series serán de uso exclusivo de este sistema.

Enviar `correlativo` y buscar por él consta en facturas, pero no en boletas. Ambos puntos se confirman en beta. Si las boletas no lo admitieran, habría que usar el número que asigne la API, y un timeout exigiría conciliar por fecha, cliente y total antes de reenviar.

### 10.5 Tiempos de espera y reintentos

| Situación | Acción |
|---|---|
| Sin conexión establecida | Reintentar a 1, 5, 15 y 60 minutos |
| Timeout tras enviar | `incierto` → consultar |
| Error de validación | No reintentar; avisar |
| Error de autenticación | Pausar toda la cola y avisar al administrador |
| Límite de peticiones | Respetar la espera indicada |
| Error de servidor | Tratar como `incierto` |
| SUNAT no disponible | Consultar `GET /sunat/estado` y espaciar envíos |
| Cupo agotado | Pausar y avisar; se vigila con `/suscripcion/uso` |

Valores iniciales: 5 s para conectar y 30 s de respuesta. Se ajustan con las mediciones de beta.

La consulta de `pendiente` y `enviado` es escalonada: 10 s, 30 s, 2 min, 10 min y luego cada hora. A las 24 horas sin resolver se genera una alerta.

### 10.6 Archivos

XML, CDR y PDF se guardan en disco privado: `comprobantes/{entorno}/{año}/{mes}/{tipo}-{serie}-{correlativo}.*`. Se descargan por una ruta con permiso y entran en la copia de seguridad.

### 10.7 Verificación en beta, requisito de la Fase 9

| # | Prueba | Resuelve |
|---|---|---|
| V1 | Crear factura y boleta; guardar las respuestas completas y medir tiempos | L1, L6 |
| V2 | Enviar datos inválidos y credenciales erróneas | L2 |
| V3 | Repetir la misma serie y correlativo | L3, L4 |
| V4 | Boleta con `correlativo` explícito y búsqueda por él | 10.4 |
| V5 | Pedir el PDF inmediatamente después de crear, con `format` y con `formato` | L7 |
| V6 | Descuento por línea y global; contrastar con PDF y XML | L10 |
| V7 | Boleta al crédito | L9 |
| V8 | Mezcla de gravado, exonerado, ICBPER y cantidades decimales | Cálculo |
| V9 | NC de factura y de boleta, incluida la creación de la serie BC01 | Notas |
| V10 | Baja de factura y anulación de boleta por resumen | L11 |
| V11 | Emitir con series de dos sucursales y revisar local y dirección en XML y PDF | L12 |
| V12 | Cambiar régimen e IGV, emitir, y volver al valor original | L13 |
| V13 | Boleta con `solo_registro`, luego `/enviar` individual; y resumen con boletas de dos sucursales | 11.6 |

Las respuestas, sin datos sensibles, serán los fixtures de las pruebas de contrato. L5 y L8 dependen de documentación del proveedor.

### 10.8 Consulta de DNI y RUC con APIsPERU

Fuente: especificación OpenAPI de <https://dniruc.apisperu.com/doc>, revisada el 2026-12-21.

| Aspecto | Detalle |
|---|---|
| Base | `https://dniruc.apisperu.com/api/v1` |
| DNI | `GET /dni/{numero}?token=` → `dni`, `nombres`, `apellidoPaterno`, `apellidoMaterno`, `codVerifica` |
| RUC | `GET /ruc/{numero}?token=` → `ruc`, `razonSocial`, `nombreComercial`, `telefonos[]`, `estado`, `condicion`, `direccion`, `departamento`, `provincia`, `distrito`, `ubigeo`, `capital` |
| Autenticación | Parámetro obligatorio `token` en la URL |
| Error documentado | **HTTP 200** con `success: false` y `message` |
| Error observado sin token | HTTP 401 con `status: "error"` y `message`. No figura en la especificación |
| Planes publicados | Gratis: 1000 consultas al mes. Premium: S/ 30 al mes más IGV, ilimitado |

**Reglas de integración**
- El token se ingresa en Configuración, se guarda cifrado y se muestra enmascarado. "Probar token" hace una consulta real y consume cupo.
- La consulta sale siempre de Laravel; el navegador nunca recibe el token.
- Como el token viaja en la URL, se elimina de logs y mensajes de excepción.
- Un HTTP 200 no basta: se exige que la respuesta traiga `dni` o `razonSocial`.
- El número se trata como texto, para conservar los ceros iniciales del DNI.
- Primero se busca en nuestra base; solo se consulta la API si el cliente no existe. Así se ahorra cupo.
- Timeout de 5 s, límite de consultas por usuario y carga manual siempre disponible.
- Si el RUC no figura activo o habido, se muestra una advertencia.
- Solo se guardan los datos necesarios para el comprobante, por tratarse de datos personales.
- Los códigos ante token inválido, cupo agotado y documento inexistente no están documentados: se comprueban con un token real **[Verificar]**.

---

## 11. Flujos de operación

### 11.1 Venta con comprobante

1. El cajero arma el carrito y elige cliente. Por defecto, consumidor final.
2. El servidor calcula base, IGV, ISC, ICBPER y total.
3. Se valida el cliente:
   - Factura: RUC de 11 dígitos con dígito verificador.
   - Boleta desde S/ 700: documento obligatorio, según el límite de la colección **[Contador]**.
4. Se determina el tipo: factura (01), boleta (03) o nota de venta interna.
5. La transacción de 9.4 confirma la venta.
6. El Job construye la solicitud y llama a `POST /facturas` o `POST /boletas`.
7. Se guarda el ID devuelto y se consulta hasta tener un estado final.
8. Con la aceptación se descargan XML, CDR y PDF.
9. El POS muestra el estado sin bloquear la siguiente venta.

**Ticket en mostrador.** Se espera el PDF unos segundos. Si no llega, se imprime una constancia local que dice "Comprobante en proceso", sin aparentar ser el comprobante. La reimpresión queda disponible.

### 11.2 Anulación y devolución

| Caso | Vía fiscal |
|---|---|
| Nota de venta interna | Ninguna; solo reversión interna |
| Comprobante en `por_emitir` | Se retiene la emisión; el destino del número reservado se define con el contador **[Contador]** |
| Factura aceptada, dentro de 7 días, anulación total | `POST /anulaciones` |
| Boleta aceptada, dentro de 7 días, anulación total | `POST /resumenes` con `anular[]` |
| Devolución parcial | NC motivo 07 |
| Fuera de plazo | NC motivo 01 o 06 |
| Régimen `rus` | Igual que las demás boletas: el código de la API admite sus notas **[Contador]** |

El reingreso de mercadería y el reembolso son hechos físicos: se registran al ocurrir. El trámite fiscal sigue su propio estado. Si SUNAT rechaza la baja, el sistema alerta y propone la nota de crédito.

### 11.3 Compra

Registrar compra → validar que no esté duplicada → convertir presentaciones a unidad base → sumar stock → recalcular costo promedio → generar cuenta por pagar si es a crédito. Anularla exige que quede stock suficiente.

### 11.4 Caja

Apertura con monto inicial → ventas, abonos, ingresos y egresos → conteo por denominación **sin mostrar antes el monto esperado** → diferencia con motivo → cierre inmutable.

`efectivo esperado = apertura + ventas en efectivo + abonos en efectivo + ingresos − egresos − reembolsos`

Los pagos a proveedores hechos desde la caja cuentan como egresos.

### 11.5 Fiado

Venta a crédito → valida el límite del cliente → crea cuenta por cobrar → los abonos se aplican a la deuda más antigua → cada abono entra a la caja abierta con su método de pago.

### 11.6 Envío de boletas: individual o resumen diario

**Dónde se elige**
1. **Configuración:** valor global para toda la empresa.
2. **POS:** selector en el cobro, con el valor global preseleccionado. Vale solo para esa venta.
3. **Ventas:** las boletas aún pendientes permiten "Enviar ahora", o quedar para el resumen, de una en una o en grupo.

Cambiar el valor global no altera las boletas ya registradas. Las facturas siempre se envían individualmente.

| Modo | Solicitud a la API |
|---|---|
| Individual | `POST /boletas` con `enviar_automatico: true` y `solo_registro: false` |
| Resumen diario | `POST /boletas` con `solo_registro: true`; luego `POST /resumenes` con `fecha_resumen` |
| De resumen a individual | `POST /boletas/{id}/enviar` mientras siga pendiente |

**Reglas del resumen**
- Se genera a la hora configurada o manualmente desde Ventas, con permiso.
- Según la colección, toma **todas** las boletas pendientes de esa fecha. No permite elegir algunas ni separar por sucursal, así que se genera uno por fecha para toda la empresa.
- Antes de generarlo se resuelven las boletas en `por_emitir` o `incierto` de esa fecha.
- Las boletas registradas después del resumen entran en otro de la misma fecha **[Verificar]**.
- Cada boleta sigue como "pendiente de resumen" hasta que SUNAT acepta el resumen.
- Hay alerta diaria si quedan boletas sin resumen. El plazo de la colección es de 7 días.

---

## 12. Diseño UI/UX

**Principios:** fondo neutro, un color de acción, tablas antes que tarjetas, tipografía legible. Rojo, ámbar y verde se reservan para estados y siempre van con texto.

**Navegación:** sidebar plegable con Inicio, Vender, Ventas, Productos, Inventario, Compras, Clientes, Proveedores, Caja, Comprobantes, Reportes y Configuración. Solo se muestra lo permitido. En móvil se abre como panel lateral.

### POS

```text
┌──────────────────────────────┬────────────────────┐
│ [Buscar o escanear...]       │ Cliente: Varios    │
│ Categorías                   │ 2 Arroz 1kg   9.60 │
│ Accesos rápidos              │ 1 Aceite     10.50 │
│                              │ ────────────────── │
│                              │ TOTAL     S/ 20.10 │
│ En espera (2)                │ [COBRAR F9]        │
└──────────────────────────────┴────────────────────┘
```

- El foco vuelve siempre al buscador. Un escaneo agrega el producto y repetirlo suma cantidad.
- Atajos: F2 buscar, F4 cliente, F8 poner en espera, F9 cobrar, Esc cerrar.
- El cobro muestra botones de billetes y el vuelto en grande.
- El carrito vive en React y se guarda en el navegador ante recargas. El servidor siempre recalcula.
- La búsqueda usa un endpoint JSON del mismo Laravel. El objetivo es responder en menos de 200 ms.
- En tablet el carrito es lateral; en móvil es una segunda pestaña.

**Componentes shadcn/ui:** Sidebar, Table, Dialog, Sheet, Command, Select, Form, Badge, Sonner, Skeleton, AlertDialog.

**Estados obligatorios por pantalla:** cargando, vacío con acción sugerida, error con reintento y sin permiso.

---

## 13. Seguridad y reglas de negocio

### 13.1 Seguridad

| Riesgo | Medida |
|---|---|
| Acceso indebido | Sesión de Laravel, límite de intentos, usuarios desactivables, registro público deshabilitado |
| Elevación de permisos | Policies en el servidor; ocultar un botón no es seguridad |
| CSRF y XSS | Protección nativa de Laravel y escape de React |
| Precio manipulado en el navegador | El servidor usa el precio de la base y valida descuentos por permiso |
| Fuga de credenciales | Cifrado, enmascarado y logs filtrados |
| Operación duplicada | `uuid`, índices únicos, Jobs únicos |
| Concurrencia en stock y caja | Transacciones y bloqueo de filas |
| Errores con detalle técnico | `APP_DEBUG=false`, mensaje genérico y código de referencia |
| Acciones sensibles | Auditoría de anulaciones, descuentos, ajustes, precios, permisos y configuración |

### 13.2 Tratamiento tributario por producto

| Tratamiento | `tip_afe_igv` | Ejemplo orientativo |
|---|---|---|
| Gravado | 10 | Abarrotes envasados, limpieza, bebidas |
| Exonerado | 20 | Varios productos agrícolas frescos |
| Inafecto | 30 | Casos específicos |
| IVAP | 17, tasa 4 % | Arroz pilado en la operación que corresponda |
| Gratuito | 11 a 16, 21, 31 a 36 | Bonificaciones |
| Bolsa plástica | El suyo, más `factor_icbper` | Bolsa de despacho |

- La clasificación de cada producto es un dato de configuración y la valida el contador. No se deduce del nombre.
- Al crear un producto hay que elegir el tratamiento; no se asume "gravado" en silencio.
- El arroz merece revisión especial: el IVAP grava la primera venta, no necesariamente la venta minorista **[Contador]**.
- El ISC suele gravar al fabricante o importador. Por lo general la bodega no lo aplica al revender **[Contador]**.
- La tasa del IGV se elige en Configuración, según 13.5.

### 13.3 Cálculo

- Los precios de venta incluyen IGV. Para gravados, `base = total / (1 + tasa)`; con 18 %, `total / 1.18`.
- Se redondea a 2 decimales por línea y se compara con el total de la API. Cualquier diferencia genera una alerta.
- El redondeo de efectivo se guarda aparte y no altera el comprobante.

### 13.4 Reglas por confirmar con el contador

- Ventas de hasta S/ 5: posibilidad de no entregar boleta si el cliente no la pide, y de consolidarlas al final del día.
- Plazos vigentes de envío y de baja; la colección indica 7 días para bajas y resúmenes.
- Límites y comprobantes permitidos si es Nuevo RUS.
- Uso de la nota de venta interna. **No reemplaza al comprobante de pago** cuando hay obligación de emitirlo.

### 13.5 Selección de régimen e IGV

**Régimen** (select; valores que acepta la API en `tax_regime`)

| Opción | Valor | Efecto |
|---|---|---|
| Régimen General | `general` | Todos los comprobantes |
| Régimen Especial | `rer` | Todos los comprobantes |
| MYPE Tributario | `mype` | Todos los comprobantes |
| Nuevo RUS | `rus` + `nrus_categoria` 1 o 2 | Solo boletas; IGV 0 |

**IGV** (select)

| Opción | Uso |
|---|---|
| 18 % | Tasa general. Valor inicial y la que corresponde normalmente a una bodega |
| 10.5 % | Tasa reducida de restaurantes y hoteles que cita la colección para 2026 (Ley 31556) **[Contador]** |
| 0 % | Automático y bloqueado con Nuevo RUS |

- Las tasas del select se mantienen en configuración, para agregar otra si cambia la ley.
- La tasa se aplica a productos gravados. Exonerados e inafectos no llevan IGV sea cual sea la selección.
- La API guarda ambos valores **por empresa**, no por sucursal ni por venta. Se sincronizan con `PUT /empresa` (`tax_regime`, `igv_rate_override`).
- Primero se actualiza la API y se confirma con `GET /empresa`; solo entonces cambia el valor local. Si falla, se conserva el anterior.
- No se permite el cambio con comprobantes sin emitir: se calcularían con la tasa nueva.
- El cambio exige permiso, confirmación y auditoría. Muestra una advertencia: elegir una opción no cambia el régimen inscrito en SUNAT.
- Cada venta guarda la tasa usada; el histórico no se recalcula.

### 13.6 Bloqueo de venta por stock

Una venta solo se acepta si, en la sucursal activa, `existencia − cantidad vendida ≥ 0`.

- **Stock 0 o insuficiente:** la venta se bloquea para todos los roles. Lo impiden la validación con bloqueo de fila y una restricción `CHECK` en MySQL.
- **Stock mínimo:** solo genera una alerta. El producto se sigue vendiendo hasta llegar a 0.
- Si el conteo real difiere, se registra un ajuste de inventario.
- Los servicios no manejan stock y quedan fuera de la regla.
- El POS muestra la cantidad disponible, deshabilita lo agotado y explica el motivo. El servidor repite la validación al cobrar.
- Las ventas en espera no reservan stock: se validan al cobrar.

---

## 14. Plan de implementación por fases

**Ajuste al orden:** se conservan las 12 fases, pero la apertura de caja y el registro de cobros se construyen al inicio de la 7, porque una venta en efectivo necesita una caja abierta. La verificación en beta (10.7) puede correr en paralelo desde la Fase 3.

| Fase | Depende de |
|---|---|
| 1 Arquitectura | — |
| 2 Usuarios | 1 |
| 3 Configuración | 2 |
| 4 Productos e inventario | 3 |
| 5 Clientes y proveedores | 3 |
| 6 Compras | 4, 5 |
| 7 POS, con núcleo de caja | 4, 5 |
| 8 Caja completa | 7 |
| 9 Facturación | 3, 7 y verificación beta |
| 10 Reportes | 6, 8, 9 |
| 11 Calidad | 1 a 10 |
| 12 Producción | 11 |

### Fase 1. Arquitectura y configuración
- **Objetivo:** base ejecutable y ordenada.
- **Funcionalidades:** aplicación inicial con layout y navegación.
- **Backend:** proyecto Laravel, módulos, base MySQL, colas, manejo de excepciones, tipos de dinero y cantidad.
- **Frontend:** starter kit React, tema, layout, tabla y formularios compartidos.
- **Tablas:** las del framework.
- **Validaciones:** formato y análisis estático en cada cambio.
- **Aceptación:** la aplicación abre en Laragon, las pruebas pasan y un Job de ejemplo se procesa.
- **Resultado:** esqueleto con repositorio Git.

> **Norma de interfaz:** todos los formularios de alta y edición se abren en un modal (`components/shared/modal.tsx`), sin páginas aparte. Solo las pantallas de acceso quedan a página completa.

### Fase 2. Autenticación, usuarios, roles y permisos
- **Objetivo:** controlar quién hace qué.
- **Funcionalidades:** acceso, usuarios, roles, historial de actividad.
- **Backend:** login, usuarios, roles iniciales, policies, auditoría.
- **Frontend:** acceso, gestión de usuarios y matriz de permisos.
- **Tablas:** `users`, `roles`, `permissions`, `auditorias`.
- **Validaciones:** correo único, contraseña robusta, siempre queda un administrador activo.
- **Aceptación:** un cajero recibe 403 al abrir Configuración por URL directa.
- **Resultado:** acceso por rol.

### Fase 3. Empresa y parámetros
- **Objetivo:** datos del negocio y conexión.
- **Funcionalidades:** empresa, logo, select de régimen e IGV, sucursales, series por sucursal, modo de envío de boletas, métodos de pago, impresión, conexión API SUNAT y token de APIsPERU.
- **Backend:** configuración, sucursal activa, credenciales cifradas, pruebas de conexión, sincronización de régimen e IGV.
- **Frontend:** configuración por secciones y selector de sucursal en la cabecera.
- **Tablas:** `empresa`, `sucursales`, `sucursal_user`, `series`, `metodos_pago`, `configuraciones`, `conexiones_facturacion`, `conexion_documentos`.
- **Validaciones:** RUC válido, formato de serie según tipo, HTTPS.
- **Aceptación:** las conexiones se prueban y ningún secreto aparece en HTML, props ni logs; un usuario no accede a una sucursal que no tiene asignada; con Nuevo RUS el IGV queda en 0.
- **Resultado:** sistema configurable sin tocar código.
- **Ajustes al implementar (2026-12-21):**
  - La última sucursal usada se guarda en `users.sucursal_id` en lugar de `sucursal_user.predeterminada`. La activa pertenece a cada sesión.
  - Los datos iniciales (empresa vacía, sucursal Principal 0000 y métodos de pago) los crea la migración.
  - El efectivo se reconoce por el tipo del método de pago; no hace falta `afecta_efectivo`.
  - Cambiar la dirección de la API obliga a escribir de nuevo las credenciales.
  - Pendiente para la Fase 9: enviar a la API los datos de empresa, logo, sucursales y series; bloquear el cambio de régimen con comprobantes sin emitir y el de series ya usadas.

### Fase 4. Productos e inventario
- **Objetivo:** catálogo y stock confiables.
- **Funcionalidades:** productos, presentaciones, stock por sucursal, entradas, salidas, ajustes, transferencias, kardex, alertas.
- **Backend:** CRUD, `StockService`, costo promedio.
- **Frontend:** listado con filtros, ficha, ajustes, kardex, alertas.
- **Tablas:** `categorias`, `marcas`, `unidades_medida`, `productos`, `producto_presentaciones`, `producto_codigos`, `existencias`, `movimientos_stock`, `transferencias`, `transferencia_detalles`.
- **Validaciones:** código único, existencia nunca negativa, factor positivo, tratamiento tributario obligatorio, ajuste con motivo.
- **Aceptación:** el saldo del kardex coincide con la existencia tras operaciones simultáneas.
- **Resultado:** inventario operativo.
- **Ajustes al implementar (2026-12-21):**
  - `lotes`, el ISC y el código de producto SUNAT quedan para cuando se necesiten; no tienen columnas todavía.
  - `transferencias` guarda quién la cerró y cuándo (`user_cierra_id`, `cerrada_at`), sea al recibirla o al anularla.
  - Los movimientos llevan la sucursal del formulario; si cambió en otra pestaña, se rechazan.
  - Una diferencia al recibir exige motivo y queda en el detalle: ese stock no entra a ninguna sucursal.
  - `inventario:verificar` compara existencias y kardex cada noche.
  - ~~Pendiente para la Fase 6: registrar compras por presentación (caja) y convertir a la unidad base.~~ Hecho: cada línea de compra elige presentación y el stock entra en unidades base.
  - ~~Pendiente para la Fase 7: el buscador del POS debe aceptar escaneos seguidos sin esperar la respuesta.~~ Hecho: el campo se libera al instante y los escaneos se agregan en orden.

### Fase 5. Clientes y proveedores
- **Objetivo:** directorio para vender y comprar.
- **Funcionalidades:** registro, búsqueda por documento, límite de crédito.
- **Backend:** CRUD y cliente de APIsPERU.
- **Frontend:** listados y alta rápida reutilizable en el POS.
- **Tablas:** `clientes`, `proveedores`.
- **Validaciones:** DNI de 8 dígitos, RUC con verificador, documento único.
- **Aceptación:** un DNI o RUC válido completa el formulario; si APIsPERU no responde o no hay token, el alta manual funciona.
- **Resultado:** directorio listo.
- **Ajustes al implementar (2026-12-21):**
  - El documento es opcional, para fiar a un vecino o comprar en un mercado. La Fase 7 lo exige donde corresponda (factura y boleta desde el límite) y la Fase 9 define qué código se envía sin documento.
  - `proveedores` usa `nombre` en lugar de `razon_social` y agrega `activo`.
  - El límite de crédito tiene permiso propio (`credito.autorizar`): el cajero crea clientes, pero no decide cuánto se les fía.
  - Las consultas se limitan a 20 por minuto y usuario.
  - El formulario de cliente está en `components/terceros` para abrirlo desde el POS (Fase 7).

### Fase 6. Compras
- **Objetivo:** abastecer con costos correctos.
- **Funcionalidades:** compras, historial, cuentas por pagar.
- **Backend:** registro y anulación de compras, costo promedio, pagos.
- **Frontend:** formulario de compra, historial, pagos.
- **Tablas:** `compras`, `compra_detalles`, `pagos_proveedor`.
- **Validaciones:** documento no repetido por proveedor; pago no mayor al saldo.
- **Aceptación:** comprar 2 cajas de 12 suma 24 unidades y recalcula el costo.
- **Resultado:** abastecimiento trazable.
- **Estado: terminada el 21/12/2026.** Decisiones tomadas al construirla:
  - No hay tabla `cuentas_por_pagar`: la deuda es una por compra, así que `vence_el` y `saldo` están en `compras`. Las cuentas por pagar son un filtro de la misma pantalla.
  - El importe se escribe por línea, como figura en el documento. El IGV se calcula sobre la suma para que el total coincida.
  - Con factura y crédito fiscal marcado, el IGV no forma parte del costo. Con otros documentos o en Nuevo RUS, sí.
  - Anular una compra retira la mercadería al costo con que entró. Exige stock suficiente y, si es al crédito, anular antes sus pagos.
  - Las búsquedas JSON usan el middleware `ConservarAvisos`. Sin él se llevaban los errores de un formulario enviado a la vez, y el modal se cerraba como si hubiera guardado. Toda consulta nueva desde un formulario debe usarlo.

### Fase 7. Punto de venta
- **Objetivo:** vender rápido y sin inconsistencias.
- **Funcionalidades:** venta, pago mixto, fiado, ventas en espera, selector de envío de boleta, ticket, devolución interna.
- **Backend:** núcleo de caja, `RegistrarVenta`, calculadora tributaria, crédito, devoluciones.
- **Frontend:** pantalla POS, cobro, atajos, ticket interno.
- **Tablas:** `cajas`, `sesiones_caja`, `movimientos_caja`, `ventas_en_espera`, `ventas`, `venta_detalles`, `venta_pagos`, `abonos`, `devoluciones`, `devolucion_detalles`.
- **Validaciones:** caja abierta, stock según 13.6, pagos iguales al total, límite de crédito, tope de descuento.
- **Aceptación:** dos cajas que venden la última unidad a la vez generan una sola venta; un doble clic, también.
- **Resultado:** **POS operativo con documentos internos.**
- **Ajustes al implementar (2026-12-21):**
  - Sin tabla `cuentas_por_cobrar`: el fiado es uno por venta, así que `saldo` y `vence_el` están en `ventas`. Se admite adelanto.
  - Boleta y factura se eligen y validan, pero quedan "pendientes de emisión": el ticket dice que no es comprobante. Por eso el documento inicial es la nota de venta. **La Fase 9 debe decidir qué hacer con las ventas pendientes anteriores a la emisión**, y cambiar el documento inicial.
  - Una sola operación de devolución, parcial o total. Primero reduce la deuda; el resto sale de la caja propia o, si no hay, de la que cobró. La vía fiscal se resuelve en la Fase 9.
  - El `uuid` nace con el carrito, no al abrir el cobro: si se pierde la respuesta y se recarga la página, reintentar muestra la venta ya hecha.
  - El efectivo se redondea a S/ 0.10 hacia abajo. El tope de descuento es por producto y vale para todos; inicia en 10 %.
  - Tarifa del ICBPER (S/ 0.50), límite de boleta sin documento (S/ 700) y moneda mínima están en `config/bodega.php` **[Contador]**.
  - Orden de bloqueos en toda operación con dinero: caja, cliente, ventas, stock.
  - Permisos: el vendedor solo deja ventas en espera; el cajero cobra, abona y descuenta; devolver y anular abonos requiere autorización.

### Fase 8. Caja y movimientos
- **Objetivo:** cuadrar el dinero.
- **Funcionalidades:** ingresos, egresos, arqueo, cierre, historial.
- **Backend:** movimientos manuales, cálculo del esperado, cierre.
- **Frontend:** panel de caja, conteo por denominación, detalle de cierre.
- **Tablas:** `sesiones_caja`, `movimientos_caja`.
- **Validaciones:** egreso no mayor al efectivo; cierre inmutable.
- **Aceptación:** el esperado coincide con la fórmula de 11.4 en una jornada con pagos mixtos, abonos y devolución.
- **Resultado:** control diario de efectivo.
- **Ajustes al implementar (2026-12-21):**
  - Conteo a ciegas: si no cuadra se pide un motivo sin decir cuánto falta o sobra. El cajero sí ve sus movimientos, así que podría sumarlos; el conteo a ciegas evita ajustes fáciles, no los impide.
  - `caja.supervisar` permite ver y cerrar cajas ajenas y ver el esperado antes del cierre. Los ingresos y egresos solo los registra el dueño del turno.
  - Al pagar una compra en efectivo se indica si el dinero sale de la caja propia; si no, no la afecta. Al anular ese pago vuelve a la caja de quien anula o, si no tiene, a la original si sigue abierta.
  - Una caja cerrada no se reabre: se abre un turno nuevo en la misma caja.

### Fase 9. Facturación electrónica
- **Objetivo:** emitir y seguir comprobantes reales.
- **Funcionalidades:** boleta individual o por resumen diario, factura, NC, baja, anulación de boletas, descargas.
- **Backend:** cliente, payloads, Jobs, estados, alertas.
- **Frontend:** bandeja de comprobantes, detalle con línea de tiempo, corrección y reintento.
- **Tablas:** `comprobantes`, `comprobante_eventos`, `resumenes_diarios`, `anulaciones_electronicas`, `api_logs`.
- **Validaciones:** reglas de cliente por tipo de comprobante, plazo de baja, documento afectado aceptado.
- **Aceptación:** boleta individual, resumen diario, factura, NC y baja aceptados en beta desde dos sucursales; un timeout simulado no duplica; ningún comprobante figura como aceptado sin confirmación.
- **Resultado:** facturación electrónica trazable.
- **Ajustes al implementar (2026-12-21):**
  - **Pendiente para dar la fase por aceptada:** las pruebas V1 a V13 en beta con credenciales reales. Lo hecho se probó contra una imitación construida leyendo el código de la API.
  - **Beta (2026-12-24):** `docs/PRUEBAS_BETA.md` con la API real: boletas (individual y resumen), facturas, pago mixto, descuento, fiado, resumen diario, baja, anulación por resumen, notas de crédito de factura y de boleta, detracción y guía de reparto, aceptadas por SUNAT con totales iguales al céntimo. Hallazgo: SUNAT rechaza (2644) el IVAP junto a otros productos; el arroz pilado va en un comprobante aparte y el POS lo avisa. Faltan 4.1 a 4.3 y varias sucursales.
  - Según ese código, `correlativo` se admite en facturas, boletas y notas, y `Idempotency-Key` repite la respuesta si el cuerpo es idéntico. Cada comprobante guarda su cuerpo y su clave, así que un reintento nunca crea otro.
  - No hay `FacturadorSimulado`: un simulador dentro del sistema podría mostrar como aceptado algo que SUNAT no vio. La imitación vive solo en las pruebas.
  - Para emitir hacen falta la conexión verificada, el régimen e IGV confirmados por la API y una serie enviada a ella. Si falta algo, el POS solo ofrece la nota de venta.
  - Los importes de cada línea van explícitos y el descuento se incluye en el precio. Si la API devuelve otro total, se avisa.
  - Toda devolución espera a que SUNAT acepte la venta; así no quedan números sin usar. Total y dentro de 7 días: anulación. Parcial o fuera de plazo: nota de crédito 07 o 06. Si SUNAT rechaza la anulación, se ofrece la nota.
  - El código de la API sí admite notas de crédito de boletas en Nuevo RUS **[Contador]**.
  - Cada anulación lleva un solo comprobante, por lo que no existe `anulacion_detalles`. Se agregó `comprobante_eventos` para la línea de tiempo.
  - Resumen automático: uno por fecha y día, desde la hora elegida. Lo vendido después entra en el del día siguiente.
  - Credenciales rechazadas o cupo agotado pausan los envíos; se reintenta cada hora o al probar la conexión.
  - Sin prever: vender bolsas por paquete declara el ICBPER por paquete, no por bolsa **[Contador]**.

### Fase 10. Reportes y dashboard
- **Objetivo:** decidir con datos.
- **Funcionalidades:** los reportes e indicadores iniciales de la sección 6.
- **Backend:** consultas agregadas, exportación, índices.
- **Frontend:** dashboard, filtros, gráficos simples.
- **Tablas:** lectura de las existentes.
- **Validaciones:** rango de fechas acotado; costos solo con permiso.
- **Aceptación:** los totales coinciden con ventas, caja y kardex del mismo período.
- **Resultado:** información de gestión.
- **Ajustes al implementar (2026-12-21):**
  - Permiso nuevo `reportes.ver`, solo para el administrador al inicio. Costos y utilidad exigen además `costos.ver`; el reporte de compras entero también.
  - Una devolución resta el día en que se hace, no el día de la venta, y a nombre de quien vendió. Así un período ya revisado no cambia.
  - Utilidad = venta sin impuestos menos costo promedio al vender. No descuenta gastos. Lo devuelto que no vuelve al stock sigue siendo costo.
  - El inventario se reconstruye desde el kardex, por lo que sirve para fechas pasadas.
  - Rango máximo de 366 días. Una fecha o filtro que no sirve se reemplaza por el inicial en vez de dar error.
  - Se puede ver una sucursal o todas las que el usuario tiene asignadas.
  - Cada reporte se descarga en Excel con `openspout/openspout`, con la misma consulta que la pantalla. La pantalla muestra hasta 200 filas.
  - El inicio muestra a cada usuario solo lo que podría ver en su propia pantalla. El cajero ve sus ventas, no las del negocio.
  - El reporte de comprobantes cuenta solo el entorno en uso (pruebas o producción).
  - Los índices nuevos por fecha no se midieron con mucho volumen: queda para la Fase 11.
- **Nuevo panel de inicio (2026-12-21):**
  - Filtros comunes en la URL: período (hoy, ayer, semana, mes, año o fechas), sucursal (solo entre las asignadas) y tipo de documento. Un valor que no sirve vuelve al inicial.
  - No hay filtro de empresa ni de moneda. El sistema maneja una sola empresa y solo soles, y no se inventan esos datos.
  - Las cifras salen de las mismas consultas de Reportes, ampliadas con filtro por documento y agrupación por hora, sucursal y documento. El panel y Reportes calculan igual.
  - Cada período se compara con el tramo equivalente anterior: ayer, la semana pasada, el mismo tramo del mes o del año pasado, o los días previos en un rango propio.
  - Se actualiza solo cada 30 s con una recarga parcial de Inertia, que trae solo el panel. Se pausa con la pestaña oculta y avisa si no hay conexión. No hay WebSockets: no existe un servidor de eventos y no hace falta para esta escala.
  - Gráficos con Recharts a través del componente Chart de shadcn/ui, en tonos del color principal. Recharts se carga solo en el inicio.

### Fase 11. Pruebas, seguridad y optimización
- **Objetivo:** confianza antes de operar.
- **Funcionalidades:** ninguna nueva.
- **Backend:** concurrencia, permisos, revisión de consultas, restauración de copias.
- **Frontend:** pruebas de extremo a extremo, accesibilidad, equipos modestos.
- **Tablas:** ajuste de índices.
- **Validaciones:** los escenarios de la sección 15.
- **Aceptación:** sin fallos críticos abiertos y restauración comprobada.
- **Resultado:** versión candidata.
- **Ajustes al implementar (2026-12-21):**
  - **Volumen:** medido con 5 000 productos, 110 000 ventas y 330 000 movimientos (un año de unas 300 ventas diarias). Se rehicieron la lista inicial del POS, la búsqueda de comprobantes, Fiados y los reportes de ventas e inventario, y se agregaron índices. Los reportes de un año completo son lo más lento: 2 a 3 segundos.
  - **Búsqueda de comprobantes:** usa un solo criterio según lo escrito: serie y número, número suelto (menos de 8 cifras) o cliente.
  - **Copias:** `respaldo:crear` (diaria, 02:00) y `respaldo:restaurar`, hechos con mysqldump porque `spatie/laravel-backup` exige PHP 8.4. Guía en `docs/RESPALDOS.md`. Falta elegir una carpeta fuera del servidor (Fase 12).
  - **Seguridad:** cabeceras contra incrustación en otras webs, y una prueba que falla si una ruta nueva queda sin permiso. Si cambia `APP_KEY`, las credenciales se vuelven a escribir en vez de bloquear la pantalla.
  - **Concurrencia:** boletas simultáneas no repiten ni saltan números.
  - **Accesibilidad:** revisión automática WCAG 2.1 AA de 23 pantallas, cinco formularios y el cobro. No sustituye una prueba con lector de pantalla.
  - Los recorridos de navegador se hicieron con guiones temporales que no forman parte del repositorio.

### Fase 12. Producción y despliegue
- **Objetivo:** salida controlada.
- **Funcionalidades:** carga inicial de productos, stock y deudas.
- **Backend:** HTTPS, worker supervisado, tareas programadas, copias diarias externas, monitoreo.
- **Frontend:** compilación final y prueba con impresora y lector reales.
- **Tablas:** todas, con datos reales.
- **Validaciones:** `APP_DEBUG=false`, certificado digital vigente, credenciales y series de producción, correlativo inicial correcto.
- **Aceptación:** primeros comprobantes reales aceptados y primera caja cuadrada.
- **Resultado:** bodega operando.
- **Avance (2026-12-21):** `php artisan sistema:revisar` comprueba lo que se pueda comprobar desde el sistema. Guía en `docs/DESPLIEGUE.md` y archivos de servidor en `deploy/`. Falta lo que depende del lugar de instalación y de los datos reales.
- **Registro de ventas (2026-12-21):** en Reportes, Comprobantes, *Registro de ventas*: una fila por comprobante con base gravada, IGV, exonerada, inafecta, IVAP e ICBPER tomados de lo enviado a la API. Anulados y rechazados en cero, notas de crédito en negativo. Es un Excel para el contador, no el archivo del PLE **[Contador]**.
- **Conteo físico (2026-12-21):** en Inventario, *Conteo físico*. Un conteo a la vez por sucursal, de todo o de una categoría. Cada línea guarda lo contado y el stock de ese momento; al aplicar se ajusta solo esa diferencia, así lo vendido durante el conteo no cuenta como faltante. Lo no contado queda igual.
- **Etiquetas con código de barras (2026-12-21):** en Productos, *Imprimir etiquetas* (o el atajo de cada fila). Code 128 con el código de fábrica o, si no hay, el interno, que el punto de venta ya reconoce. Rollos de 50 × 25, 40 × 30 y 60 × 40 mm, u hoja A4 de 24; precio opcional. Una presentación se etiqueta solo si tiene su propio código. Antes de imprimir se revisa que cada código quepa en el tamaño elegido. Comprobado leyendo las etiquetas con un lector independiente (ZXing) a 203 y 300 ppp.
- **Precios por cantidad (2026-12-21):** en la ficha del producto, hasta 4 tramos (desde N unidades, precio c/u). Rige el tramo más alto que alcanza la línea y se aplica a todas sus unidades; solo al vender en la unidad base (las presentaciones ya tienen su precio). Cada tramo debe ser más barato que el anterior y que el precio normal. El servidor calcula el precio con la misma regla que el carrito y rechaza el cobro si no coinciden. El POS muestra el precio aplicado y sugiere el siguiente tramo. Quedan en el historial del producto; la carga desde Excel no los toca.
- **Lotes y vencimientos (2026-12-22):** se activa por producto (*Controlar vencimiento*). Compras y entradas manuales piden la fecha (y un código de lote opcional). Los lotes son una parte del stock: nunca suman más que la existencia, y la diferencia es stock *sin fecha* (lo que había antes de activar el control). Una salida consume primero lo indicado (el lote que se da de baja, o los lotes de la compra que se anula), después lo sin fecha y al final el lote que vence primero. Cada movimiento del kardex guarda qué lotes creó o consumió, así devoluciones y transferencias recuperan sus fechas. *Inventario → Vencimientos* lista lo vencido y lo que vence en 30 días (`bodega.dias_por_vencer`), con baja por lote; el inicio muestra una tarjeta si hay alguno. `inventario:verificar` también comprueba que los lotes no superen el stock. No se bloquea la venta de lo vencido: el sistema no sabe qué unidad física se lleva el cliente.
- **Recordatorios de deudas (2026-12-22):** en *Fiados*, filtro de deuda vencida o que vence esta semana, y *Recordar* por cliente: un mensaje cordial con el detalle de lo que debe, editable, que se abre en WhatsApp con el enlace público `wa.me` (la persona decide si lo envía) o se copia. No se usa ninguna API de mensajería ni se guardan credenciales. Cada recordatorio se anota (quién, cuándo, cómo y cuánto debía) para ver el último y no insistir de más. *Estado de cuenta* imprimible en la ticketera. El inicio avisa a quien cobra si hay fiados vencidos. Solo se reconocen celulares del Perú (9 dígitos que empiezan en 9).
- **Fiados y vencimientos en Configuración (2026-12-22):** en *Fiados y vencimientos* se ajustan el plazo que se propone al fiar (30 días), desde cuántos días antes un lote aparece *por vencer* (30) y la plantilla del mensaje de cobro, con las marcas {cliente}, {negocio}, {deuda}, {vencido} y {detalle}. {deuda} es obligatoria. Dejaron de estar fijos en config/bodega.php.
- **Punto de venta rediseñado (2026-12-23):** catálogo en tarjetas o lista, con foto, precio, unidad, stock que descuenta lo ya puesto en el carrito, precio por cantidad y presentaciones. Categorías, «solo con stock» y carga por páginas de 30 al desplazarse. El comprobante se elige en el carrito; el desglose (subtotal sin IGV, IGV, ICBPER, descuentos) lo calcula el servidor con `LineaVenta`, igual que al cobrar, y solo informa. Cobro con métodos en botones, pago combinado, billetes y vuelto. En pantallas angostas, el carrito va en un panel y el total queda siempre abajo. La foto del producto es opcional: se sube en Productos y se guarda reducida a 480 px en WEBP con GD. No hay selector de moneda porque el sistema solo vende en soles, ni cambio de precio en la línea porque no existe esa regla: solo descuento con permiso.
- **Comprobante a la vista al cobrar (2026-12-23):** al terminar una venta con boleta o factura se abre el PDF que genera la API (A4 o ticket), con una barra flotante para descargar PDF, XML y CDR, imprimir, consultar a SUNAT, actualizar, ampliar y pasar a la siguiente venta. Los archivos se piden por `fetch` y se muestran desde la memoria del navegador; un fallo se ve en el visor sin abrir otra pestaña. La boleta elige entre envío individual y resumen diario, con la modalidad de la empresa por defecto. El estado ante SUNAT va aparte del de la venta y solo dice «Aceptado» con la respuesta de SUNAT: se distinguen aceptado con observaciones (las `notas` del CDR que entrega la API), pendiente de envío, pendiente de resumen diario, en procesamiento, rechazado, datos por corregir, anulado y error de comunicación. Cada archivo se ofrece solo si la API informa que lo tiene (`archivos` de su respuesta). Las boletas del resumen no tienen CDR propio: SUNAT responde al resumen, y así se explica.

- **Validación de comprobantes de proveedores (2026-12-22):** en el detalle de una compra, *Validar con SUNAT* llama a `GET /consultar-cpe` de la API con el RUC del proveedor, tipo, serie, número, fecha (dd/mm/aaaa) y total (`monto`). Solo facturas y boletas, de proveedores con RUC y series de hasta 4 caracteres. Se guarda lo que respondió (`compras.sunat`, JSON, y `sunat_consultada_at`) y solo se muestra «Válido en SUNAT» si `estado_cp` es 1 (aceptado) o 3 (autorizado, impreso); anulado, no existe y no autorizado van en rojo; sin `encontrado` no se guarda nada. Avisa si el RUC no está activo o el proveedor figura como no habido o no hallado (el efecto en el crédito fiscal lo decide el contador **[Contador]**). Es manual: no frena el registro de la compra. Requiere que la API tenga las credenciales de la Consulta Integrada CPE (Clave SOL), que solo existen en producción; si faltan, se explica cómo generarlas. Ruta `compras.sunat` con `throttle:20,1`.
- **Guías de remisión (2026-12-22):** en *Transferencias*, una transferencia en camino tiene la acción *Guía de remisión*. Se emite en la sucursal de origen con fecha de traslado, peso (escrito en cada guía), bultos, placa y conductor (DNI, nombres, apellidos y licencia); se proponen el vehículo y el conductor de la guía anterior. Se envía `POST /guias-remision` con motivo `04` (traslado entre establecimientos de la misma empresa: destinatario = RUC de la empresa), modalidad `02` (transporte privado), partida y llegada con dirección, ubigeo y código de local de cada sucursal, y los productos con lo enviado. Exige dirección y ubigeo en ambas sucursales y una serie `T` (tipo `09`) en el origen. Numeración local como en los comprobantes (`guias_remision`, clave de idempotencia por guía). Estados: *Por emitir* → *Enviada* → *Aceptada* o *Rechazada*; solo es *Aceptada* cuando `GET /guias-remision/{id}/estado` trae `aceptado`. Un 202 (aún sin ticket) se vuelve a consultar; un 409 (falló el primer envío) se reenvía con `POST /guias-remision/{id}/enviar`; sin respuesta se repite con la misma clave. Si la API rechaza los datos queda *Error en datos* y se corrige con el mismo número; si SUNAT la rechaza, se puede emitir otra con otro número. `facturacion:procesar` sigue las pendientes. PDF con `GET /guias-remision/{id}/pdf`. **Reparto (2026-12-24):** en *Ventas*, la acción *Guía de remisión* emite con motivo `01`: destinatario el cliente (DNI o RUC), llegada en su dirección, productos sin lo devuelto y la boleta o factura aceptada como `doc_relacionado`; en moto o auto va con el indicador `SUNAT_Envio_IndicadorTrasladoVehiculoM1L` y sin conductor. Fuera por ahora: transportista contratado (modalidad 01) y guía transportista.

- **Precios por sucursal (2026-12-22):** en Productos, el botón *Precios por sucursal* (solo con más de una sucursal activa y `productos.gestionar`) muestra una fila por unidad base y presentación y una columna por sucursal. Vacío, o igual al del catálogo, no se guarda: esa sucursal sigue el precio del catálogo, también cuando cambia. Tabla `precios_sucursal` (sucursal, producto, presentación opcional, precio), con un índice único sobre `presentacion_clave` (0 para la unidad base; columna normal porque MySQL no admite una calculada junto al borrado en cascada). `PreciosSucursal::aplicar` pone el precio en los modelos ya cargados, solo en memoria y sin marcarlos como cambiados; así el catálogo del POS, el desglose, el cobro, la cotización y las etiquetas usan el cálculo de siempre. Los precios por cantidad solo rigen si son más baratos que el precio vigente (`escalasVigentes`). Los cambios quedan en el historial del producto. La carga desde Excel no los toca.

- **Pedido sugerido (2026-12-22):** *Compras → Pedido sugerido*, por sucursal y calculado al abrir. Venta neta del kardex (ventas menos devoluciones) de los últimos 15, 30, 60 o 90 días → promedio diario; objetivo = promedio × días a cubrir (7, 15 o 30), nunca bajo el mínimo ni sobre el máximo; se pide objetivo − stock, redondeado hacia arriba a la presentación de la última compra (cajas, paquetes) o a enteros si la unidad no admite decimales. Proveedor, presentación y costo salen de la última compra no anulada del producto en cualquier sucursal (sin tabla nueva). Urgencia: agotado, se acaba en menos de 3 días, bajo el mínimo, reponer. El costo solo viaja con `costos.ver`. Al elegir un proveedor: copiar, imprimir en la ticketera (sin costos) o abrir WhatsApp con la lista. Permiso `compras.gestionar`.

- **Cotizaciones (2026-12-22):** documento interno, sin la API. En Vender, el botón *Guardar como cotización* guarda el carrito con los precios de ese momento, el cliente, una vigencia (3, 7, 15 o 30 días; hasta 90) y una nota; valida igual que una venta (cantidades, presentaciones, descuentos y su tope) con `ArmarLineas`, compartido con la venta. No mueve stock, caja ni comprobantes. *Ventas → Cotizaciones* las lista por sucursal (vigente, vencida, vendida, anulada; «vencida» se deduce de la fecha) con ver, imprimir en la ticketera, enviar por WhatsApp como texto, vender y anular (queda en la actividad). *Vender* la carga en el carrito con los **precios de hoy**: si el total cambió, el carrito lo avisa. Al cobrar, la venta lleva `cotizacion_id` y la marca vendida dentro de la misma transacción, con bloqueo: una cotización se vende una sola vez, en su sucursal y mientras está vigente.

- **Enviar el comprobante al cliente (2026-12-22):** botón *Enviar al cliente* en el visor del POS y en la lista de ventas. Solo para lo que ya vale: aceptado por SUNAT, o boleta del resumen diario; nunca rechazado, anulado o sin confirmar (`Comprobante::compartible()`). **WhatsApp:** abre `wa.me` con un mensaje editable y un enlace firmado (`/cpe/{id}`, `signed`, 90 días, 30 por minuto) que muestra el PDF A4 sin iniciar sesión; si después se anula, el enlace responde 410. La persona decide si lo envía. **Correo:** por la cola, con PDF y XML adjuntos pedidos a la API al enviarlo, 4 intentos; queda en la actividad, y el correo se guarda en el cliente solo si no tenía uno. Sin `MAIL_*` configurado no se ofrece, para no fingir un envío. Ninguna credencial pasa por el navegador.

- **Primer acceso y nuevo ingreso (2026-12-22):** sin ningún usuario, `/login` lleva a `/registro`, donde se crea el administrador principal (rol Administrador) y se entra. Con un usuario el registro se cierra: la página vuelve al login y el envío da 403, revisado otra vez dentro de una transacción con bloqueo para que dos registros a la vez no creen dos. Solo sin sesión y con 5 intentos por minuto. Login y registro usan un diseño en dos columnas: marca y ventajas a la izquierda, formulario a la derecha; en celular solo el formulario.

- **Una empresa, varias sucursales (2026-12-22):** el sistema será de una sola empresa con varias sucursales. Multiempresa queda en el código detrás de `MULTIEMPRESA` (apagado por defecto): Configuración › Empresa lleva directo a esa empresa, no se registra una segunda y la única no se puede desactivar, porque ninguna sucursal podría vender. En una instalación nueva se registra la primera desde la misma pantalla.

- **Tablas de datos (2026-12-22):** todas las tablas usan el mismo `DataTable` (`components/shared/data-table.tsx`, sobre TanStack Table): buscador, filtros y acciones en una sola barra, orden por columna, columnas a elegir y paginación numerada. Nunca hay desplazamiento horizontal: se mide lo que necesita cada columna y el ancho real del contenedor; entran las más importantes (la primera, las acciones, los importes) y las demás pasan al detalle de la fila, detrás de un «+». Las tablas paginadas ordenan en el servidor con `?orden=clave` o `?orden=-clave` (`App\Support\Orden`), solo por columnas de una lista; ordenar por costo exige el permiso de ver costos. Las tablas con todas sus filas buscan (sin tildes) y ordenan en el navegador. Los totales de Reportes van fijos al pie.

- **Ajustes al implementar la carga inicial (2026-12-21):**
  - Se carga desde Excel en Productos y en Clientes, con plantilla, hasta 1 000 filas por archivo (unos 20 segundos). El archivo se revisa entero antes de guardar: se guarda todo o nada, y no queda copia en el servidor.
  - Solo crea. Un producto o cliente ya registrado se señala con su fila, así que repetir un archivo no duplica stock ni deudas. A un cliente registrado sí se le puede agregar su deuda, una vez.
  - Las presentaciones, los servicios y el ICBPER se completan después en cada producto. El stock entra en la sucursal activa.
  - La deuda anterior se guarda en `ventas` con `es_deuda_anterior` y sin caja. Se cobra desde Fiados, y no cuenta en los reportes de venta. Si se cargó mal, se anula en Ventas mientras no tenga abonos.

El hosting debe permitir un worker permanente y cron.

---

## 15. Estrategia de pruebas

| Tipo | Cobertura |
|---|---|
| Unitarias | Impuestos, redondeos, conversiones, costo promedio, estados |
| Integración | Actions completas sobre MySQL real; SQLite no reproduce sus bloqueos |
| Funcionales | Cada pantalla y operación por HTTP |
| Contrato SUNAT | Payloads y respuestas contra los fixtures de beta |
| Emisión en beta | Suite manual, separada de la integración continua |
| Inventario y caja | Saldos contra la suma de movimientos |
| Concurrencia | Procesos simultáneos sobre el mismo stock, serie y caja |
| Permisos | Cada ruta sensible contra cada rol |
| Navegador | Vender, cobrar, cerrar caja |
| Recuperación | API caída, timeout, worker detenido, credencial inválida |

**Escenarios de bodega**

1. Venta de S/ 3.50 en efectivo con billete de S/ 20.
2. 0.350 kg de queso y venta de "S/ 2 de azúcar".
3. S/ 50 pagados con S/ 30 en Yape y S/ 20 en efectivo.
4. Fiado de S/ 45 con límite de S/ 40: se bloquea.
5. Compra de una caja de 24 y venta por unidad.
6. Factura con productos gravados, exonerados y bolsa.
7. Boleta de S/ 750 sin documento: se bloquea.
8. La API deja de responder durante diez ventas y luego vuelve: diez comprobantes, sin duplicados.
9. SUNAT rechaza una factura; se corrige y se acepta.
10. Devolución de 1 de 3 unidades con NC parcial.
11. Anulación de una boleta aceptada ayer.
12. Cierre con faltante de S/ 5.
13. Cajero que manipula el precio desde el navegador: el servidor lo ignora.
14. Producto con existencia 8 y mínimo 5: vender 4 se acepta y alerta; vender 9 se bloquea, también para el administrador.
15. Producto agotado en una sucursal y disponible en otra: el POS lo informa y no vende.
16. Transferencia de 10 unidades con 9 recibidas: la diferencia queda registrada.
17. Global en resumen y una boleta marcada como individual en el POS: solo esa se envía de inmediato.
18. APIsPERU responde HTTP 200 con `success: false`: se ofrece la carga manual.
19. Cambio de IGV con comprobantes sin emitir: se bloquea.

---

## 16. Riesgos y recomendaciones

| Riesgo | Prob. | Impacto | Mitigación |
|---|---|---|---|
| Contrato de la API incompleto | Alta | Alto | Verificación beta y cliente aislado tras una interfaz |
| Comprobante duplicado por timeout | Media | Alto | Estado `incierto`, correlativo local, consulta previa |
| Clasificación tributaria errónea | Media | Alto | Revisión del contador antes de producción |
| Worker detenido sin que nadie lo note | Media | Alto | Alerta por comprobantes antiguos en cola |
| Diferencias de redondeo | Media | Medio | Prueba V8 y alerta de descuadre |
| Dependencia de un único proveedor | Media | Alto | XML y CDR propios; interfaz reemplazable |
| Certificado vencido | Media | Alto | Aviso con 30 días, si `GET /empresa` entrega la fecha |
| Cupo del plan agotado | Media | Medio | Aviso al 80 % |
| Régimen o IGV mal elegido | Media | Alto | Advertencia, permiso, auditoría y validación del contador |
| Boletas sin resumen dentro del plazo | Media | Alto | Generación automática y alerta diaria |
| APIsPERU caída o sin cupo | Media | Bajo | Búsqueda local primero y carga manual |
| Stock inicial incorrecto | Alta | Medio | Conteo físico antes de iniciar |
| Pérdida de datos | Baja | Alto | Copia diaria externa y restauración probada |
| Crecimiento del alcance | Alta | Medio | Respetar la sección 17 |

**Recomendaciones inmediatas**
1. Conseguir la carpeta `documentacion/` que cita la colección (`README.md`, `04-Facturas.md`, `05-Boletas.md`). Podría cerrar varios vacíos.
2. Obtener credenciales de beta y un token de APIsPERU.
3. Definir régimen y clasificación de productos con el contador.
4. Mantener fuera de Git cualquier colección exportada con credenciales reales.

---

## 17. Priorización del MVP

| Prioridad | Funcionalidades |
|---|---|
| **Imprescindible** | Usuarios y roles, empresa, régimen e IGV, multisucursal y series, consulta DNI/RUC, transferencias, productos con tratamiento tributario, stock y kardex, POS con pago mixto, caja, clientes, fiado, boleta individual o por resumen, factura, NC, baja, anulación de boletas, descargas |
| **Importante** | Compras con costo promedio, proveedores, dashboard, reportes de ventas, utilidad y caja |
| **Deseable** | Lotes y vencimientos, importación Excel, registro de ventas en Excel |
| **Fuera** | Retenciones, percepciones, liquidaciones de compra, exportación (guías, SIRE y detracciones se hicieron después) |

**Hitos**
- **A, Fases 1 a 5, 7 y 8:** POS, stock y caja en prueba interna. No sustituye la emisión legal de comprobantes.
- **B, Fase 9:** emisión en beta. Con esto el MVP está completo.
- **C, Fases 6 y 10:** compras, utilidad y reportes.

Las Fases 11 y 12 se aplican antes de llevar cualquier hito a operación real.

Compras puede esperar al hito C porque los ingresos se cubren con entradas de inventario con costo.

---

## 18. Ampliaciones futuras

| Ampliación | Apoyo existente en la API |
|---|---|
| Precios distintos por sucursal | Ninguno. **Hecho (2026-12-22)** |
| Guías para reparto o traslado | `/guias-remision`. **Hecho**: traslados entre sucursales (2026-12-22) y reparto de ventas a clientes, en moto o auto con el indicador M1L (2026-12-24) |
| Conciliación de compras con SUNAT | `/sire/rce/*`. **Hecho (2026-12-24)**: propuesta del RCE frente a las compras registradas |
| Validación de facturas de proveedores | `/consultar-cpe`. **Hecho (2026-12-22)** |
| Cotizaciones | `/cotizaciones`, o interno. **Hecho (2026-12-22)**, interno |
| Impresión térmica directa y cajón de dinero | Ninguno. **Guía (2026-12-24)**: `--kiosk-printing` y cajón desde el controlador de la impresora |
| Balanza | Ninguno. **Hecho (2026-12-24)**: etiquetas EAN-13 de la balanza (prefijo 20 a 29, PLU y peso o precio) leídas en el POS |
| Envío del comprobante por correo o WhatsApp | Ninguno en la colección. **Hecho (2026-12-22)**, sin API de mensajería |
| Pedidos sugeridos por rotación | Ninguno. **Hecho (2026-12-22)** |
| Detracciones (SPOT) | `detraccion` en `POST /facturas`. **Hecho (2026-12-24)**: bien del catálogo 54 y porcentaje en cada producto, cuenta del Banco de la Nación en la empresa; la factura de más de S/ 700 la declara (tipo de operación 1001 y leyenda 2006 los pone la API) y, si se fía, la cuota excluye la detracción. Una factura, un solo bien sujeto. Monto sobre el total, a 2 decimales. Cómo registrar el depósito lo decide el contador **[Contador]** |
| POS sin conexión al servidor | Ninguno; exige rediseñar numeración y stock |

---

## 19. Multiempresa (2026-12-21)

Decisiones del propietario: las empresas **comparten catálogo**, y lo emitido **se protege**.

- **Relación.** Empresa → sucursales → series. Cada sucursal emite con el RUC, el régimen, la conexión a la API y la numeración de su empresa. Productos, clientes, proveedores y usuarios son comunes.
- **Datos.** La tabla `empresa` pasa a `empresas`, con RUC único y estado. `empresa_id` se agrega a sucursales, conexiones, series, comprobantes y resúmenes.
- **Gestión.** Todo está en Configuración, Empresas:
  - Datos y logo.
  - Facturación electrónica: conectar, abrir la cuenta (`POST /registro`), certificado, clave SOL, regenerar y recuperar credenciales.
  - Régimen y boletas.
  - Series.
  - Datos impresos.
- **Eliminar.**
  - Una empresa, sucursal o serie solo se elimina si nunca se usó. Si no, se desactiva.
  - Nunca se llama a `DELETE /empresa` de la API.
  - Desactivar una empresa desactiva sus sucursales, y siempre queda una sucursal activa.
- **API.**
  - Los cambios de sucursales y series se llevan a la API: `PUT`/`DELETE /sucursales/{id}` y `PUT /series/{id}`.
  - Los secretos (clave SOL, contraseña del certificado, API secret) no se guardan en el historial de llamadas ni llegan al navegador.
- **Límite de la API.** `PUT /empresa` ignora los valores vacíos, así que los mensajes del PDF y el webhook no se pueden borrar, solo reemplazar. La pantalla lo advierte.

---

## Siguiente paso

Plan aprobado por el propietario el 2026-12-21. Se inicia la Fase 1, y la verificación en beta en cuanto haya credenciales.
