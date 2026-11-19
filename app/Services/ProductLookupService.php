<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Product;

/**
 * Resuelve lo que escanea o escribe el cajero:
 *  - código de barras normal (EAN/UPC)
 *  - código interno / PLU
 *  - etiqueta de balanza con peso o precio embebido (EAN-13 con prefijo 2)
 */
class ProductLookupService
{
    /**
     * @return array{product: Product, quantity: float|null, unit: string|null}|null
     *         unit = clave de la presentación si se escaneó el código de una caja/paquete
     */
    public function lookup(string $code): ?array
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        $product = Product::active()
            ->where(fn ($q) => $q->where('barcode', $code)->orWhere('internal_code', $code))
            ->first();

        if ($product) {
            return ['product' => $product, 'quantity' => null, 'unit' => null];
        }

        // Código de barras de una presentación (la caja trae otro EAN)
        $presentation = \App\Models\ProductPresentation::where('barcode', $code)
            ->where('active', true)
            ->where('sellable', true)
            ->whereHas('product', fn ($q) => $q->where('active', true))
            ->with('product')
            ->first();

        if ($presentation) {
            return ['product' => $presentation->product, 'quantity' => null, 'unit' => 'p:' . $presentation->id];
        }

        $scale = $this->lookupScaleLabel($code);

        return $scale ? $scale + ['unit' => null] : null;
    }

    /**
     * Etiqueta de balanza. Formato típico EAN-13:
     *   P CCCCC VVVVV D
     *   P = prefijo (2), C = código del artículo, V = peso o precio, D = dígito verificador
     */
    public function lookupScaleLabel(string $code): ?array
    {
        $settings = CompanySetting::current();

        if (!$settings->scale_barcode_enabled) {
            return null;
        }

        $parsed = $this->parseScaleLabel($code, [
            'prefix' => (string) $settings->scale_barcode_prefix,
            'item_length' => (int) $settings->scale_item_code_length,
            'value_type' => (string) $settings->scale_value_type,
            'decimals' => (int) $settings->scale_value_decimals,
        ]);

        return $parsed['ok'] ? ['product' => $parsed['product'], 'quantity' => $parsed['quantity']] : null;
    }

    /**
     * Interpreta una etiqueta de balanza con la configuración indicada y
     * explica el resultado (se usa también en el probador de Empresa).
     *
     * @param array{prefix:string, item_length:int, value_type:string, decimals:int} $config
     */
    public function parseScaleLabel(string $code, array $config): array
    {
        $code = trim($code);
        $prefix = $config['prefix'];
        $itemLength = $config['item_length'];
        $fail = fn (string $reason, array $extra = []) => ['ok' => false, 'reason' => $reason] + $extra;

        if (!ctype_digit($code) || strlen($code) !== 13) {
            return $fail('La etiqueta debe tener exactamente 13 dígitos (EAN-13). Tiene ' . strlen($code) . '.');
        }

        if ($prefix === '' || !str_starts_with($code, $prefix)) {
            return $fail("La etiqueta no empieza con el prefijo «{$prefix}».");
        }

        if (!$this->validEan13($code)) {
            return $fail('El dígito verificador no coincide; puede ser un error de lectura o la balanza no usa EAN-13 estándar.');
        }

        $valueLength = 12 - strlen($prefix) - $itemLength;

        if ($valueLength < 3) {
            return $fail('Con ese prefijo y largo de código no quedan dígitos suficientes para el peso/precio.');
        }

        $itemCode = substr($code, strlen($prefix), $itemLength);
        $value = (int) substr($code, strlen($prefix) + $itemLength, $valueLength);

        $product = Product::active()
            ->where(fn ($q) => $q->where('internal_code', $itemCode)->orWhere('internal_code', ltrim($itemCode, '0')))
            ->first();

        $info = ['item_code' => $itemCode, 'raw_value' => $value];

        if ($config['value_type'] === 'price') {
            $info['price'] = $value / 100; // la etiqueta trae el precio total en centavos
        } else {
            $info['weight'] = $value / (10 ** $config['decimals']);
        }

        if (!$product) {
            return $fail("No hay un producto activo con código interno «{$itemCode}».", $info);
        }

        $quantity = $config['value_type'] === 'price'
            // 4 decimales: así cantidad x precio vuelve a dar lo impreso en la etiqueta
            ? ((float) $product->sale_price > 0 ? round($info['price'] / (float) $product->sale_price, 4) : 0)
            : $info['weight'];

        if ($quantity <= 0) {
            return $fail('La cantidad leída es cero.', $info);
        }

        return ['ok' => true, 'product' => $product, 'quantity' => $quantity] + $info;
    }

    private function validEan13(string $code): bool
    {
        $sum = 0;

        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $code[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10 === (int) $code[12];
    }

    public function toArray(Product $product, ?float $quantity = null, ?string $unit = null): array
    {
        $product->loadMissing('presentations');

        return [
            'id' => $product->id,
            'name' => $product->name,
            'barcode' => $product->barcode,
            'internal_code' => $product->internal_code,
            'unit' => $product->unit,
            'is_weighted' => $product->is_weighted,
            'price' => (float) $product->sale_price,
            'tax_rate' => (float) $product->tax_rate,
            'stock' => (float) $product->stock,
            'allow_price_change' => (bool) $product->allow_price_change,
            'quantity' => $quantity,
            // Unidades en que se puede vender (base, lb/oz/kg, presentaciones)
            'units' => collect($product->unitOptions('sale'))
                ->map(fn ($o) => collect($o)->only(['key', 'label', 'factor', 'price', 'own_price', 'integer'])->all())
                ->values()
                ->all(),
            // Unidad con la que se agrega (p. ej. se escaneó el código de la caja)
            'selected_unit' => $unit ?? 'base',
        ];
    }
}
