<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * e-CF o aprobación comercial recibida en los servicios públicos /fe/... (ver EcfReceptor).
 */
class EcfReceivedDocument extends Model
{
    public const STATUS_LABELS = [
        'received' => 'Recibido',
        'not_received' => 'No recibido',
        'approved' => 'Aprobado',
        'rejected' => 'Rechazado',
    ];

    protected $guarded = [];

    protected $casts = [
        'total' => 'decimal:2',
    ];
}
