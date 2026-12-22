# Pruebas de facturación en beta

Para confirmar, con la API real y en el entorno **beta** de SUNAT, que todo el
ciclo de comprobantes funciona antes de pasar a producción. En beta nada tiene
valor legal: se puede emitir y anular sin consecuencias.

**Antes de empezar**

- En Configuración › Empresas › tu empresa, pestaña «Facturación electrónica»:
  la conexión probada y en entorno beta. En la pestaña «Series»: F001, B001 y
  FC01 traídas de la API con «Traer de la API».
- Una caja abierta en Caja.
- Un cliente con RUC válido (para facturas) y otro con DNI.
- Anota en la columna «Resultado» lo que veas. Si algo no coincide con lo
  esperado, copia el mensaje exacto y el número del comprobante.

## 1. Emisión

| # | Qué hacer | Qué debe pasar | Resultado |
|---|---|---|---|
| 1.1 | En Vender, cobra una **boleta** con «Envío individual» a «Cliente varios». | Se abre el PDF en 80 mm (o 58 mm). El estado pasa de «En procesamiento» a «Aceptado». XML y CDR se descargan. | |
| 1.2 | Cobra una **factura** al cliente con RUC. | Igual que 1.1. Sin RUC, el sistema pide elegir cliente antes de cobrar. | |
| 1.3 | Cobra una **boleta** con «Resumen diario». | Estado «Pendiente de resumen». El CDR aparece desactivado, con la explicación de que el CDR es del resumen. | |
| 1.4 | En el visor, cambia a **A4** y vuelve al ticket; imprime. | El PDF cambia de formato y la impresión sale completa. | |
| 1.5 | Vende con **pago mixto** (efectivo + Yape) y con **descuento** en una línea. | El total del PDF coincide con el del sistema, céntimo a céntimo. | |
| 1.6 | Vende un producto **exonerado**, una **bolsa con ICBPER** y uno **a granel** (kilos con decimales). | Aceptado. Revisa en el PDF el ICBPER y las cantidades. | |
| 1.7 | Vende una boleta **al fiado**. | Aceptada. La deuda aparece en Fiados. | |

## 2. Resumen diario

| # | Qué hacer | Qué debe pasar | Resultado |
|---|---|---|---|
| 2.1 | En Comprobantes, filtra «Esperan resumen» y pulsa «Resumen diario» › «Enviar resumen» con la fecha de hoy. | El resumen aparece en la tabla de resúmenes y pasa a «Aceptado». | |
| 2.2 | Vuelve a la boleta de 1.3. | Su estado pasa a «Aceptado». | |

## 3. Devoluciones, notas de crédito y anulaciones

En Ventas › Historial de ventas, el botón «Devolver o anular» de cada venta.

| # | Qué hacer | Qué debe pasar | Resultado |
|---|---|---|---|
| 3.1 | Devuelve **toda** la factura de 1.2, el mismo día. | Se pide la **baja** a SUNAT y la factura queda «Anulado». | |
| 3.2 | Devuelve **toda** la boleta de 1.1. | La boleta se anula **por resumen diario** y queda «Anulado». | |
| 3.3 | Devuelve **una parte** de otra factura (por ejemplo, 1 de 2 unidades). | Se emite una **nota de crédito** con serie FC01, aceptada, por el monto devuelto. | |
| 3.4 | Devuelve una parte de una boleta. | Nota de crédito de boleta, con una serie que empiece con B (por ejemplo BC01). Si no existe, aparece «Falta una serie de nota de crédito que empiece con B en …»: créala en la pestaña «Series» y anota dónde viste el aviso. | |

## 4. Errores y recuperación

| # | Qué hacer | Qué debe pasar | Resultado |
|---|---|---|---|
| 4.1 | Si tienes un cliente con RUC en estado «BAJA» o «NO HABIDO», emítele una factura. | Si SUNAT la rechaza, no dice «Aceptado»: queda «Rechazado» o «Datos por corregir», con el mensaje de SUNAT. | |
| 4.2 | Con el comprobante de 4.1, usa «Corregir y reenviar» en Comprobantes. | Tras corregir, se acepta. | |
| 4.3 | Desconecta el internet un momento y cobra una boleta. | La venta se guarda; el comprobante queda «Error de comunicación» o «Pendiente de envío», nunca «Aceptado». Al volver la conexión, «Enviar ahora» o el reintento automático lo envía. | |
| 4.4 | En el visor, pulsa el botón de actualizar mientras está «En procesamiento». | Consulta a SUNAT y muestra el estado real. | |

## 5. Varias sucursales (si las tienes)

| # | Qué hacer | Qué debe pasar | Resultado |
|---|---|---|---|
| 5.1 | Emite una boleta en cada sucursal, con su propia serie. | El PDF y el XML muestran la dirección y el código de cada local. | |
| 5.2 | Envía un resumen con boletas de las dos sucursales. | Un solo resumen de la empresa, aceptado. | |

## Al terminar

Envía esta tabla con los resultados. Lo que no coincida se corrige antes de la
Fase 12 (producción). Con todo en orden, se cambian la empresa y las series al
entorno de producción.
