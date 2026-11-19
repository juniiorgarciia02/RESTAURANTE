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
    ];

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
