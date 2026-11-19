<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pre-cuenta / cotización. NO es venta: no lleva NCF, no cobra y no mueve
 * inventario ni caja. Solo la factura que se genera al pagar hace eso.
 */
class Quote extends Model
{
    public const STATUSES = [
        'pending' => 'Pendiente',
        'invoiced' => 'Facturada',
        'expired' => 'Vencida',
        'voided' => 'Anulada',
    ];

    protected $fillable = [
        'number', 'customer_id', 'customer_name', 'status', 'valid_until',
        'subtotal', 'discount', 'tax', 'total', 'savings',
        'sale_id', 'invoiced_at', 'void_reason', 'voided_by', 'voided_at', 'notes', 'created_by',
    ];

    protected $casts = [
        'valid_until' => 'date',
        'invoiced_at' => 'datetime',
        'voided_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
        'savings' => 'decimal:2',
    ];

    public function items()
    {
        return $this->hasMany(QuoteItem::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Estado efectivo: una pendiente cuya validez pasó está "vencida". */
    public function getEffectiveStatusAttribute(): string
    {
        return $this->status === 'pending' && $this->valid_until->lt(today()) ? 'expired' : $this->status;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->effective_status] ?? $this->effective_status;
    }

    public function getIsUsableAttribute(): bool
    {
        return $this->effective_status === 'pending';
    }

    /**
     * Acepta lo que escanea o escribe la cajera: "PC-00000045", "PC45", "pc 45".
     */
    public static function findByCode(string $code): ?self
    {
        if (!preg_match('/^\s*PC\s*-?\s*0*(\d+)\s*$/i', $code, $m)) {
            return null;
        }

        return static::where('number', self::formatNumber((int) $m[1]))->first();
    }

    /** Máximo de artículos listados en el mensaje (los enlaces muy largos fallan). */
    public const WHATSAPP_MAX_ITEMS = 60;

    /**
     * Texto de la pre-cuenta para WhatsApp (*negrita* y _cursiva_ son formato de WhatsApp).
     */
    public function whatsappText(CompanySetting $company): string
    {
        $money = fn ($v) => 'RD$ ' . number_format((float) $v, 2);
        $items = $this->items;

        $lines = [
            '*' . ($company->commercial_name ?: $company->name) . '*',
            'Pre-cuenta *' . $this->number . '*',
            '_NO ES FACTURA_',
            '',
        ];

        foreach ($items->take(self::WHATSAPP_MAX_ITEMS) as $item) {
            $lines[] = '• ' . $item->formatted_quantity . ' ' . $item->description . ' = ' . $money($item->total);
            if ($item->price_label) {
                $lines[] = '   _' . $item->price_label . '_';
            }
        }

        if ($items->count() > self::WHATSAPP_MAX_ITEMS) {
            $lines[] = '… y ' . ($items->count() - self::WHATSAPP_MAX_ITEMS) . ' artículos más';
        }

        $lines[] = '';
        $lines[] = 'Subtotal: ' . $money($this->subtotal);
        $lines[] = 'ITBIS: ' . $money($this->tax);
        $lines[] = '*TOTAL: ' . $money($this->total) . '*';
        if ((float) $this->savings > 0) {
            $lines[] = 'Ahorro en ofertas: ' . $money($this->savings);
        }
        $lines[] = '';
        $lines[] = 'Precios válidos hasta el ' . $this->valid_until->format('d/m/Y') . '.';
        $lines[] = 'Para facturar, presente el número ' . $this->number . ' en caja.';
        if ($company->phone) {
            $lines[] = 'Tel: ' . $company->phone;
        }

        return implode("\n", $lines);
    }

    public static function formatNumber(int $id): string
    {
        return 'PC-' . str_pad((string) $id, 8, '0', STR_PAD_LEFT);
    }
}
