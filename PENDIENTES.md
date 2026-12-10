# Restaurante: estado y pendientes

Proyecto creado el 2026-11-19 a partir de una copia de SUPERMERCADO (rama `facturacion-electronica`).
Base de datos: `restaurante` (MySQL de Laragon). Pruebas: `php artisan test` (146 en verde).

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

1. Pantalla del mesero (celular o tablet): flujo base listo (mesas, menú, modificadores y envío); falta pulir UX móvil y acciones posteriores.
2. Pantalla de cocina y bar: pantalla, estados y actualización automática listos; falta conectar impresión física.
3. Caja del restaurante: cuentas abiertas, división con total recalculado, propina, NCF, pagos y pre-cuenta imprimible listos.
4. Configuración: creación de áreas/mesas/grupos/opciones, asignación de modificadores a platos y guardado de recetas listos; faltan edición y desactivación de estos registros.
5. Ticket, PDF y detalle de venta muestran la propina legal.
6. Nota de crédito: determinar con la contable cómo devolver la parte proporcional de propina y reflejarla correctamente en el e-CF.
7. Para llevar y delivery; reportes por mesero (ventas y propinas).
8. Quitar lo que no aplica del supermercado (balanza, presentaciones) del menú.
9. Confirmar con la contable cómo va la propina en el e-CF (impuesto adicional 001) y en notas de crédito.
10. Subir a GitHub (repositorio `restaurante`, pendiente de que el dueño lo cree).
