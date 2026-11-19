# Restaurante: estado y pendientes

Proyecto creado el 2026-11-19 a partir de una copia de SUPERMERCADO (rama `facturacion-electronica`).
Base de datos: `restaurante` (MySQL de Laragon). Pruebas: `php artisan test` (142 en verde).

## Hecho (lógica, con pruebas en `tests/Feature/RestaurantOrderTest.php`)

- Menú: estación por categoría o producto (`kitchen` / `bar` / `none`); tipo de producto (`dish` / `direct` / `ingredient`).
- Recetas (`recipe_items`) y modificadores (`modifier_groups`, `modifiers`; mínimo y máximo por grupo; precio; insumo).
- Salón: `dining_areas`, `dining_tables`.
- Pedidos: `App\Services\OrderService`. Abrir, agregar, enviar (una comanda `kitchen_tickets` por estación), cambiar estados, anular (con permiso y motivo), mover, juntar, cancelar.
- Cobro: `App\Services\OrderBillingService`. Previsualizar y cobrar, completo o dividido por línea y cantidad. Usa `SaleService::createForOrder`.
- Propina legal: `sales.service_charge`, % en `company_settings.service_charge_rate`. En el e-CF va como impuesto adicional 001 y en el 607 en la columna "Monto Propina Legal".
- Inventario: `company_settings.inventory_mode` = `none` (solo vender) o `recipes`. Ver `InventoryService::consumeSale` y `reverseSale`.
- Roles: Mesero, Cocina; permisos `orders.*`, `kitchen.view`, `dining.manage`.

## Pendiente

1. Pantalla del mesero (celular o tablet): plano de mesas, menú con modificadores, enviar a cocina.
2. Pantalla de cocina y bar: comandas con actualización automática; impresión automática si `kitchen_output` / `bar_output` = `printer` o `both`.
3. Caja del restaurante: cuentas abiertas, dividir, propina, NCF, pagos; pre-cuenta impresa.
4. Configuración: CRUD de áreas y mesas, modificadores, recetas en el producto; opciones de restaurante en Empresa.
5. Ticket y factura: mostrar la propina legal.
6. Nota de crédito: devolver la parte de la propina.
7. Para llevar y delivery; reportes por mesero (ventas y propinas).
8. Quitar lo que no aplica del supermercado (balanza, presentaciones) del menú.
9. Confirmar con la contable cómo va la propina en el e-CF (impuesto adicional 001).
10. Subir a GitHub (repositorio `restaurante`, pendiente de que el dueño lo cree).
