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
| 1.1 | En Vender, cobra una **boleta** con «Envío individual» a «Cliente varios». | Se abre el PDF en 80 mm (o 58 mm). El estado pasa de «En procesamiento» a «Aceptado». XML y CDR se descargan. | ✅ 24/12/2026: B009-1 aceptada; PDF de la API en el visor. |
| 1.2 | Cobra una **factura** al cliente con RUC. | Igual que 1.1. Sin RUC, el sistema pide elegir cliente antes de cobrar. | ✅ F009-1 aceptada, S/ 27.20 igual en la API. |
| 1.3 | Cobra una **boleta** con «Resumen diario». | Estado «Pendiente de resumen». El CDR aparece desactivado, con la explicación de que el CDR es del resumen. | ✅ B009-2 pendiente de resumen; aceptada con el resumen (2.2). |
| 1.4 | En el visor, cambia a **A4** y vuelve al ticket; imprime. | El PDF cambia de formato y la impresión sale completa. | ✅ A4 de F009-6 correcto (descargado por `?formato=a4`); no se probó la impresora. |
| 1.5 | Vende con **pago mixto** (efectivo + Yape) y con **descuento** en una línea. | El total del PDF coincide con el del sistema, céntimo a céntimo. | ✅ B009-3 (efectivo + Yape, descuento S/ 0.80) aceptada; total S/ 13.50 igual al céntimo. |
| 1.6 | Vende un producto **exonerado**, una **bolsa con ICBPER** y uno **a granel** (kilos con decimales). | Aceptado. Revisa en el PDF el ICBPER y las cantidades. | ⚠️ B009-4 **rechazada** (2644): SUNAT no admite IVAP junto a otros productos. **Corregido**: ahora se avisa en el carrito y no se cobra así con boleta o factura. Por separado: B009-7 (exonerado, bolsa, granel) y B009-8 (arroz IVAP 1.25 kg) aceptadas. |
| 1.7 | Vende una boleta **al fiado**. | Aceptada. La deuda aparece en Fiados. | ✅ B009-5 fiada a DNI aceptada. |

## 2. Resumen diario

| # | Qué hacer | Qué debe pasar | Resultado |
|---|---|---|---|
| 2.1 | En Comprobantes, filtra «Esperan resumen» y pulsa «Resumen diario» › «Enviar resumen» con la fecha de hoy. | El resumen aparece en la tabla de resúmenes y pasa a «Aceptado». | ✅ RC-20261224-002 aceptado en el segundo intento. |
| 2.2 | Vuelve a la boleta de 1.3. | Su estado pasa a «Aceptado». | ✅ B009-2 pasó a «Aceptado». |

## 3. Devoluciones, notas de crédito y anulaciones

En Ventas › Historial de ventas, el botón «Devolver o anular» de cada venta.

| # | Qué hacer | Qué debe pasar | Resultado |
|---|---|---|---|
| 3.1 | Devuelve **toda** la factura de 1.2, el mismo día. | Se pide la **baja** a SUNAT y la factura queda «Anulado». | ✅ F009-3 completa: baja RA-20261224-001 aceptada, «Anulado». |
| 3.2 | Devuelve **toda** la boleta de 1.1. | La boleta se anula **por resumen diario** y queda «Anulado». | ✅ B009-1 anulada por el resumen RC-20261224-001, aceptado. |
| 3.3 | Devuelve **una parte** de otra factura (por ejemplo, 1 de 2 unidades). | Se emite una **nota de crédito** con serie FC01, aceptada, por el monto devuelto. | ✅ FC09-3 por S/ 4.20 aceptada. Además, F009-1 devuelta en dos partes: FC09-1 + FC09-2 suman exacto su total. |
| 3.4 | Devuelve una parte de una boleta. | Nota de crédito de boleta, con una serie que empiece con B (por ejemplo BC01). Si no existe, aparece «Falta una serie de nota de crédito que empiece con B en …»: créala en la pestaña «Series» y anota dónde viste el aviso. | ✅ BC09-1 por S/ 1.00 aceptada. |

## 4. Errores y recuperación

| # | Qué hacer | Qué debe pasar | Resultado |
|---|---|---|---|
| 4.1 | Si tienes un cliente con RUC en estado «BAJA» o «NO HABIDO», emítele una factura. | Si SUNAT la rechaza, no dice «Aceptado»: queda «Rechazado» o «Datos por corregir», con el mensaje de SUNAT. | Sin probar: no había un RUC en baja a mano. |
| 4.2 | Con el comprobante de 4.1, usa «Corregir y reenviar» en Comprobantes. | Tras corregir, se acepta. | Sin probar (depende de 4.1). |
| 4.3 | Desconecta el internet un momento y cobra una boleta. | La venta se guarda; el comprobante queda «Error de comunicación» o «Pendiente de envío», nunca «Aceptado». Al volver la conexión, «Enviar ahora» o el reintento automático lo envía. | Sin probar en beta; cubierto por las pruebas automáticas. |
| 4.4 | En el visor, pulsa el botón de actualizar mientras está «En procesamiento». | Consulta a SUNAT y muestra el estado real. | ✅ La consulta del estado resolvió los «En procesamiento» (resumen y guía). |

## 5. Varias sucursales (si las tienes)

| # | Qué hacer | Qué debe pasar | Resultado |
|---|---|---|---|
| 5.1 | Emite una boleta en cada sucursal, con su propia serie. | El PDF y el XML muestran la dirección y el código de cada local. | Sin probar: una sola sucursal. |
| 5.2 | Envía un resumen con boletas de las dos sucursales. | Un solo resumen de la empresa, aceptado. | Sin probar: una sola sucursal. |

## Extras probados (24/12/2026)

| Qué | Resultado |
|---|---|
| Factura con **detracción** (180 kg de azúcar, S/ 720, bien 001 al 10 %) | ✅ F009-6 aceptada; el PDF trae «Operación sujeta a detracción», el monto S/ 72.00, la cuenta y el neto pendiente S/ 648.00. |
| La misma, **fiada** | ✅ F009-7 aceptada; cuota de S/ 648.00 (total menos detracción). |
| Factura de S/ 680 del mismo bien | ✅ F009-3 y F009-4 sin detracción: no superan S/ 700. |
| **Guía de reparto** de una venta, en moto (M1L), sin conductor | ✅ T009-1 aceptada. |

Las pruebas se hicieron en una base de datos aparte, con la conexión beta de la empresa y series propias (F009, B009, FC09, BC09, T009), para no mover la numeración de F001 y B001. **Aviso:** la empresa de ejemplo de SUNAT (RUC 20161515648) la comparten otros sistemas en la API: F001 ya va en el 604 allí y aquí en el 31. Una factura F001 quedaría en «Datos por corregir» con «El número ya existe en la API»; nunca se da por aceptada.

## Al terminar

Envía esta tabla con los resultados. Lo que no coincida se corrige antes de la
Fase 12 (producción). Con todo en orden, se cambian la empresa y las series al
entorno de producción.
