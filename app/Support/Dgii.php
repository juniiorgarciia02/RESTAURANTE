<?php

namespace App\Support;

/**
 * Catálogos de la DGII usados en los formatos 606, 607 y 608.
 * Fuente: Norma General 07-2018 y los formatos de envío de datos.
 * Verifique con el contador contra la versión vigente de la herramienta DGII.
 */
final class Dgii
{
    /** 606 – Tipo de bienes y servicios comprados */
    public const EXPENSE_TYPES = [
        '01' => '01 - Gastos de personal',
        '02' => '02 - Gastos por trabajos, suministros y servicios',
        '03' => '03 - Arrendamientos',
        '04' => '04 - Gastos de activos fijos',
        '05' => '05 - Gastos de representación',
        '06' => '06 - Otras deducciones admitidas',
        '07' => '07 - Gastos financieros',
        '08' => '08 - Gastos extraordinarios',
        '09' => '09 - Compras y gastos que formarán parte del costo de venta',
        '10' => '10 - Adquisiciones de activos',
        '11' => '11 - Gastos de seguros',
    ];

    /** 606 – Forma de pago */
    public const PURCHASE_PAYMENT_FORMS = [
        '01' => 'Efectivo',
        '02' => 'Cheques/Transferencias/Depósito',
        '03' => 'Tarjeta crédito/débito',
        '04' => 'Compra a crédito',
        '05' => 'Permuta',
        '06' => 'Nota de crédito',
        '07' => 'Mixto',
    ];

    /** 606 – Tipo de retención en ISR (verificar códigos vigentes con el contador) */
    public const ISR_WITHHOLDING_TYPES = [
        '01' => '01 - Alquileres',
        '02' => '02 - Honorarios por servicios independientes',
        '03' => '03 - Otras rentas',
        '04' => '04 - Otras rentas (rentas presuntas)',
        '05' => '05 - Intereses pagados a personas jurídicas residentes',
        '06' => '06 - Intereses pagados a personas físicas residentes',
        '07' => '07 - Retención por proveedores del Estado',
        '08' => '08 - Juegos telefónicos',
    ];

    /** 608 – Tipo de anulación */
    public const VOID_TYPES = [
        '01' => '01 - Deterioro de factura preimpresa',
        '02' => '02 - Errores de impresión (factura preimpresa)',
        '03' => '03 - Impresión defectuosa',
        '04' => '04 - Corrección de la información',
        '05' => '05 - Cambio de productos',
        '06' => '06 - Devolución de productos',
        '07' => '07 - Omisión de productos',
        '08' => '08 - Errores en secuencia de NCF',
        '09' => '09 - Por cese de operaciones',
        '10' => '10 - Pérdida o hurto de talonarios',
    ];

    /** Método interno de pago → forma de pago 606 */
    public static function purchasePaymentForm(?string $method): string
    {
        return match ($method) {
            'cash' => '01',
            'transfer', 'check' => '02',
            'card' => '03',
            default => '04',
        };
    }

    /** 1 = RNC, 2 = Cédula, 3 = Pasaporte/otro */
    public static function idType(?string $documentNumber, ?string $documentType = null): string
    {
        if ($documentType === 'pasaporte') {
            return '3';
        }

        return strlen((string) $documentNumber) === 11 ? '2' : '1';
    }
}
