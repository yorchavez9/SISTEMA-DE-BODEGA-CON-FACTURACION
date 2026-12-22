# Anexo A. Inventario completo de endpoints

Extraído automáticamente de la colección Postman: 352 peticiones, 229 combinaciones únicas de método y ruta. Los ID de ejemplo se normalizaron a `{id}`. Las rutas parten de `base_url` (`.../api/v1`), salvo las marcadas `(base_api)`, que parten de `.../api`.

Cada endpoint figura en la primera carpeta donde aparece. Por eso faltan carpetas que solo repiten rutas (02 y 13).

**01. Configuración inicial**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/registro` | — | 1 |
| GET | `/planes` | — | 1 |
| GET | `/empresa` | — | 3 |
| PUT | `/empresa` | — | 6 |
| POST | `/empresa/logo` | — | 1 |
| POST | `/empresa/certificado` | — | 1 |
| GET | `/empresa/credenciales` | — | 1 |
| POST | `/empresa/credenciales/regenerar` | — | 1 |
| DELETE | `/empresa` | — | 1 |
| POST | `/credenciales/recuperar` | — | 1 |
| POST | `/credenciales/recuperar/verificar` | — | 1 |

**Sucursales (CRUD)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/sucursales` | — | 2 |
| GET | `/sucursales` | — | 1 |
| GET | `/sucursales/{id}` | — | 1 |
| PUT | `/sucursales/{id}` | — | 1 |
| DELETE | `/sucursales/{id}` | — | 1 |

**Series (CRUD)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/series` | — | 1 |
| GET | `/series` | — | 1 |
| GET | `/series/{id}` | — | 1 |
| PUT | `/series/{id}` | — | 1 |
| POST | `/series/init-defaults` | — | 1 |
| DELETE | `/series/{id}` | — | 1 |

**Clientes (CRUD)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/clientes` | — | 2 |
| GET | `/clientes` | `buscar` | 2 |
| GET | `/clientes/{id}` | — | 1 |
| PUT | `/clientes/{id}` | — | 1 |
| DELETE | `/clientes/{id}` | — | 1 |
| GET | `/buscar-documento` | `tipo`, `numero` | 1 |

**03. Suscripción y planes**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| GET | `/suscripcion` | — | 1 |
| POST | `/suscripcion` | — | 2 |
| PUT | `/suscripcion/cambiar-plan` | — | 1 |
| PUT | `/suscripcion/cancelar` | — | 1 |
| GET | `/suscripcion/pagos` | — | 1 |
| GET | `/suscripcion/uso` | — | 1 |

**04. Facturas (Tipo 01)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/facturas` | — | 23 |
| POST | `/facturas/{id}/enviar` | — | 2 |
| POST | `/facturas/enviar-pendientes` | — | 1 |
| POST | `/facturas/{id}/reenviar` | — | 1 |
| POST | `/facturas/{id}/pagos` | — | 2 |
| GET | `/facturas` | `sucursal_id`, `por_pagina`, `con`, `sunat_status`, `serie`, `correlativo` | 4 |
| GET | `/facturas/{id}` | — | 1 |
| PUT | `/facturas/{id}` | — | 3 |
| GET | `/facturas/{id}/xml` | — | 1 |
| GET | `/facturas/{id}/cdr` | — | 1 |
| GET | `/facturas/{id}/pdf` | `formato`, `format` | 4 |
| GET | `/facturas/{id}/pagos` | — | 1 |
| DELETE | `/facturas/{id}/pagos/{pago_id}` | — | 1 |
| POST | `/facturas/masivo` | — | 1 |

**05. Boletas (Tipo 03)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/boletas` | — | 8 |
| GET | `/boletas` | `por_pagina`, `sunat_status` | 2 |
| GET | `/boletas/{id}` | — | 1 |
| PUT | `/boletas/{id}` | — | 2 |
| DELETE | `/boletas/{id}` | — | 1 |
| GET | `/boletas/{id}/xml` | — | 1 |
| GET | `/boletas/{id}/cdr` | — | 1 |
| GET | `/boletas/{id}/pdf` | `format` | 2 |
| POST | `/boletas/{id}/enviar` | — | 2 |
| POST | `/boletas/{id}/reenviar` | — | 1 |
| POST | `/boletas/{id}/pagos` | — | 1 |
| GET | `/boletas/{id}/pagos` | — | 1 |
| DELETE | `/boletas/{id}/pagos/{pago_id}` | — | 1 |

**06. Notas de Crédito (Tipo 07)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/notas-credito` | — | 6 |
| POST | `/notas-credito/{id}/enviar` | — | 2 |
| POST | `/notas-credito/{id}/reenviar` | — | 1 |
| GET | `/notas-credito` | `por_pagina`, `serie` | 2 |
| GET | `/notas-credito/{id}` | — | 1 |
| PUT | `/notas-credito/{id}` | — | 2 |
| GET | `/notas-credito/{id}/xml` | — | 1 |
| GET | `/notas-credito/{id}/cdr` | — | 1 |
| GET | `/notas-credito/{id}/pdf` | `format` | 1 |

**07. Notas de Débito (Tipo 08)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/notas-debito` | — | 5 |
| POST | `/notas-debito/{id}/enviar` | — | 2 |
| POST | `/notas-debito/{id}/reenviar` | — | 1 |
| GET | `/notas-debito` | `por_pagina` | 1 |
| GET | `/notas-debito/{id}` | — | 1 |
| PUT | `/notas-debito/{id}` | — | 2 |
| GET | `/notas-debito/{id}/xml` | — | 1 |
| GET | `/notas-debito/{id}/cdr` | — | 1 |
| GET | `/notas-debito/{id}/pdf` | `format` | 1 |

**08. Resumen Diario (RC)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/resumenes` | — | 3 |
| GET | `/resumenes` | `por_pagina`, `mes`, `tipo` | 3 |
| GET | `/resumenes/{id}/estado` | — | 1 |
| GET | `/resumenes/{id}/xml` | — | 1 |
| GET | `/resumenes/{id}/cdr` | — | 1 |
| POST | `/resumenes/{id}/enviar` | — | 2 |

**09. Comunicación de Baja (RA / RR)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/anulaciones` | — | 4 |
| GET | `/anulaciones` | `por_pagina`, `estado` | 2 |
| GET | `/anulaciones/{id}` | — | 1 |
| GET | `/anulaciones/{id}/estado` | — | 1 |
| GET | `/anulaciones/{id}/xml` | — | 1 |
| GET | `/anulaciones/{id}/cdr` | — | 1 |
| POST | `/anulaciones/{id}/enviar` | — | 2 |

**10. Guía Remisión Remitente (Tipo 09)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/guias-remision` | — | 7 |
| POST | `/guias-remision/{id}/enviar` | — | 3 |
| GET | `/guias-remision` | `por_pagina`, `sunat_status`, `tipo_documento` | 3 |
| PUT | `/guias-remision/{id}` | — | 2 |
| GET | `/guias-remision/{id}/xml` | — | 2 |
| GET | `/guias-remision/{id}/cdr` | — | 2 |
| GET | `/guias-remision/{id}/pdf` | `format` | 2 |
| GET | `/guias-remision/{id}/estado` | — | 2 |

**11. Guía Remisión Transportista (Tipo 31)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/guias-remision-transportista` | — | 6 |
| GET | `/guias-remision/{id}` | — | 1 |

**12. Envío Manual a SUNAT**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/retenciones/{id}/enviar` | — | 2 |
| POST | `/percepciones/{id}/enviar` | — | 2 |

**14. Consultar CPE / CDR**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| GET | `/sunat/estado` | — | 1 |
| GET | `/consultar-cpe` | `ruc_emisor`, `tipo_doc` (01, 03, 04, 07, 08, R1, R7), `serie` (hasta 4), `correlativo`, `fecha_emision` (dd/mm/aaaa), `monto`. Verificado en el código de la API: el campo es `monto`, no `monto_total`. Responde `encontrado`, `estado_cp`, `estado_ruc`, `cond_domi_ruc` (con sus descripciones) y `observaciones`. Usa credenciales de la Consulta Integrada CPE de SUNAT guardadas en la API; solo existe en producción | 4 |
| POST | `/consultar-cdr` | — | 1 |
| GET | `/comprobantes/exportar-zip` | `fecha_desde`, `fecha_hasta`, `documentos` | 1 |

**15. Panel de Control**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| GET | `/panel` | — | 1 |
| GET | `/panel/indicadores` | — | 1 |
| GET | `/panel/estado-sunat` | — | 1 |
| GET | `/panel/cobranzas` | — | 1 |
| GET | `/panel/ventas-mensuales` | — | 1 |
| GET | `/panel/por-sucursal` | — | 1 |
| GET | `/panel/por-moneda` | — | 1 |
| GET | `/panel/clientes` | — | 1 |
| GET | `/panel/productos` | — | 1 |
| GET | `/panel/documentos-recientes` | — | 1 |
| GET | `/panel/alertas` | — | 1 |

**16. Reportes**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| GET | `/reportes/registro-ventas` | `fecha_desde`, `fecha_hasta`, `formato`, `tipos[]`, `estado_sunat` | 3 |
| GET | `/reportes/ventas-consolidado` | `fecha_desde`, `fecha_hasta` | 1 |
| GET | `/reportes/notas` | `fecha_desde`, `fecha_hasta` | 1 |
| GET | `/reportes/cobranzas` | `fecha_desde`, `fecha_hasta` | 1 |
| GET | `/reportes/documentos-internos` | `fecha_desde`, `fecha_hasta` | 1 |
| GET | `/reportes/por-cliente` | `fecha_desde`, `fecha_hasta`, `client_num_doc` | 1 |
| GET | `/reportes/por-sucursal` | `fecha_desde`, `fecha_hasta` | 1 |

**17. SIRE (Registro de Compras)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/sire/activar` | — | 1 |
| POST | `/sire/desactivar` | — | 1 |
| GET | `/sire/periodos` | — | 1 |
| GET | `/sire/rce/{periodo}/propuesta` | — | 1 |
| GET | `/sire/rce/{periodo}/resumen` | — | 1 |
| GET | `/sire/rce/constancia` | `periodo` | 1 |
| POST | `/sire/rce/{periodo}/aceptar-propuesta` | — | 1 |
| POST | `/sire/rce/{periodo}/registrar-preliminar` | — | 1 |
| GET | `/sire/rce/{periodo}/comprobantes` | — | 1 |
| GET | `/sire/rce/{periodo}/comprobantes/{id}` | — | 1 |
| GET | `/sire/tickets` | — | 1 |
| GET | `/sire/tickets/{ticket}` | — | 1 |
| POST | `/sire/tickets/{ticket}/refrescar` | — | 1 |
| GET | `/sire/tickets/{ticket}/archivo` | — | 1 |
| POST | `/sire/rce/{periodo}/reemplazar-propuesta` | — | 2 |
| POST | `/sire/rce/{periodo}/no-domiciliados` | — | 1 |
| POST | `/sire/rce/{periodo}/complementar-propuesta` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/actual/cargar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/actual/enviar` | — | 1 |
| GET | `/sire/rce/{periodo}/ajustes-posteriores/actual/descargar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/actual/eliminar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/no-domiciliados/cargar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/no-domiciliados/enviar` | — | 1 |
| GET | `/sire/rce/{periodo}/ajustes-posteriores/no-domiciliados/descargar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/no-domiciliados/eliminar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores/cargar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores/enviar` | — | 1 |
| GET | `/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores/descargar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores/eliminar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores-nd/cargar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores-nd/enviar` | — | 1 |
| GET | `/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores-nd/descargar` | — | 1 |
| POST | `/sire/rce/{periodo}/ajustes-posteriores/periodos-anteriores-nd/eliminar` | — | 1 |
| GET | `/sire/rce/{periodo}/reconciliar` | — | 1 |
| POST | `/sire/rce/{periodo}/reconciliar-async` | — | 1 |
| GET | `/sire/rce/{periodo}/reconciliaciones` | — | 1 |
| GET | `/sire/rce/reconciliaciones/{id}` | — | 1 |

**18. Retenciones (Tipo 20)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/retenciones` | — | 3 |
| GET | `/retenciones` | `per_page`, `proveedor_num_doc` | 2 |
| GET | `/retenciones/{id}` | — | 1 |
| GET | `/retenciones/{id}/xml` | — | 1 |
| GET | `/retenciones/{id}/cdr` | — | 1 |
| GET | `/retenciones/{id}/pdf` | `format` | 4 |

**19. Percepciones (Tipo 40)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/percepciones` | — | 3 |
| GET | `/percepciones` | `per_page`, `cliente_num_doc` | 2 |
| GET | `/percepciones/{id}` | — | 1 |
| GET | `/percepciones/{id}/xml` | — | 1 |
| GET | `/percepciones/{id}/cdr` | — | 1 |
| GET | `/percepciones/{id}/pdf` | `format` | 4 |

**20. Reversión (RR)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/reversiones` | — | 4 |

**21. Cotizaciones (interno)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/cotizaciones` | — | 1 |
| GET | `/cotizaciones` | `por_pagina`, `estado` | 2 |
| GET | `/cotizaciones/{id}` | — | 1 |
| PUT | `/cotizaciones/{id}` | — | 1 |
| PUT | `/cotizaciones/{id}/estado` | — | 1 |
| GET | `/cotizaciones/{id}/pdf` | `format` | 1 |

**22. Notas de Venta (interno)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/notas-venta` | — | 1 |
| GET | `/notas-venta` | `por_pagina` | 1 |
| GET | `/notas-venta/{id}` | — | 1 |
| PUT | `/notas-venta/{id}` | — | 1 |
| GET | `/notas-venta/{id}/pdf` | `format` | 1 |
| POST | `/notas-venta/{id}/pagos` | — | 1 |
| GET | `/notas-venta/{id}/pagos` | — | 1 |
| DELETE | `/notas-venta/{id}/pagos/{pago_id}` | — | 1 |

**23. Catálogos: productos y ubigeo**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| GET | `/catalogos/ubigeo/regiones` | — | 1 |
| GET | `/catalogos/ubigeo/provincias` | `region_id` | 1 |
| GET | `/catalogos/ubigeo/distritos` | `provincia_id` | 1 |
| GET | `/catalogos/producto-sunat` | `q` | 2 |
| GET | `/catalogos/producto-sunat/{codigo}` | — | 1 |
| GET | `/catalogos/producto-sunat/segmentos` | — | 1 |
| GET | `/catalogos/producto-sunat/familias` | `segmento` | 1 |
| GET | `/catalogos/producto-sunat/clases` | `familia` | 1 |
| GET | `/catalogos/producto-sunat/productos` | `clase` | 1 |

**24. Liquidaciones de Compra (Tipo 04)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `/liquidaciones-compra` | — | 1 |
| GET | `/liquidaciones-compra` | `sunat_status`, `fecha_desde`, `fecha_hasta` | 1 |
| GET | `/liquidaciones-compra/{id}` | — | 1 |
| POST | `/liquidaciones-compra/{id}/enviar` | — | 1 |
| POST | `/liquidaciones-compra/{id}/reenviar` | — | 1 |
| GET | `/liquidaciones-compra/{id}/xml` | — | 1 |
| GET | `/liquidaciones-compra/{id}/cdr` | — | 1 |
| GET | `/liquidaciones-compra/{id}/pdf` | `formato` | 1 |
| POST | `/liquidaciones-compra/{id}/pagos` | — | 1 |
| GET | `/liquidaciones-compra/{id}/pagos` | — | 1 |
| DELETE | `/liquidaciones-compra/{id}/pagos/{pago_id}` | — | 1 |
| POST | `/liquidaciones-compra/{id}/reversion` | — | 1 |
| GET | `/liquidaciones-compra/reporte-retenciones` | `periodo` | 1 |

**25. Alias /sunat (compatibilidad)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| POST | `(base_api)/sunat/facturas` | — | 1 |
| GET | `(base_api)/sunat/facturas` | — | 1 |
| GET | `(base_api)/sunat/facturas/{id}/xml` | — | 1 |
| GET | `(base_api)/sunat/facturas/{id}/pdf` | — | 1 |
| POST | `(base_api)/sunat/facturas/{id}/anular` | — | 1 |
| POST | `(base_api)/sunat/boletas` | — | 1 |
| GET | `(base_api)/sunat/boletas` | — | 1 |
| GET | `(base_api)/sunat/boletas/{id}/xml` | — | 1 |
| GET | `(base_api)/sunat/boletas/{id}/pdf` | — | 1 |
| POST | `(base_api)/sunat/boletas/{id}/anular` | — | 1 |
| GET | `(base_api)/sunat/configuracion` | — | 1 |
| POST | `(base_api)/sunat/configuracion` | — | 1 |

**26. Internas / diagnóstico (no para clientes)**

| Método | Ruta | Query vista en ejemplos | Ejemplos |
|---|---|---|---|
| GET | `(base_api)/health` | — | 1 |
| GET | `(base_api)/debug/lookup` | — | 1 |
| POST | `(base_api)/bridge/auth` | — | 1 |
| POST | `(base_api)/bridge/provision` | — | 1 |
| DELETE | `(base_api)/bridge/tenant` | — | 1 |
