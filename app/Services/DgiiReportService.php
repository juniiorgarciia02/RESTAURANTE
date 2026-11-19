<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Purchase;
use App\Models\Sale;
use App\Support\Dgii;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Formatos de envío de datos de la DGII:
 *  606 – Compras de bienes y servicios
 *  607 – Ventas de bienes y servicios
 *  608 – Comprobantes anulados
 *
 * Cada reporte devuelve las columnas en el orden del formato oficial y
 * puede exportarse a TXT (separado por "|") o CSV para la herramienta DGII.
 */
class DgiiReportService
{
    public const COLUMNS_606 = [
        'RNC o Cédula', 'Tipo Id', 'Tipo Bienes y Servicios Comprados', 'NCF', 'NCF o Documento Modificado',
        'Fecha Comprobante', 'Fecha Pago', 'Monto Facturado en Servicios', 'Monto Facturado en Bienes',
        'Total Monto Facturado', 'ITBIS Facturado', 'ITBIS Retenido', 'ITBIS sujeto a Proporcionalidad (Art. 349)',
        'ITBIS llevado al Costo', 'ITBIS por Adelantar', 'ITBIS percibido en compras', 'Tipo de Retención en ISR',
        'Monto Retención Renta', 'ISR Percibido en compras', 'Impuesto Selectivo al Consumo', 'Otros Impuesto/Tasas',
        'Monto Propina Legal', 'Forma de Pago',
    ];

    public const COLUMNS_607 = [
        'RNC/Cédula o Pasaporte', 'Tipo Identificación', 'Número Comprobante Fiscal', 'Número Comprobante Fiscal Modificado',
        'Tipo de Ingreso', 'Fecha Comprobante', 'Fecha de Retención', 'Monto Facturado', 'ITBIS Facturado',
        'ITBIS Retenido por Terceros', 'ITBIS Percibido', 'Retención Renta por Terceros', 'ISR Percibido',
        'Impuesto Selectivo al Consumo', 'Otros Impuestos/Tasas', 'Monto Propina Legal', 'Efectivo',
        'Cheque/ Transferencia/ Depósito', 'Tarjeta Débito/Crédito', 'Venta a Crédito', 'Bonos o Certificados de Regalo',
        'Permuta', 'Otras Formas de Venta',
    ];

    public const COLUMNS_608 = ['Número de Comprobante Fiscal', 'Fecha de Comprobante', 'Tipo de Anulación'];

    /**
     * @return array{type:string, period:string, columns:array, rows:array, totals:array}
     */
    public function build(string $type, string $period, bool $includeElectronic = true): array
    {
        [$from, $to] = $this->range($period);

        return match ($type) {
            '606' => $this->report606($period, $from, $to, $includeElectronic),
            '607' => $this->report607($period, $from, $to, $includeElectronic),
            '608' => $this->report608($period, $from, $to, $includeElectronic),
            default => throw new \InvalidArgumentException("Reporte {$type} no soportado."),
        };
    }

    /* ------------------------------------------------------------------ */
    /* 607 – Ventas                                                        */
    /* ------------------------------------------------------------------ */

    private function report607(string $period, Carbon $from, Carbon $to, bool $includeElectronic): array
    {
        $rows = collect();

        // Un e-CF rechazado por la DGII no es un comprobante válido: no va al 607
        $notRejected = fn ($q) => $q->where(fn ($q) => $q->whereNull('ecf_status')->orWhere('ecf_status', '!=', 'rejected'));

        $sales = Sale::with('payments')
            ->whereNotNull('ncf_number')
            ->where('status', 'completed')
            ->whereBetween('created_at', [$from, $to])
            ->where($notRejected)
            ->when(!$includeElectronic, fn ($q) => $q->where('ncf_type', 'like', 'B%'))
            ->orderBy('created_at')
            ->get();

        foreach ($sales as $sale) {
            $byMethod = $sale->payments->groupBy('method')->map(fn ($p) => (float) $p->sum('amount'));

            $rows->push([
                $sale->customer_document_number ?? '',
                $sale->customer_document_number ? Dgii::idType($sale->customer_document_number, $sale->customer_document_type) : '',
                $sale->ncf_number,
                '',
                '01', // Ingresos por operaciones (no financieros)
                $sale->created_at->format('Ymd'),
                '',
                $this->money($sale->subtotal),
                $this->money($sale->tax),
                '', '', '', '', '', '',
                (float) $sale->service_charge > 0 ? $this->money($sale->service_charge) : '', // Monto Propina Legal
                $this->money($byMethod['cash'] ?? 0),
                $this->money(($byMethod['transfer'] ?? 0) + ($byMethod['check'] ?? 0)),
                $this->money($byMethod['card'] ?? 0),
                $this->money($byMethod['credit'] ?? 0),
                '', '', '',
            ]);
        }

        // Notas de crédito: se reportan con el NCF que modifican
        $notes = CreditNote::with('sale')
            ->whereNotNull('ncf_number')
            ->whereBetween('created_at', [$from, $to])
            ->where($notRejected)
            ->when(!$includeElectronic, fn ($q) => $q->where('ncf_type', 'like', 'B%'))
            ->orderBy('created_at')
            ->get();

        // Dinero realmente reembolsado por nota (el resto se rebajó de la cuenta del cliente)
        $refunded = \App\Models\CashMovement::where('reference_type', 'credit_note')
            ->whereIn('reference_id', $notes->pluck('id'))
            ->groupBy('reference_id')
            ->selectRaw('reference_id, SUM(amount) as amount')
            ->pluck('amount', 'reference_id');

        foreach ($notes as $note) {
            $sale = $note->sale;
            $money = round((float) ($refunded[$note->id] ?? 0), 2);
            $toAccount = round((float) $note->total - $money, 2);

            $rows->push([
                $sale->customer_document_number ?? '',
                $sale->customer_document_number ? Dgii::idType($sale->customer_document_number, $sale->customer_document_type) : '',
                $note->ncf_number,
                $note->modified_ncf ?? '',
                '01',
                $note->created_at->format('Ymd'),
                '',
                $this->money($note->subtotal),
                $this->money($note->tax),
                '', '', '', '', '', '', '',
                $this->money($note->refund_method === 'cash' ? $money : 0),
                $this->money($note->refund_method === 'transfer' ? $money : 0),
                $this->money($note->refund_method === 'card' ? $money : 0),
                $this->money($toAccount),
                '', '', '',
            ]);
        }

        return [
            'type' => '607',
            'period' => $period,
            'columns' => self::COLUMNS_607,
            'rows' => $rows->all(),
            'totals' => [
                'Comprobantes' => $rows->count(),
                'Monto facturado (ventas)' => (float) $sales->sum('subtotal'),
                'ITBIS facturado (ventas)' => (float) $sales->sum('tax'),
                'Notas de crédito' => (float) $notes->sum('subtotal'),
                'ITBIS de notas de crédito' => (float) $notes->sum('tax'),
            ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* 606 – Compras y gastos                                              */
    /* ------------------------------------------------------------------ */

    private function report606(string $period, Carbon $from, Carbon $to, bool $includeElectronic): array
    {
        $rows = collect();
        $total = 0;
        $tax = 0;

        $purchases = Purchase::with(['supplier', 'paymentAllocations.payment'])
            ->whereNotNull('supplier_ncf')
            ->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])
            ->when(!$includeElectronic, fn ($q) => $q->where('supplier_ncf', 'like', 'B%'))
            ->orderBy('purchase_date')
            ->get();

        foreach ($purchases as $purchase) {
            [$paymentDate, $paymentForm] = $this->purchasePayment($purchase);
            $doc = $purchase->supplier?->document_number ?? '';

            $rows->push([
                $doc,
                $doc ? Dgii::idType($doc) : '',
                $purchase->expense_type ?? '09',
                $purchase->supplier_ncf,
                '',
                $purchase->purchase_date->format('Ymd'),
                $paymentDate,
                $this->money(0),
                $this->money($purchase->subtotal),
                $this->money($purchase->subtotal),
                $this->money($purchase->tax),
                $this->moneyOrBlank($purchase->itbis_withheld),   // ITBIS retenido
                '', '',
                $this->money($purchase->tax),
                '',
                (float) $purchase->isr_withheld > 0 ? (string) $purchase->isr_withholding_type : '', // tipo retención ISR
                $this->moneyOrBlank($purchase->isr_withheld),     // monto retención renta
                '', '', '', '',
                $paymentForm,
            ]);

            $total += (float) $purchase->subtotal;
            $tax += (float) $purchase->tax;
        }

        $expenses = Expense::whereNotNull('ncf')
            ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->when(!$includeElectronic, fn ($q) => $q->where('ncf', 'like', 'B%'))
            ->orderBy('expense_date')
            ->get();

        foreach ($expenses as $expense) {
            $base = round((float) $expense->amount - (float) $expense->tax, 2);
            $isGoods = in_array($expense->expense_type, ['04', '09', '10'], true);

            $rows->push([
                $expense->supplier_document_number ?? '',
                $expense->supplier_document_number ? Dgii::idType($expense->supplier_document_number) : '',
                $expense->expense_type,
                $expense->ncf,
                '',
                $expense->expense_date->format('Ymd'),
                $expense->expense_date->format('Ymd'),
                $this->money($isGoods ? 0 : $base),
                $this->money($isGoods ? $base : 0),
                $this->money($base),
                $this->money($expense->tax),
                $this->moneyOrBlank($expense->itbis_withheld),
                '', '',
                $this->money($expense->tax),
                '',
                (float) $expense->isr_withheld > 0 ? (string) $expense->isr_withholding_type : '',
                $this->moneyOrBlank($expense->isr_withheld),
                '', '', '', '',
                Dgii::purchasePaymentForm($expense->payment_method),
            ]);

            $total += $base;
            $tax += (float) $expense->tax;
        }

        return [
            'type' => '606',
            'period' => $period,
            'columns' => self::COLUMNS_606,
            'rows' => $rows->all(),
            'totals' => [
                'Comprobantes' => $rows->count(),
                'Total facturado' => $total,
                'ITBIS facturado' => $tax,
                'ITBIS retenido (IR-17)' => (float) $purchases->sum('itbis_withheld') + (float) $expenses->sum('itbis_withheld'),
                'ISR retenido (IR-17)' => (float) $purchases->sum('isr_withheld') + (float) $expenses->sum('isr_withheld'),
                'Compras sin NCF (no incluidas)' => Purchase::whereNull('supplier_ncf')
                    ->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])->count(),
            ],
        ];
    }

    /**
     * Fecha de pago y forma de pago 606 de una compra.
     */
    private function purchasePayment(Purchase $purchase): array
    {
        if ($purchase->payment_status !== 'paid') {
            return ['', '04']; // compra a crédito (pendiente)
        }

        if ($purchase->paymentAllocations->isEmpty()) {
            // Pagada al registrarla
            return [$purchase->purchase_date->format('Ymd'), Dgii::purchasePaymentForm($purchase->payment_method)];
        }

        $payments = $purchase->paymentAllocations->pluck('payment');
        $lastDate = $payments->max('payment_date');
        $forms = $payments->map(fn ($p) => Dgii::purchasePaymentForm($p->method))->unique();

        return [Carbon::parse($lastDate)->format('Ymd'), $forms->count() > 1 ? '07' : $forms->first()];
    }

    /* ------------------------------------------------------------------ */
    /* 608 – Anulados                                                      */
    /* ------------------------------------------------------------------ */

    private function report608(string $period, Carbon $from, Carbon $to, bool $includeElectronic): array
    {
        $sales = Sale::whereNotNull('ncf_number')
            ->where('status', 'voided')
            ->whereBetween('voided_at', [$from, $to])
            ->when(!$includeElectronic, fn ($q) => $q->where('ncf_type', 'like', 'B%'))
            ->orderBy('voided_at')
            ->get();

        $rows = $sales->map(fn ($s) => [
            $s->ncf_number,
            $s->created_at->format('Ymd'),
            $s->void_type ?? '04',
        ]);

        return [
            'type' => '608',
            'period' => $period,
            'columns' => self::COLUMNS_608,
            'rows' => $rows->all(),
            'totals' => ['Comprobantes anulados' => $rows->count()],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Exportación                                                         */
    /* ------------------------------------------------------------------ */

    /** TXT del formato de envío: encabezado + detalle separado por "|". */
    public function toTxt(array $report): string
    {
        $rnc = preg_replace('/\D/', '', (string) CompanySetting::current()->rnc);

        $lines = collect($report['rows'])->map(fn ($row) => implode('|', array_map([$this, 'clean'], $row)));
        $lines->prepend(implode('|', [$report['type'], $rnc, $report['period'], count($report['rows'])]));

        return $lines->implode("\r\n") . "\r\n";
    }

    /** CSV con encabezados (Excel en español usa ";" como separador). */
    public function toCsv(array $report): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea acentos

        fputcsv($out, $report['columns'], ';');

        foreach ($report['rows'] as $row) {
            fputcsv($out, array_map([$this, 'clean'], $row), ';');
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    public function filename(array $report, string $extension): string
    {
        $rnc = preg_replace('/\D/', '', (string) CompanySetting::current()->rnc) ?: 'SINRNC';

        return "DGII_F_{$report['type']}_{$rnc}_{$report['period']}.{$extension}";
    }

    private function range(string $period): array
    {
        if (!preg_match('/^\d{6}$/', $period)) {
            throw new \InvalidArgumentException('Período inválido (AAAAMM).');
        }

        // Se fija el día 1: createFromFormat('Ym') usaría el día de hoy y
        // un 31 desbordaría al mes siguiente en meses de 30 días.
        $from = Carbon::create((int) substr($period, 0, 4), (int) substr($period, 4, 2), 1)->startOfDay();

        return [$from, $from->copy()->endOfMonth()];
    }

    private function money($value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /** Campos opcionales del formato: vacío si es cero. */
    private function moneyOrBlank($value): string
    {
        return (float) $value > 0 ? $this->money($value) : '';
    }

    private function clean($value): string
    {
        return str_replace(['|', "\r", "\n", ';'], ' ', (string) $value);
    }
}
