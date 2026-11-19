<?php

namespace App\Services\Ecf;

use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Model;

/**
 * Construye el documento e-CF con los nombres de campos del formato XML
 * de la DGII (Encabezado / DetallesItems / InformacionReferencia). El PSFE
 * lo convierte a XML, lo firma y lo envía.
 *
 * Convenciones:
 *  - Montos con 2 decimales; fechas dd-mm-AAAA.
 *  - IndicadorMontoGravado = 1: los precios unitarios incluyen ITBIS.
 *  - IndicadorFacturacion: 1 = ITBIS 18%, 2 = ITBIS 16%, 4 = exento.
 */
class EcfPayloadBuilder
{
    /** Formas de pago e-CF */
    private const PAYMENT_FORMS = [
        'cash' => 1,
        'check' => 2,
        'transfer' => 2,
        'card' => 3,
        'credit' => 4,
        'account' => 4,
    ];

    public function build(Model $document): array
    {
        return match (true) {
            $document instanceof Sale => $this->fromSale($document),
            $document instanceof CreditNote => $this->fromCreditNote($document),
            default => throw new \InvalidArgumentException('Documento no soportado para e-CF.'),
        };
    }

    private function fromSale(Sale $sale): array
    {
        $sale->loadMissing('items', 'payments');

        $items = $sale->items->map(fn ($i) => [
            'quantity' => (float) $i->quantity,
            'unit' => $i->unit,
            'name' => $i->description . ($i->unit_name && $i->presentation_id ? ' (' . $i->unit_name . ')' : ''),
            'unit_price' => (float) $i->unit_price,
            'discount' => (float) $i->discount,
            'total' => (float) $i->total,
            'tax' => (float) $i->tax,
            'rate' => (float) $i->tax_rate,
        ]);

        $paymentForms = $sale->payments
            ->groupBy(fn ($p) => self::PAYMENT_FORMS[$p->method] ?? 8)
            ->map(fn ($group, $form) => ['FormaPago' => (int) $form, 'MontoPago' => $this->m($group->sum('amount'))])
            ->values()
            ->all();

        $isCredit = (float) $sale->balance_due > 0;

        $payload = $this->base(
            type: $sale->ncf_type,
            encf: $sale->ncf_number,
            expiration: $sale->ncf_expiration_date,
            date: $sale->created_at,
            buyerDocument: $sale->customer_document_number,
            buyerName: $sale->customer_name,
            items: $items,
            idDocExtra: array_filter([
                'TipoPago' => $isCredit ? 2 : 1,
                'FechaLimitePago' => $isCredit && $sale->due_date ? $sale->due_date->format('d-m-Y') : null,
                'TablaFormasPago' => ['FormaDePago' => $paymentForms],
            ]),
            serviceCharge: (float) $sale->service_charge,
        );

        $payload['_meta'] = $this->meta($sale, $sale->total);

        return $payload;
    }

    private function fromCreditNote(CreditNote $note): array
    {
        $note->loadMissing('items', 'sale');
        $sale = $note->sale;

        $items = $note->items->map(fn ($i) => [
            'quantity' => (float) $i->quantity,
            'unit' => $i->unit,
            'name' => $i->description . ($i->unit_name && $i->unit === 'unit' ? ' (' . $i->unit_name . ')' : ''),
            'unit_price' => round((float) $i->total / max((float) $i->quantity, 0.001), 2),
            'discount' => 0.0,
            'total' => (float) $i->total,
            'tax' => (float) $i->tax,
            'rate' => (float) $i->tax_rate,
        ]);

        $payload = $this->base(
            type: $note->ncf_type,
            encf: $note->ncf_number,
            expiration: $note->ncf_expiration_date,
            date: $note->created_at,
            buyerDocument: $sale->customer_document_number,
            buyerName: $sale->customer_name,
            items: $items,
            idDocExtra: [
                'TipoPago' => 1, // la devolución se liquida al contado (efectivo, tarjeta o crédito a la cuenta)
                // Indicador de si la NC se emite dentro de los 30 días de la factura
                'IndicadorNotaCredito' => $note->created_at->diffInDays($sale->created_at, true) > 30 ? 1 : 0,
            ],
        );

        $isFullReturn = abs((float) $note->total - (float) $sale->total) < 0.005;

        $payload['ECF']['InformacionReferencia'] = [
            'NCFModificado' => $note->modified_ncf,
            'FechaNCFModificado' => $sale->created_at->format('d-m-Y'),
            // 1 = anula el NCF modificado; 3 = corrige montos (devolución parcial)
            'CodigoModificacion' => $isFullReturn ? 1 : 3,
            'RazonModificacion' => mb_substr($note->reason, 0, 90),
        ];

        $payload['_meta'] = $this->meta($note, $note->total);

        return $payload;
    }

    /**
     * @param  float  $serviceCharge  Propina legal. En el e-CF va como impuesto adicional código 001
     *                                (tabla CodificacionTipoImpuestos del XSD): en cada ítem y en los totales.
     */
    private function base(string $type, string $encf, $expiration, $date, ?string $buyerDocument, ?string $buyerName, $items, array $idDocExtra, float $serviceCharge = 0): array
    {
        $company = CompanySetting::current();
        $rnc = preg_replace('/\D/', '', (string) $company->rnc);

        if ($rnc === '') {
            throw new \DomainException('Configure el RNC de la empresa antes de emitir e-CF.');
        }

        $byRate = fn (float $rate) => $items->filter(fn ($i) => abs($i['rate'] - $rate) < 0.001);

        $base18 = $byRate(18)->sum(fn ($i) => $i['total'] - $i['tax']);
        $tax18 = $byRate(18)->sum('tax');
        $base16 = $byRate(16)->sum(fn ($i) => $i['total'] - $i['tax']);
        $tax16 = $byRate(16)->sum('tax');
        $exempt = $byRate(0)->sum('total');
        $total = $items->sum('total') + $serviceCharge;
        $tip = $serviceCharge > 0.004;

        $detail = $items->values()->map(function ($i, $n) use ($tip) {
            // La DGII acepta cantidades con 2 decimales como máximo. En ventas por peso
            // (1.235 lb) se redondea la cantidad y el precio unitario (4 decimales)
            // se recalcula para que cantidad x precio siga dando el mismo monto.
            $quantity = round($i['quantity'], 2);
            $unitPrice = abs($quantity - $i['quantity']) > 0.000001 && $quantity > 0
                ? number_format(($i['total'] + $i['discount']) / $quantity, 4, '.', '')
                : $this->m($i['unit_price']);

            return array_filter([
                'NumeroLinea' => $n + 1,
                'IndicadorFacturacion' => $i['rate'] >= 17.99 ? 1 : ($i['rate'] >= 15.99 ? 2 : 4),
                'NombreItem' => mb_substr($i['name'], 0, 80),
                'IndicadorBienoServicio' => 1, // bien
                'CantidadItem' => $this->q(max($quantity, 0.01)),
                // Unidad interna; el PSFE la traduce a la tabla de unidades de la DGII (no va en el XML)
                'UnidadMedidaInterna' => $i['unit'],
                'PrecioUnitarioItem' => $unitPrice,
                'DescuentoMonto' => $i['discount'] > 0 ? $this->m($i['discount']) : null,
                'TablaImpuestoAdicional' => $tip ? ['ImpuestoAdicional' => [['TipoImpuesto' => '001']]] : null,
                'MontoItem' => $this->m($i['total']),
            ], fn ($v) => $v !== null);
        })->all();

        $phone = preg_replace('/\D/', '', (string) $company->phone);
        $phone = strlen($phone) === 10 ? substr($phone, 0, 3) . '-' . substr($phone, 3, 3) . '-' . substr($phone, 6) : null;
        $email = filter_var(trim((string) $company->email), FILTER_VALIDATE_EMAIL) ?: null;

        $buyerDocument = preg_replace('/\D/', '', (string) $buyerDocument) ?: null;

        return [
            'ECF' => [
                'Encabezado' => array_filter([
                    'Version' => '1.0',
                    'IdDoc' => array_merge([
                        'TipoeCF' => substr($type, 1),
                        'eNCF' => $encf,
                        'FechaVencimientoSecuencia' => $expiration?->format('d-m-Y'),
                        'IndicadorMontoGravado' => 1,
                        'TipoIngresos' => '01',
                    ], $idDocExtra),
                    'Emisor' => array_filter([
                        'RNCEmisor' => $rnc,
                        'RazonSocialEmisor' => mb_substr((string) $company->name, 0, 150),
                        'NombreComercial' => $company->commercial_name ? mb_substr($company->commercial_name, 0, 150) : null,
                        'DireccionEmisor' => $company->address ? mb_substr(trim(preg_replace('/\s+/', ' ', $company->address)), 0, 100) : null,
                        'TablaTelefonoEmisor' => $phone ? ['TelefonoEmisor' => [$phone]] : null,
                        'CorreoEmisor' => $email && mb_strlen($email) <= 80 ? $email : null,
                        'FechaEmision' => $date->format('d-m-Y'),
                    ]),
                    'Comprador' => $buyerDocument ? array_filter([
                        'RNCComprador' => $buyerDocument,
                        'RazonSocialComprador' => $buyerName ? mb_substr($buyerName, 0, 150) : null,
                    ]) : null,
                    'Totales' => array_filter([
                        'MontoGravadoTotal' => $this->m($base18 + $base16),
                        'MontoGravadoI1' => $base18 > 0 ? $this->m($base18) : null,
                        'MontoGravadoI2' => $base16 > 0 ? $this->m($base16) : null,
                        'MontoExento' => $exempt > 0 ? $this->m($exempt) : null,
                        'ITBIS1' => $base18 > 0 ? 18 : null,
                        'ITBIS2' => $base16 > 0 ? 16 : null,
                        'TotalITBIS' => $this->m($tax18 + $tax16),
                        'TotalITBIS1' => $base18 > 0 ? $this->m($tax18) : null,
                        'TotalITBIS2' => $base16 > 0 ? $this->m($tax16) : null,
                        'MontoImpuestoAdicional' => $tip ? $this->m($serviceCharge) : null,
                        'ImpuestosAdicionales' => $tip ? ['ImpuestoAdicional' => [[
                            'TipoImpuesto' => '001', // propina legal
                            'TasaImpuestoAdicional' => $this->m(CompanySetting::current()->service_charge_rate ?: 10),
                            'OtrosImpuestosAdicionales' => $this->m($serviceCharge),
                        ]]] : null,
                        'MontoTotal' => $this->m($total),
                    ], fn ($v) => $v !== null),
                ], fn ($v) => $v !== null), // sin comprador en consumo final
                'DetallesItems' => ['Item' => $detail],
            ],
        ];
    }

    /**
     * Metadatos para el PSFE (no forman parte del XML):
     * si es factura de consumo menor a RD$250,000 se envía como RFCE.
     */
    private function meta(Model $document, $total): array
    {
        $type = $document->ncf_type;

        return [
            'documento_interno' => $document->number ?? $document->invoice_number,
            'resumen_consumo' => $type === 'E32' && (float) $total < (float) config('pos.final_consumer_id_threshold'),
            'ambiente' => CompanySetting::current()->ecf_environment,
        ];
    }

    private function m($value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /** Cantidad: hasta 2 decimales, sin ceros sobrantes (2, 1.5, 1.24) */
    private function q(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
