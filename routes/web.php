<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\{
    ActivityLogController,
    BackupController,
    CashRegisterController,
    CashSessionController,
    CompanySettingController,
    CreditNoteController,
    CustomerController,
    DashboardController,
    ExpenseCategoryController,
    ExpenseController,
    InventoryAdjustmentController,
    InventoryMovementController,
    KitchenController,
    RestaurantCashierController,
    RestaurantConfigurationController,
    NcfSequenceController,
    NotificationController,
    PayableController,
    PosController,
    ProductCategoryController,
    ProductController,
    ProfileController,
    PurchaseController,
    ReceivableController,
    ReportController,
    RestaurantOrderController,
    RoleController,
    SaleController,
    SupplierController,
    UserController
};

Route::get('/', fn () => redirect('/login'));

Route::middleware(['auth'])->group(function () {

    Route::get('/notifications/data', [NotificationController::class, 'data'])->name('notifications.data');

    // Sin middleware de permiso: el controlador redirige a cajeros a su turno
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    /* ---------------- Perfil ---------------- */
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    /* ---------------- Punto de venta ---------------- */
    Route::middleware('permission:sales.create')->prefix('pos')->name('pos.')->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');
        Route::get('/lookup', [PosController::class, 'lookup'])->name('lookup');
        Route::get('/search', [PosController::class, 'search'])->name('search');
        Route::get('/customers', [PosController::class, 'customers'])->name('customers');
        Route::post('/customers', [PosController::class, 'storeCustomer'])
            ->middleware('permission:customers.manage')->name('customers.store');
        Route::post('/quote', [PosController::class, 'quote'])->name('quote');
        Route::post('/quotes', [PosController::class, 'storeQuote'])->name('quotes.store');
        Route::get('/quotes/lookup', [PosController::class, 'lookupQuote'])->name('quotes.lookup');
        Route::post('/sales', [PosController::class, 'store'])->name('store');
    });

    /* ---------------- Restaurante: pedidos ---------------- */
    Route::middleware('permission:orders.take')->prefix('restaurant/orders')->name('restaurant.orders.')->group(function () {
        Route::get('/', [RestaurantOrderController::class, 'index'])->name('index');
        Route::get('/kitchen-alerts', [RestaurantOrderController::class, 'kitchenAlerts'])->name('kitchen-alerts');
        Route::post('/', [RestaurantOrderController::class, 'createOrder'])->name('store');
        Route::get('/{order}', [RestaurantOrderController::class, 'show'])->name('show');
        Route::patch('/{order}/items/{item}/kitchen-alert/acknowledge', [RestaurantOrderController::class, 'acknowledgeKitchenAlert'])->name('items.kitchen-alert.acknowledge');
        Route::post('/{order}/cancel', [RestaurantOrderController::class, 'cancel'])->name('cancel');
        Route::post('/{order}/items', [RestaurantOrderController::class, 'addItem'])->name('items.store');
        Route::delete('/{order}/items/{item}', [RestaurantOrderController::class, 'removeItem'])->name('items.destroy');
        Route::patch('/{order}/waiter', [RestaurantOrderController::class, 'reassignWaiter'])->name('waiter.update');
        Route::post('/{order}/merge', [RestaurantOrderController::class, 'merge'])->name('merge');
        Route::post('/{order}/send', [RestaurantOrderController::class, 'send'])->name('send');
        Route::patch('/{order}/delivery', [RestaurantOrderController::class, 'updateDelivery'])->name('delivery.update');
    });

    /* ---------------- Cocina y bar ---------------- */
    Route::middleware('permission:kitchen.view')->prefix('restaurant/kitchen')->name('restaurant.kitchen.')->group(function () {
        Route::get('/', [KitchenController::class, 'index'])->name('index');
        Route::post('/items/{item}/status', [KitchenController::class, 'itemStatus'])->name('items.status');
        Route::post('/items/{item}/alert-waiter', [KitchenController::class, 'alertWaiter'])->name('items.alert-waiter');
        Route::post('/tickets/{ticket}/complete', [KitchenController::class, 'complete'])->name('tickets.complete');
    });

    /* ---------------- Caja de restaurante ---------------- */
    Route::middleware('permission:orders.bill')->prefix('restaurant/cashier')->name('restaurant.cashier.')->group(function () {
        Route::get('/', [RestaurantCashierController::class, 'index'])->name('index');
        Route::get('/{order}', [RestaurantCashierController::class, 'show'])->name('show');
        Route::post('/{order}/preview', [RestaurantCashierController::class, 'preview'])->name('preview');
        Route::get('/{order}/prebill', [RestaurantCashierController::class, 'printPrebill'])->name('prebill');
        Route::post('/{order}/bill', [RestaurantCashierController::class, 'bill'])->name('bill');
    });

    /* ---------------- Configuración de restaurante ---------------- */
    Route::middleware('permission:dining.manage')->prefix('restaurant/config')->name('restaurant.config.')->group(function () {
        Route::get('/', [RestaurantConfigurationController::class, 'index'])->name('index');
        Route::post('/areas', [RestaurantConfigurationController::class, 'storeArea'])->name('areas.store');
        Route::put('/areas/{area}', [RestaurantConfigurationController::class, 'updateArea'])->name('areas.update');
        Route::post('/tables', [RestaurantConfigurationController::class, 'storeTable'])->name('tables.store');
        Route::put('/tables/{table}', [RestaurantConfigurationController::class, 'updateTable'])->name('tables.update');
        Route::post('/modifier-groups', [RestaurantConfigurationController::class, 'storeGroup'])->name('groups.store');
        Route::put('/modifier-groups/{group}', [RestaurantConfigurationController::class, 'updateGroup'])->name('groups.update');
        Route::post('/modifiers', [RestaurantConfigurationController::class, 'storeModifier'])->name('modifiers.store');
        Route::put('/modifiers/{modifier}', [RestaurantConfigurationController::class, 'updateModifier'])->name('modifiers.update');
        Route::put('/dishes/{product}/modifier-groups', [RestaurantConfigurationController::class, 'syncProductGroups'])->name('dishes.groups.sync');
        Route::post('/recipes', [RestaurantConfigurationController::class, 'storeRecipe'])->name('recipes.store');
        Route::delete('/recipes/{recipe}', [RestaurantConfigurationController::class, 'destroyRecipe'])->name('recipes.destroy');
        Route::put('/dishes/{product}/availability', [RestaurantConfigurationController::class, 'toggleAvailability'])->name('dishes.availability');
    });

    /* ---------------- Reservaciones ---------------- */
    Route::middleware('permission:orders.take')->prefix('restaurant/reservations')->name('restaurant.reservations.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RestaurantReservationController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\RestaurantReservationController::class, 'store'])->name('store');
        Route::patch('/{reservation}/status', [\App\Http\Controllers\RestaurantReservationController::class, 'updateStatus'])->name('status');
        Route::delete('/{reservation}', [\App\Http\Controllers\RestaurantReservationController::class, 'destroy'])->name('destroy');
    });

    /* ---------------- Turnos de caja ---------------- */
    Route::middleware('permission:cash.operate')->group(function () {
        Route::get('/cash-sessions/current', [CashSessionController::class, 'current'])->name('cash-sessions.current');
        Route::post('/cash-sessions/open', [CashSessionController::class, 'open'])->name('cash-sessions.open');
        Route::post('/cash-sessions/{cashSession}/movement', [CashSessionController::class, 'movement'])->name('cash-sessions.movement');
        Route::post('/cash-sessions/{cashSession}/close', [CashSessionController::class, 'close'])->name('cash-sessions.close');
        Route::get('/cash-sessions', [CashSessionController::class, 'history'])->name('cash-sessions.history');
        Route::get('/cash-sessions/{cashSession}', [CashSessionController::class, 'show'])->name('cash-sessions.show');
        Route::get('/cash-sessions/{cashSession}/print', [CashSessionController::class, 'print'])->name('cash-sessions.print');
    });

    /* ---------------- Cajas (terminales) ---------------- */
    Route::resource('cash-registers', CashRegisterController::class)
        ->except('show')
        ->middleware('permission:cash-registers.manage');

    /* ---------------- Ventas ---------------- */
    Route::middleware('permission:sales.view')->group(function () {
        Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
        Route::get('/sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    });

    Route::middleware('permission:sales.view|sales.create')->group(function () {
        Route::get('/sales/{sale}/receipt', [SaleController::class, 'receipt'])->name('sales.receipt');
        Route::get('/sales/{sale}/receipt/pdf', [SaleController::class, 'receiptPdf'])->name('sales.receipt.pdf');
    });

    /* ---------------- Pre-cuentas (NO son ventas) ---------------- */
    Route::get('/quotes', [\App\Http\Controllers\QuoteController::class, 'index'])
        ->middleware('permission:sales.view')
        ->name('quotes.index');
    Route::get('/quotes/{quote}/print', [\App\Http\Controllers\QuoteController::class, 'print'])
        ->middleware('permission:sales.view|sales.create')
        ->name('quotes.print');
    Route::get('/quotes/{quote}/whatsapp', [\App\Http\Controllers\QuoteController::class, 'whatsapp'])
        ->middleware('permission:sales.view|sales.create')
        ->name('quotes.whatsapp');
    Route::post('/quotes/{quote}/void', [\App\Http\Controllers\QuoteController::class, 'void'])
        ->middleware('permission:sales.void')
        ->name('quotes.void');

    Route::post('/sales/{sale}/void', [SaleController::class, 'void'])
        ->middleware('permission:sales.void')
        ->name('sales.void');

    /* ---------------- Devoluciones (notas de crédito) ---------------- */
    Route::middleware('permission:sales.return')->group(function () {
        Route::get('/sales/{sale}/return', [CreditNoteController::class, 'create'])->name('credit-notes.create');
        Route::post('/sales/{sale}/return', [CreditNoteController::class, 'store'])->name('credit-notes.store');
    });

    Route::middleware('permission:sales.view|sales.return')->group(function () {
        Route::get('/credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
        Route::get('/credit-notes/{creditNote}', [CreditNoteController::class, 'show'])->name('credit-notes.show');
        Route::get('/credit-notes/{creditNote}/receipt', [CreditNoteController::class, 'receipt'])->name('credit-notes.receipt');
    });

    /* ---------------- Cuentas por cobrar ---------------- */
    Route::middleware('permission:receivables.manage')->group(function () {
        Route::get('/receivables', [ReceivableController::class, 'index'])->name('receivables.index');
        Route::get('/receivables/{customer}', [ReceivableController::class, 'show'])->name('receivables.show');
        Route::post('/receivables/{customer}/payments', [ReceivableController::class, 'store'])->name('receivables.store');
        Route::get('/receivables/payments/{payment}/receipt', [ReceivableController::class, 'receipt'])->name('receivables.receipt');
    });

    /* ---------------- Cuentas por pagar ---------------- */
    Route::middleware('permission:payables.manage')->group(function () {
        Route::get('/payables', [PayableController::class, 'index'])->name('payables.index');
        Route::get('/payables/{supplier}', [PayableController::class, 'show'])->name('payables.show');
        Route::post('/payables/{supplier}/payments', [PayableController::class, 'store'])->name('payables.store');
    });

    /* ---------------- Clientes ---------------- */
    Route::resource('customers', CustomerController::class)
        ->except('show')
        ->middleware('permission:customers.manage');

    /* ---------------- Productos ---------------- */
    Route::get('/products-search', [ProductController::class, 'search'])
        ->middleware('permission:products.manage|purchases.manage|inventory.manage')
        ->name('products.search');

    Route::middleware('permission:products.manage')->group(function () {
        Route::get('/products/import', [ProductController::class, 'importForm'])->name('products.import');
        Route::post('/products/import', [ProductController::class, 'import'])->name('products.import.store');
        Route::get('/products/import/template', [ProductController::class, 'importTemplate'])->name('products.import.template');
    });

    Route::resource('products', ProductController::class)
        ->except('show')
        ->middleware('permission:products.manage');

    Route::resource('product-categories', ProductCategoryController::class)
        ->except('show')
        ->middleware('permission:products.manage');

    Route::resource('promotions', \App\Http\Controllers\PromotionController::class)
        ->except('show')
        ->middleware('permission:products.manage');

    /* ---------------- Compras y suplidores ---------------- */
    Route::middleware('permission:purchases.manage')->group(function () {
        Route::resource('suppliers', SupplierController::class)->except('show');
        Route::resource('purchases', PurchaseController::class)->only(['index', 'create', 'store', 'show']);
    });

    /* ---------------- Inventario ---------------- */
    Route::middleware('permission:inventory.manage')->group(function () {
        Route::get('/inventory-movements', [InventoryMovementController::class, 'index'])->name('inventory-movements.index');
        Route::get('/inventory-adjustments', [InventoryAdjustmentController::class, 'index'])->name('inventory-adjustments.index');
        Route::get('/inventory-adjustments/create', [InventoryAdjustmentController::class, 'create'])->name('inventory-adjustments.create');
        Route::post('/inventory-adjustments', [InventoryAdjustmentController::class, 'store'])->name('inventory-adjustments.store');
    });

    /* ---------------- Gastos ---------------- */
    Route::middleware('permission:expenses.manage')->group(function () {
        Route::resource('expenses', ExpenseController::class)->only(['index', 'create', 'store']);
        Route::resource('expense-categories', ExpenseCategoryController::class)->except('show');
    });

    /* ---------------- Reportes ---------------- */
    Route::middleware('permission:reports.view')->group(function () {
        Route::get('/reports/profit', [ReportController::class, 'profit'])->name('reports.profit');
        Route::get('/reports/sales', [ReportController::class, 'sales'])->name('reports.sales');
        Route::get('/reports/inventory', [ReportController::class, 'inventory'])->name('reports.inventory');
    });

    Route::middleware('permission:ecf.manage')->prefix('ecf')->name('ecf.')->group(function () {
        Route::get('/', [\App\Http\Controllers\EcfController::class, 'index'])->name('index');
        Route::post('/process', [\App\Http\Controllers\EcfController::class, 'processAll'])->name('process');

        // Certificación con la DGII (Set de Datos), desde la pantalla
        Route::get('/certificacion', [\App\Http\Controllers\EcfCertificationController::class, 'index'])->name('certification.index');
        Route::post('/certificacion/set', [\App\Http\Controllers\EcfCertificationController::class, 'upload'])->name('certification.upload');
        Route::post('/certificacion/simulacion', [\App\Http\Controllers\EcfCertificationController::class, 'simulate'])->name('certification.simulate');
        Route::post('/certificacion/enviar',[\App\Http\Controllers\EcfCertificationController::class, 'send'])->name('certification.send');
        Route::get('/certificacion/representacion/{encf}', [\App\Http\Controllers\EcfCertificationController::class, 'representation'])->where('encf', 'E\d{12}')->name('certification.representation');
        Route::get('/certificacion/portal/{file}',[\App\Http\Controllers\EcfCertificationController::class, 'download'])->name('certification.download');
        Route::post('/certificacion/reiniciar', [\App\Http\Controllers\EcfCertificationController::class, 'reset'])->name('certification.reset');
        Route::get('/{kind}/{id}', [\App\Http\Controllers\EcfController::class, 'show'])->whereIn('kind', ['sales', 'credit-notes'])->whereNumber('id')->name('show');
        Route::post('/{kind}/{id}/retry', [\App\Http\Controllers\EcfController::class, 'retry'])->whereIn('kind', ['sales', 'credit-notes'])->whereNumber('id')->name('retry');
    });

    Route::middleware('permission:reports.view')->group(function () {
        Route::get('/reports/inventory-close', [\App\Http\Controllers\AccountingReportController::class, 'inventory'])->name('reports.inventory-close');
        Route::get('/reports/aging', [\App\Http\Controllers\AccountingReportController::class, 'aging'])->name('reports.aging');
    });

    Route::post('/reports/inventory-close/snapshot', [\App\Http\Controllers\AccountingReportController::class, 'snapshot'])
        ->middleware('permission:reports.fiscal')
        ->name('reports.inventory-close.snapshot');

    Route::get('/receivables/{customer}/statement', [\App\Http\Controllers\AccountingReportController::class, 'statement'])
        ->middleware('permission:receivables.manage')
        ->name('receivables.statement');

    Route::middleware('permission:reports.fiscal')->group(function () {
        Route::get('/reports/books', [\App\Http\Controllers\AccountingReportController::class, 'books'])->name('reports.books');
        Route::get('/reports/ecf', [\App\Http\Controllers\EcfReportController::class, 'index'])->name('reports.ecf');
        Route::get('/reports/dgii', [ReportController::class, 'dgii'])->name('reports.dgii');
        Route::get('/reports/dgii/{type}/{format}', [ReportController::class, 'dgiiExport'])->name('reports.dgii.export');
    });

    /* ---------------- Comprobantes fiscales ---------------- */
    Route::get('/ncf-sequences', [NcfSequenceController::class, 'index'])
        ->middleware('permission:ncf-sequences.view')
        ->name('ncf-sequences.index');

    Route::middleware('permission:ncf-sequences.manage')->group(function () {
        Route::get('/ncf-sequences/create', [NcfSequenceController::class, 'create'])->name('ncf-sequences.create');
        Route::post('/ncf-sequences', [NcfSequenceController::class, 'store'])->name('ncf-sequences.store');
        Route::put('/ncf-sequences/{ncfSequence}/deactivate', [NcfSequenceController::class, 'deactivate'])->name('ncf-sequences.deactivate');
        Route::put('/ncf-sequences/{ncfSequence}/activate', [NcfSequenceController::class, 'activate'])->name('ncf-sequences.activate');
        Route::put('/ncf-sequences/{ncfSequence}/expiration', [NcfSequenceController::class, 'updateExpiration'])->name('ncf-sequences.expiration');
    });

    /* ---------------- Empresa ---------------- */
    Route::get('/company-settings', [CompanySettingController::class, 'index'])
        ->middleware('permission:company-settings.view')
        ->name('company-settings.index');

    Route::middleware('permission:company-settings.edit')->group(function () {
        Route::get('/company-settings/scale-test', [CompanySettingController::class, 'scaleTest'])->name('company-settings.scale-test');
        Route::get('/company-settings/create', [CompanySettingController::class, 'create'])->name('company-settings.create');
        Route::post('/company-settings', [CompanySettingController::class, 'store'])->name('company-settings.store');
        Route::get('/company-settings/{companySetting}/edit', [CompanySettingController::class, 'edit'])->name('company-settings.edit');
        Route::put('/company-settings/{companySetting}', [CompanySettingController::class, 'update'])->name('company-settings.update');
    });

    Route::get('/company-settings/{companySetting}', [CompanySettingController::class, 'show'])
        ->middleware('permission:company-settings.view')
        ->name('company-settings.show');

    /* ---------------- Administración ---------------- */
    Route::middleware('permission:admin.view')->group(function () {
        Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
        Route::get('/roles/create', [RoleController::class, 'create'])->name('roles.create');
        Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');

        Route::resource('users', UserController::class)->except('show');

        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'backup'])->name('backup');
        Route::get('/backups/{file}', [BackupController::class, 'download'])->name('backups.download');
    });

    Route::get('/activity-log', [ActivityLogController::class, 'index'])
        ->middleware('permission:activity-log.view')
        ->name('activity-log.index');
});

require __DIR__ . '/auth.php';
