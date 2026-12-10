# Sistema de Restaurante y Punto de Venta

Sistema para operar restaurante en República Dominicana: mesas, pedidos,
comandas de cocina/bar, caja, inventario por recetas y comprobantes fiscales
(NCF), preparado para facturación electrónica (e-CF).

Laravel 12 · PHP 8.2 · MySQL 8 · AdminLTE 3

## Instalación local

```bash
composer install
cp .env.example .env        # ajustar DB_* (MySQL, base "restaurante")
php artisan key:generate
php artisan migrate --seed
php artisan db:seed --class=DemoDataSeeder   # opcional: datos de demostración
php artisan serve
```

Para instalar en un servidor ver [DESPLIEGUE.md](DESPLIEGUE.md).

Usuarios iniciales en local (contraseña `1234`, cámbiala en producción;
fuera de local se toma de `ADMIN_DEFAULT_PASSWORD` o se genera una aleatoria):

| Usuario | Rol |
|---|---|
| admin@admin.com | Administrador |
| cajero@supermercado.local | Cajero |
| (crear desde Usuarios) | Mesero / Cocina |

Pruebas: `php artisan test`

## Restaurante

1. El administrador configura áreas/mesas, categorías, platos, recetas y modificadores.
2. El mesero abre una mesa o cuenta para llevar/delivery, agrega productos y envía la comanda.
3. Cocina/bar avanza cada producto a "Preparando" y "Listo".
4. Caja cobra la cuenta completa o selecciona cantidades para dividirla; la propina legal se calcula sobre la base sin ITBIS.
5. Se puede imprimir una pre-cuenta desde caja. Las comandas requieren integración con una impresora física antes de usar esa opción en producción.

La aplicación también conserva funciones heredadas de punto de venta e inventario
(compras, suplidores, kardex, cierres y reportes).

## Flujo de inventario y caja

1. **Administrador**: configura la empresa (RNC, NCF), crea las cajas
   (Caja 1, Caja 2...), categorías, productos y usuarios.
2. **Cajero**: inicia sesión → abre turno en una caja con su fondo →
   vende en el **Punto de Venta** → cierra turno con arqueo.
3. **Inventario**: registra compras a suplidores (con NCF del suplidor) y
   hace ajustes / conteos físicos. Cada movimiento queda en el kardex.

## Punto de venta

| Tecla / acción | Qué hace |
|---|---|
| Escanear | Agrega el producto (código de barras, código interno o etiqueta de balanza) |
| `3*7501234567890` | Agrega 3 unidades |
| Texto + Enter | Busca por nombre |
| `F2` | Buscar producto |
| `F4` | Buscar cliente |
| `F8` | Quitar el último producto |
| `F12` o Enter con el escáner vacío | Cobrar |

- Productos por **libra/kilo**: si no traen etiqueta de balanza, el sistema
  pide el peso.
- **Pagos mixtos**: efectivo, tarjeta, transferencia, cheque y crédito en una
  misma factura. Solo el efectivo da cambio.
- Los precios se guardan **con ITBIS incluido** (como en góndola); el sistema
  separa base e ITBIS por línea (18%, 16% o exento).
- Una venta **nunca se borra**: se anula (devuelve stock y dinero) y queda
  registrada para el reporte 608.

## Roles predeterminados

| Rol | Puede |
|---|---|
| Cajero | Vender, abrir/cerrar su turno, registrar clientes |
| Supervisor | Lo anterior + descuentos, anular, devoluciones, cobros a clientes, ver todos los turnos, gastos, reportes |
| Inventario | Productos, compras, suplidores, ajustes y kardex |
| Administrador | Todo |

Los permisos se pueden ajustar en *Roles y Permisos*.

El acceso a *Pedidos y mesas*, *Caja del restaurante*, *Cocina y bar* y
*Configuración* depende de los permisos de restaurante asignados a cada rol.

## Devoluciones y cuentas

- **Anular** solo aplica a una venta sin devoluciones ni abonos (error de caja
  del momento). Para todo lo demás se usa **Devolver**: emite nota de crédito
  B04 (o E34 si la factura era electrónica) que referencia el NCF original.
  Se puede devolver parcial, por producto y cantidad, e indicar si el producto
  vuelve al inventario o es merma.
- **Ventas a crédito**: el cliente necesita un límite de crédito (> 0). El POS
  valida el disponible. Los abonos se registran en *Cuentas por Cobrar* y se
  aplican a la factura indicada o a las más antiguas.
- **Compras a crédito**: se pagan en *Cuentas por Pagar*; el pago se reparte
  entre las compras pendientes más antiguas.

## Reportes DGII (606 / 607 / 608)

*Fiscal y reportes > Reportes DGII*: se elige el período y se descarga el TXT
(formato de envío) o CSV (para Excel / herramienta DGII).

- **607**: facturas con NCF del período (no anuladas) + notas de crédito, con
  el desglose por forma de pago.
- **606**: compras con NCF del suplidor y gastos con comprobante fiscal.
- **608**: comprobantes anulados con su tipo de anulación.

Antes del envío, el contador debe validar el archivo con la herramienta vigente
de la DGII.

## Facturación electrónica (e-CF)

Arquitectura con conectores intercambiables (`app/Services/Ecf`):

| Pieza | Función |
|---|---|
| `EcfPayloadBuilder` | Arma el documento con los campos del formato e-CF de la DGII (E31, E32, E34...) |
| `EcfProvider` | Contrato del PSFE: `send()` y `status()` |
| `SandboxProvider` | Simulado: acepta sin enviar a la DGII (demos y pruebas) |
| `HttpProvider` | API REST genérica; **adaptar rutas y estados al PSFE elegido** |
| `EcfService` | Envío, reintentos, contingencia, URL de consulta y QR (SVG local) |

Flujo: la venta se guarda → se envía después de responder al cajero → el ticket
espera el código de seguridad y el QR → si no hay conexión queda en
**contingencia** y `php artisan ecf:process` (programado cada minuto) lo
reintenta y consulta los que están en proceso. Monitor en
*Facturación Electrónica*.

Activar: *Empresa* > emisor electrónico + conector/ambiente/URL/clave del PSFE,
y registrar los rangos E31/E32/E34 en *Comprobantes (NCF)*.

## Otras herramientas

- **Importar productos** desde Excel (CSV) con plantilla descargable.
- **Cierre de caja** imprimible (Z) y corte parcial (X).
- **Reporte de ventas** por producto, categoría, cajero, día o forma de pago.
- **Valor del inventario** a costo y a precio de venta.
- **Respaldos** de la base de datos con descarga (*Administración > Respaldos*).
- Usuarios con historial se **desactivan** en lugar de borrarse.

## Configuración

En *Empresa*: NCF / e-CF y PSFE, permitir vender sin existencia, y formato de
las etiquetas de balanza (con probador).

En `.env` (`config/pos.php`):

| Variable | Por defecto | Descripción |
|---|---|---|
| `POS_FINAL_CONSUMER_ID_THRESHOLD` | `250000` | Monto desde el cual una factura de consumo exige RNC/cédula |
| `POS_INVOICE_PREFIX` | `FAC-` | Prefijo del número interno de factura |
| `ECF_MAX_ATTEMPTS` | `20` | Reintentos automáticos de un e-CF antes de requerir revisión manual |
| `ECF_SANDBOX_OFFLINE` | `false` | Simula falta de conexión en el sandbox (probar contingencia) |
| `MYSQLDUMP_PATH` | vacío | Ruta de mysqldump para respaldos |

## Pendiente para producción

- Elegir el PSFE y adaptar `HttpProvider` a su API (o crear un conector propio).
- Pruebas en el ambiente de certificación de la DGII con el PSFE.
- Validar los TXT 606/607/608 con el contador y la herramienta de la DGII.
