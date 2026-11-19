<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    /** Las claves (PSFE y certificado) nunca se envían a vistas ni JSON. */
    protected $hidden = ['ecf_api_key', 'ecf_certificate_password'];

    protected $fillable = [
        'name',
        'commercial_name',
        'rnc',
        'phone',
        'email',
        'website',
        'address',
        'logo',
        'facebook',
        'instagram',
        'currency',
        'receipt_footer',
        'ncf_enabled',
        'ecf_enabled',
        'ecf_provider',
        'ecf_environment',
        'ecf_api_url',
        'ecf_api_key',
        'ecf_certificate_path',
        'ecf_certificate_password',
        'allow_negative_stock',
        'closed_until',
        'scale_barcode_enabled',
        'scale_barcode_prefix',
        'scale_item_code_length',
        'scale_value_type',
        'scale_value_decimals',
        'inventory_mode',
        'service_charge_rate',
        'kitchen_output',
        'bar_output',
    ];

    /** Inventario: "solo vender" (no lleva existencias) o por recetas */
    public const INVENTORY_MODES = [
        'none' => 'Solo vender (sin inventario)',
        'recipes' => 'Inventario por recetas',
    ];

    /** Cómo le llegan las comandas a cada estación */
    public const STATION_OUTPUTS = [
        'screen' => 'Pantalla',
        'printer' => 'Impresora',
        'both' => 'Pantalla e impresora',
    ];

    public function tracksInventory(): bool
    {
        return $this->inventory_mode === 'recipes';
    }

    public function stationOutput(string $station): string
    {
        return (string) ($this->{$station . '_output'} ?? 'screen');
    }

    protected $casts = [
        'ncf_enabled' => 'boolean',
        'ecf_enabled' => 'boolean',
        'ecf_api_key' => 'encrypted',
        'ecf_certificate_password' => 'encrypted',
        'allow_negative_stock' => 'boolean',
        'closed_until' => 'date',
        'scale_barcode_enabled' => 'boolean',
        'scale_item_code_length' => 'integer',
        'scale_value_decimals' => 'integer',
        'service_charge_rate' => 'decimal:2',
    ];

    /**
     * Configuración vigente (una sola fila). Devuelve una instancia vacía si
     * aún no se ha configurado la empresa, para no romper vistas.
     */
    public static function current(): self
    {
        return static::first() ?? new static(['name' => config('app.name'), 'allow_negative_stock' => true]);
    }
}
