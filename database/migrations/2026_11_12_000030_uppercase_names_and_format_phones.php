<?php

use App\Support\DominicanFormat;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pasa a MAYÚSCULA los nombres, direcciones y notas ya guardados de clientes,
 * suplidores y productos, y deja los teléfonos como 809-555-1234.
 * Las ventas, compras y pre-cuentas ya emitidas NO se tocan: guardan una copia
 * del nombre tal como salió en el comprobante.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'customers' => ['upper' => ['full_name', 'address', 'notes'], 'phone' => ['phone']],
        'suppliers' => ['upper' => ['name', 'contact_name', 'address', 'notes'], 'phone' => ['phone']],
        'products' => ['upper' => ['name', 'description'], 'phone' => []],
        'product_categories' => ['upper' => ['name', 'description'], 'phone' => []],
        'product_presentations' => ['upper' => ['name'], 'phone' => []],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $cols) {
            $all = array_merge($cols['upper'], $cols['phone']);

            DB::table($table)->select(array_merge(['id'], $all))->orderBy('id')
                ->chunkById(500, function ($rows) use ($table, $cols) {
                    foreach ($rows as $row) {
                        $changes = [];
                        foreach ($cols['upper'] as $col) {
                            if ($row->$col !== null && ($new = DominicanFormat::upper($row->$col)) !== $row->$col) {
                                $changes[$col] = $new;
                            }
                        }
                        foreach ($cols['phone'] as $col) {
                            if ($row->$col !== null && ($new = DominicanFormat::phone($row->$col)) !== $row->$col) {
                                $changes[$col] = $new;
                            }
                        }
                        if ($changes) {
                            DB::table($table)->where('id', $row->id)->update($changes);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        // No se puede saber cómo estaban escritos antes; no hay vuelta atrás.
    }
};
