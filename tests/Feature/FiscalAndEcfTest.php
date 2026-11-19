<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\NcfSequence;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DgiiReportService;
use App\Services\Ecf\EcfPayloadBuilder;
use App\Services\Ecf\EcfService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FiscalAndEcfTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private CashSession $session;
    private Product $soda;
    private Product $rice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Supermercado Prueba SRL', 'rnc' => '131000001', 'ncf_enabled' => true]);

        foreach (['B01', 'B02', 'B04', 'E31', 'E32', 'E34'] as $type) {
            NcfSequence::create([
                'ncf_type' => $type, 'range_from' => 1, 'range_to' => 100, 'next_number' => 1,
                'expiration_date' => now()->addYear(), 'active' => true,
            ]);
        }

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Administrador');

        $this->session = CashSession::create([
            'cash_register_id' => CashRegister::create(['name' => 'Caja 1', 'code' => 'C01'])->id,
            'opened_by' => $this->admin->id, 'opening_balance' => 1000, 'status' => 'open', 'opened_at' => now(),
        ]);

        $cat = ProductCategory::create(['name' => 'G']);
        $this->soda = Product::create(['category_id' => $cat->id, 'name' => 'Refresco', 'barcode' => '111', 'sale_price' => 118, 'tax_rate' => 18, 'stock' => 100, 'cost_price' => 80]);
        $this->rice = Product::create(['category_id' => $cat->id, 'name' => 'Arroz', 'barcode' => '222', 'sale_price' => 50, 'tax_rate' => 0, 'stock' => 100]);
    }

    private function sell(string $ncf, array $payments, array $extra = []): Sale
    {
        $this->actingAs($this->admin)->postJson(route('pos.store'), [
            'items' => [['product_id' => $this->soda->id, 'quantity' => 2], ['product_id' => $this->rice->id, 'quantity' => 1]],
            'payments' => $payments,
            'ncf_type' => $ncf,
        ] + $extra)->assertOk();

        return Sale::latest('id')->first();
    }

    public function test_607_includes_sales_and_credit_notes_with_payment_breakdown(): void
    {
        // 236 + 50 = 286 ; base 250 ; ITBIS 36
        $b01 = $this->sell('B01', [['method' => 'card', 'amount' => 186], ['method' => 'cash', 'amount' => 100]], [
            'customer_document_type' => 'rnc', 'customer_document_number' => '130000002', 'customer_name' => 'Empresa X',
        ]);
        $this->sell('B02', [['method' => 'cash', 'amount' => 286]]);
        $voided = $this->sell('B02', [['method' => 'cash', 'amount' => 286]]);

        $this->actingAs($this->admin)->post(route('sales.void', $voided), ['reason' => 'Error del cajero', 'void_type' => '04']);

        $this->actingAs($this->admin)->post(route('credit-notes.store', $b01), [
            'reason' => 'Producto defectuoso', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $b01->items->first()->id, 'quantity' => 1, 'restock' => 1]],
        ])->assertRedirect();

        $report = app(DgiiReportService::class)->build('607', now()->format('Ym'));

        $this->assertCount(3, $report['rows']); // B01, B02 y la nota B04 (la anulada no)
        $this->assertCount(23, $report['rows'][0]);

        $row = collect($report['rows'])->firstWhere(2, $b01->ncf_number);
        $this->assertSame('130000002', $row[0]);
        $this->assertSame('1', $row[1]);           // RNC
        $this->assertSame('250.00', $row[7]);      // monto sin ITBIS
        $this->assertSame('36.00', $row[8]);       // ITBIS
        $this->assertSame('100.00', $row[16]);     // efectivo
        $this->assertSame('186.00', $row[18]);     // tarjeta

        $note = collect($report['rows'])->firstWhere(2, 'B0400000001');
        $this->assertSame($b01->ncf_number, $note[3]); // NCF modificado
        $this->assertSame('100.00', $note[7]);

        $txt = app(DgiiReportService::class)->toTxt($report);
        $this->assertStringStartsWith('607|131000001|' . now()->format('Ym') . '|3', $txt);

        // 608
        $r608 = app(DgiiReportService::class)->build('608', now()->format('Ym'));
        $this->assertSame([[$voided->ncf_number, $voided->created_at->format('Ymd'), '04']], $r608['rows']);

        // Pantalla y descargas
        $this->actingAs($this->admin)->get(route('reports.dgii', ['type' => '607', 'period' => now()->format('Ym')]))
            ->assertOk()->assertSee($b01->ncf_number);
        $this->actingAs($this->admin)->get(route('reports.dgii.export', ['type' => '607', 'format' => 'txt', 'period' => now()->format('Ym')]))
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="DGII_F_607_131000001_' . now()->format('Ym') . '.txt"');
        $this->actingAs($this->admin)->get(route('reports.dgii.export', ['type' => '606', 'format' => 'csv', 'period' => now()->format('Ym')]))
            ->assertOk();
    }

    public function test_606_includes_purchases_and_expenses_with_ncf(): void
    {
        $supplier = Supplier::create(['name' => 'Distribuidora', 'document_number' => '101000001']);

        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(), 'supplier_ncf' => 'B0100000050',
            'payment_status' => 'paid', 'payment_method' => 'check', 'expense_type' => '09',
            'items' => [['product_id' => $this->soda->id, 'quantity' => 10, 'cost' => 100, 'tax_rate' => 18]],
        ])->assertRedirect();

        // Compra sin NCF: no entra al 606
        $this->actingAs($this->admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(), 'payment_status' => 'pending',
            'items' => [['product_id' => $this->soda->id, 'quantity' => 1, 'cost' => 100, 'tax_rate' => 0]],
        ])->assertRedirect();

        ExpenseCategory::create(['name' => 'Servicios']);
        $this->actingAs($this->admin)->post(route('expenses.store'), [
            'expense_category_id' => \App\Models\ExpenseCategory::value('id'), 'amount' => 1180, 'tax' => 180, 'supplier_name' => 'EDESUR',
            'supplier_document_number' => '101821256', 'ncf' => 'B0100001234', 'expense_type' => '02', 'payment_method' => 'transfer',
        ])->assertRedirect(route('expenses.index'));

        $report = app(DgiiReportService::class)->build('606', now()->format('Ym'));

        $this->assertCount(2, $report['rows']);
        $purchase = collect($report['rows'])->firstWhere(3, 'B0100000050');
        $this->assertSame('09', $purchase[2]);
        $this->assertSame('1000.00', $purchase[8]);  // bienes
        $this->assertSame('180.00', $purchase[10]);  // ITBIS
        $this->assertSame('02', $purchase[22]);      // cheque

        $expense = collect($report['rows'])->firstWhere(3, 'B0100001234');
        $this->assertSame('1000.00', $expense[7]);   // servicios
        $this->assertSame('180.00', $expense[10]);
        $this->assertEquals(1, $report['totals']['Compras sin NCF (no incluidas)']);
    }

    public function test_ecf_payload_has_dgii_structure(): void
    {
        CompanySetting::first()->update(['ecf_enabled' => true]);

        $sale = $this->sell('E31', [['method' => 'cash', 'amount' => 286]], [
            'customer_document_type' => 'rnc', 'customer_document_number' => '130000002', 'customer_name' => 'Empresa X',
        ]);

        $payload = app(EcfPayloadBuilder::class)->build($sale);
        $head = $payload['ECF']['Encabezado'];

        $this->assertSame('31', $head['IdDoc']['TipoeCF']);
        $this->assertSame('E310000000001', $head['IdDoc']['eNCF']);
        $this->assertSame('131000001', $head['Emisor']['RNCEmisor']);
        $this->assertSame('130000002', $head['Comprador']['RNCComprador']);
        $this->assertSame('200.00', $head['Totales']['MontoGravadoI1']);
        $this->assertSame('36.00', $head['Totales']['TotalITBIS']);
        $this->assertSame('50.00', $head['Totales']['MontoExento']);
        $this->assertSame('286.00', $head['Totales']['MontoTotal']);
        $this->assertCount(2, $payload['ECF']['DetallesItems']['Item']);
        $this->assertSame(4, $payload['ECF']['DetallesItems']['Item'][1]['IndicadorFacturacion']); // exento
        $this->assertFalse($payload['_meta']['resumen_consumo']);

        // Sale aceptado por el sandbox con QR de consulta completa (no es consumo)
        $sale->refresh();
        $this->assertSame('accepted', $sale->ecf_status);
        $this->assertStringContainsString('ConsultaTimbre?', $sale->ecf_qr_url);
        $this->assertStringContainsString('RncComprador=130000002', $sale->ecf_qr_url);

        // El ticket lleva el QR (SVG) y el código de seguridad
        $this->actingAs($this->admin)->get(route('sales.receipt', $sale))
            ->assertOk()->assertSee('<svg', false)->assertSee($sale->ecf_security_code);
        $this->actingAs($this->admin)->get(route('sales.receipt.pdf', $sale))->assertOk();

        // Nota de crédito electrónica E34 con referencia
        $this->actingAs($this->admin)->post(route('credit-notes.store', $sale), [
            'reason' => 'Error en precio', 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1, 'restock' => 1]],
        ])->assertRedirect();

        $note = CreditNote::first();
        $this->assertSame('E340000000001', $note->ncf_number);
        $notePayload = app(EcfPayloadBuilder::class)->build($note);
        $this->assertSame($sale->ncf_number, $notePayload['ECF']['InformacionReferencia']['NCFModificado']);
        $this->assertSame(3, $notePayload['ECF']['InformacionReferencia']['CodigoModificacion']); // parcial

        $this->actingAs($this->admin)->get(route('credit-notes.receipt', $note))->assertOk()->assertSee('<svg', false);
    }

    public function test_contingency_then_retry_by_scheduled_command(): void
    {
        CompanySetting::first()->update(['ecf_enabled' => true]);
        config(['pos.ecf_sandbox_offline' => true]);

        $sale = $this->sell('E32', [['method' => 'cash', 'amount' => 286]]);
        $this->assertSame('contingency', $sale->fresh()->ecf_status);

        // El ticket se imprime igual, avisando que está en proceso
        $this->actingAs($this->admin)->get(route('sales.receipt', $sale))
            ->assertOk()->assertSee('en proceso de envío');

        // Vuelve la conexión: el comando programado lo envía
        config(['pos.ecf_sandbox_offline' => false]);
        $sale->forceFill(['ecf_last_attempt_at' => now()->subMinutes(2)])->save();

        $this->artisan('ecf:process')->assertSuccessful();
        $this->assertSame('accepted', $sale->fresh()->ecf_status);

        // Monitor
        $this->actingAs($this->admin)->get(route('ecf.index'))->assertOk()->assertSee($sale->ncf_number);
        $this->actingAs($this->admin)->get(route('ecf.show', ['sales', $sale->id]))->assertOk()->assertSee('MontoTotal');
    }

    public function test_http_provider_maps_psfe_responses(): void
    {
        CompanySetting::first()->update([
            'ecf_enabled' => true, 'ecf_provider' => 'http',
            'ecf_api_url' => 'https://psfe.example.com/api', 'ecf_api_key' => 'secreto-123',
        ]);

        Http::fake([
            'psfe.example.com/api/documents' => Http::response(['status' => 'Aceptado', 'track_id' => 'TRK-1', 'security_code' => 'ABC123', 'signed_at' => now()->toIso8601String()]),
        ]);

        $sale = $this->sell('E32', [['method' => 'cash', 'amount' => 286]]);

        $sale->refresh();
        $this->assertSame('accepted', $sale->ecf_status);
        $this->assertSame('TRK-1', $sale->ecf_track_id);
        $this->assertSame('ABC123', $sale->ecf_security_code);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer secreto-123')
            && $request['ECF']['Encabezado']['IdDoc']['eNCF'] === $sale->ncf_number);

        // La clave se guarda cifrada en la base de datos
        $raw = \Illuminate\Support\Facades\DB::table('company_settings')->value('ecf_api_key');
        $this->assertNotSame('secreto-123', $raw);
        $this->assertSame('secreto-123', CompanySetting::first()->ecf_api_key);
    }

    public function test_http_provider_server_error_goes_to_contingency(): void
    {
        CompanySetting::first()->update(['ecf_enabled' => true, 'ecf_provider' => 'http', 'ecf_api_url' => 'https://psfe.example.com/api']);
        Http::fake(['*' => Http::response('caído', 503)]);

        $sale = $this->sell('E32', [['method' => 'cash', 'amount' => 286]]);

        $this->assertSame('contingency', $sale->fresh()->ecf_status);
    }

    public function test_cash_close_print(): void
    {
        $this->sell('B02', [['method' => 'cash', 'amount' => 300], ['method' => 'card', 'amount' => 0]]);

        $this->actingAs($this->admin)->post(route('cash-sessions.close', $this->session), ['counted_cash' => 1280])
            ->assertSessionHas('print');

        $this->actingAs($this->admin)->get(route('cash-sessions.print', $this->session))
            ->assertOk()
            ->assertSee('CIERRE DE CAJA (Z)')
            ->assertSee('B0200000001')
            ->assertSee('FALTANTE')
            ->assertSee('6.00'); // esperado 1286, contado 1280
    }

    public function test_product_import_creates_updates_and_reports_errors(): void
    {
        $csv = "\xEF\xBB\xBFcodigo_barras;codigo_interno;nombre;categoria;unidad;precio;costo;itbis;existencia;minimo\n"
            . "111;;Refresco Cola 2L;BEBIDAS;unidad;130,00;95;18;50;6\n"        // actualiza (precio con coma decimal)
            . "333;;Leche 1L;LÁCTEOS;unidad;75.50;60;exento;24;5\n"            // nuevo
            . ";00500;Pollo entero;CARNES;lb;85;65;0;40.5;10\n"               // nuevo por peso
            . "444;;Sin precio;BEBIDAS;unidad;abc;;;;\n"                        // error
            . "555;;Unidad mala;BEBIDAS;caja;10;;;;\n";                         // error

        $file = UploadedFile::fake()->createWithContent('productos.csv', $csv);

        $this->actingAs($this->admin)->post(route('products.import.store'), ['file' => $file])
            ->assertRedirect(route('products.import'))
            ->assertSessionHas('import_result', fn ($r) => $r['created'] === 2 && $r['updated'] === 1 && $r['skipped'] === 2);

        $this->assertEquals(130, (float) $this->soda->fresh()->sale_price);
        $this->assertEquals(100, (float) $this->soda->fresh()->stock); // no se tocó la existencia
        $this->assertEquals(0, (float) Product::where('barcode', '333')->first()->tax_rate);

        $chicken = Product::where('internal_code', '00500')->first();
        $this->assertSame('lb', $chicken->unit);
        $this->assertEquals(40.5, (float) $chicken->stock);
        $this->assertSame('CARNES', $chicken->category->name);

        $this->actingAs($this->admin)->get(route('products.import'))->assertOk();
        $this->actingAs($this->admin)->get(route('products.import.template'))->assertOk();
    }

    public function test_reports_load(): void
    {
        $this->sell('B02', [['method' => 'cash', 'amount' => 286]]);

        foreach (['product', 'category', 'cashier', 'day', 'payment'] as $group) {
            $this->actingAs($this->admin)->get(route('reports.sales', ['group' => $group]))->assertOk();
        }

        $this->actingAs($this->admin)->get(route('reports.sales', ['export' => 'csv']))->assertOk();
        $this->actingAs($this->admin)->get(route('reports.inventory'))->assertOk()->assertSee('G');
    }
}
