<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Importa productos desde CSV (exportado de Excel). Crea los nuevos y
 * actualiza los existentes (por código de barras o código interno).
 */
class ProductImportService
{
    public const HEADERS = [
        'codigo_barras', 'codigo_interno', 'nombre', 'categoria', 'unidad',
        'precio', 'costo', 'itbis', 'existencia', 'minimo',
    ];

    private const UNIT_ALIASES = [
        'unidad' => 'unit', 'und' => 'unit', 'un' => 'unit', 'unit' => 'unit', '' => 'unit',
        'lb' => 'lb', 'libra' => 'lb', 'libras' => 'lb',
        'kg' => 'kg', 'kilo' => 'kg', 'kilos' => 'kg', 'kilogramo' => 'kg',
        'oz' => 'oz', 'onza' => 'oz', 'onzas' => 'oz',
    ];

    public function __construct(private InventoryService $inventory)
    {
    }

    /**
     * @return array{created:int, updated:int, skipped:int, errors:array<int,string>}
     */
    public function import(string $path, bool $updateStock = false): array
    {
        $handle = fopen($path, 'r');

        if (!$handle) {
            throw new \RuntimeException('No se pudo leer el archivo.');
        }

        $first = fgets($handle);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', (string) $first); // BOM
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

        $headers = array_map(fn ($h) => Str::slug(trim($h), '_'), str_getcsv($first, $delimiter));

        if (!in_array('nombre', $headers, true) || !in_array('precio', $headers, true)) {
            fclose($handle);
            throw new \RuntimeException('El archivo debe tener al menos las columnas "nombre" y "precio". Descargue la plantilla.');
        }

        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        $categories = ProductCategory::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtoupper($name) => $id]);
        $line = 1;

        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;

            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue; // fila vacía
            }

            $row = array_combine($headers, array_pad(array_slice($cells, 0, count($headers)), count($headers), ''));
            $row = array_map(fn ($v) => trim((string) $v), $row);

            $error = $this->validateRow($row);

            if ($error) {
                $result['errors'][$line] = $error;
                $result['skipped']++;
                continue;
            }

            // La categoría se resuelve fuera de la transacción de la fila
            $categoryName = mb_strtoupper($row['categoria'] ?? '') ?: 'GENERAL';

            if (!isset($categories[$categoryName])) {
                $categories[$categoryName] = ProductCategory::create(['name' => $categoryName])->id;
            }

            // Cada fila en su propia transacción: un error no cancela el resto del archivo
            try {
                $categoryId = $categories[$categoryName];
                $outcome = DB::transaction(fn () => $this->saveRow($row, $categoryId, $updateStock));
                $result[$outcome]++;
            } catch (\DomainException $e) {
                $result['errors'][$line] = $e->getMessage();
                $result['skipped']++;
            } catch (\Illuminate\Database\QueryException $e) {
                $result['errors'][$line] = 'Código de barras o código interno duplicado con otro producto.';
                $result['skipped']++;
            }
        }

        fclose($handle);

        ActivityLog::record(
            'product.import',
            "Importó productos: {$result['created']} nuevos, {$result['updated']} actualizados, {$result['skipped']} con error"
        );

        return $result;
    }

    /**
     * @return string 'created' | 'updated'
     */
    private function saveRow(array $row, int $categoryId, bool $updateStock): string
    {
        $barcode = ($row['codigo_barras'] ?? '') ?: null;
        $internal = ($row['codigo_interno'] ?? '') ?: null;

        $product = Product::query()
            ->when($barcode, fn ($q) => $q->where('barcode', $barcode))
            ->when(!$barcode && $internal, fn ($q) => $q->where('internal_code', $internal))
            ->when(!$barcode && !$internal, fn ($q) => $q->where('name', \App\Support\DominicanFormat::upper($row['nombre'])))
            ->lockForUpdate()
            ->first();

        $attributes = array_filter([
            'category_id' => $categoryId,
            'barcode' => $barcode,
            'internal_code' => $internal,
            'name' => $row['nombre'],
            'unit' => self::UNIT_ALIASES[mb_strtolower($row['unidad'] ?? '')] ?? 'unit',
            'sale_price' => $this->number($row['precio']),
            'cost_price' => ($row['costo'] ?? '') !== '' ? $this->number($row['costo']) : null,
            'tax_rate' => $this->taxRate($row['itbis'] ?? ''),
            'min_stock' => ($row['minimo'] ?? '') !== '' ? $this->number($row['minimo']) : null,
        ], fn ($v) => $v !== null);

        $stock = ($row['existencia'] ?? '') !== '' ? $this->number($row['existencia']) : null;

        if ($product) {
            $product->update($attributes);

            if ($updateStock && $stock !== null && abs($stock - (float) $product->stock) > 0.0005) {
                $this->inventory->move($product, round($stock - (float) $product->stock, 4), 'adjustment', 'Importación de productos', $product);
            }

            return 'updated';
        }

        if ($internal && Product::where('internal_code', $internal)->exists()) {
            throw new \DomainException("El código interno {$internal} ya pertenece a otro producto.");
        }

        $product = Product::create($attributes + ['active' => true, 'stock' => 0]);

        if ($stock) {
            $this->inventory->move($product, $stock, 'adjustment', 'Inventario inicial (importación)', $product);
        }

        return 'created';
    }

    private function validateRow(array $row): ?string
    {
        if (($row['nombre'] ?? '') === '') {
            return 'Falta el nombre.';
        }

        if (!is_numeric($this->normalize($row['precio'] ?? '')) || (float) $this->normalize($row['precio']) < 0) {
            return "Precio inválido: \"{$row['precio']}\".";
        }

        foreach (['costo', 'existencia', 'minimo'] as $field) {
            if (($row[$field] ?? '') !== ''
                && (!is_numeric($this->normalize($row[$field])) || (float) $this->normalize($row[$field]) < 0)) {
                return ucfirst($field) . " inválido: \"{$row[$field]}\" (no puede ser negativo).";
            }
        }

        if (($row['unidad'] ?? '') !== '' && !isset(self::UNIT_ALIASES[mb_strtolower($row['unidad'])])) {
            return "Unidad desconocida: \"{$row['unidad']}\" (use unidad, lb, oz o kg).";
        }

        if (($row['itbis'] ?? '') !== '' && $this->taxRate($row['itbis']) === null) {
            return "ITBIS inválido: \"{$row['itbis']}\" (use 18, 16 o 0/exento).";
        }

        return null;
    }

    private function taxRate(string $value): ?int
    {
        $v = mb_strtolower(trim(str_replace('%', '', $value)));

        return match (true) {
            $v === '' => 18,
            in_array($v, ['0', 'e', 'exento', 'no'], true) => 0,
            in_array($v, ['16', '0.16'], true) => 16,
            in_array($v, ['18', '0.18', 'si', 'sí'], true) => 18,
            default => null,
        };
    }

    /** Acepta "1,250.50", "1250,50" y "1250.50". */
    private function normalize(string $value): string
    {
        $value = str_replace(['RD$', '$', ' '], '', $value);

        if (str_contains($value, ',') && str_contains($value, '.')) {
            return str_replace(',', '', $value);
        }

        return str_replace(',', '.', $value);
    }

    private function number(string $value): float
    {
        return round((float) $this->normalize($value), 4);
    }
}
