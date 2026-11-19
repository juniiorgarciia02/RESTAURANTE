<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use Concerns\NormalizesText;

    protected array $uppercase = ['name', 'description'];

    /** Unidad base: en esta unidad se lleva el inventario, el costo y el precio. */
    public const UNITS = [
        'unit' => 'Unidad',
        'lb' => 'Libra',
        'oz' => 'Onza',
        'kg' => 'Kilogramo',
    ];

    /** Equivalencia de las unidades de peso, en libras. */
    public const WEIGHT_IN_LB = [
        'lb' => 1,
        'oz' => 0.0625,
        'kg' => 2.20462262,
    ];

    public const TAX_RATES = [
        '18' => 'ITBIS 18%',
        '16' => 'ITBIS 16%',
        '0' => 'Exento',
    ];

    protected $fillable = [
        'category_id',
        'barcode',
        'internal_code',
        'name',
        'description',
        'unit',
        'sale_price',
        'wholesale_price',
        'wholesale_min_qty',
        'cost_price',
        'tax_rate',
        'stock',
        'min_stock',
        'allow_price_change',
        'active',
        'kind',
        'station',
        'sort',
    ];

    /** Tipo de producto en el restaurante */
    public const KINDS = [
        'dish' => 'Plato o preparado (con receta)',
        'direct' => 'Se vende tal cual (cerveza, refresco)',
        'ingredient' => 'Insumo (no se vende)',
    ];

    protected $casts = [
        'sale_price' => 'decimal:2',
        'wholesale_price' => 'decimal:2',
        'wholesale_min_qty' => 'decimal:4',
        'cost_price' => 'decimal:4',
        'tax_rate' => 'decimal:2',
        'stock' => 'decimal:4',
        'min_stock' => 'decimal:4',
        'allow_price_change' => 'boolean',
        'active' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function inventoryMovements()
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function presentations()
    {
        return $this->hasMany(ProductPresentation::class)->orderBy('factor');
    }

    public function promotions()
    {
        return $this->hasMany(Promotion::class);
    }

    /** Ingredientes del plato (inventario por recetas) */
    public function recipeItems()
    {
        return $this->hasMany(RecipeItem::class);
    }

    public function modifierGroups()
    {
        return $this->belongsToMany(ModifierGroup::class)->withPivot('sort')->orderByPivot('sort');
    }

    /** Estación donde se prepara: la del producto o la de su categoría */
    public function getPrepStationAttribute(): string
    {
        return $this->station ?: ($this->category?->station ?: 'kitchen');
    }

    /** Aparece en el menú de meseros y caja (los insumos no se venden) */
    public function scopeOnMenu($query)
    {
        return $query->where('active', true)->where('kind', '!=', 'ingredient');
    }

    /** Oferta vigente de cada tipo (si hay varias, la más reciente). */
    public function currentPromotion(string $type): ?Promotion
    {
        $promotions = $this->relationLoaded('promotions')
            ? $this->promotions->filter(fn ($p) => $p->is_current)
            : $this->promotions()->current()->get();

        return $promotions->where('type', $type)->sortByDesc('id')->first();
    }

    public function getIsWeightedAttribute(): bool
    {
        return isset(self::WEIGHT_IN_LB[$this->unit]);
    }

    public function getUnitLabelAttribute(): string
    {
        return self::UNITS[$this->unit] ?? $this->unit;
    }

    public function getIsLowStockAttribute(): bool
    {
        return (float) $this->stock <= (float) $this->min_stock;
    }

    /**
     * Formatea una cantidad en unidad base: enteros para unidades, hasta 3
     * decimales para peso (4 si hace falta, p. ej. 0.0625 lb = 1 oz).
     */
    public function formatQuantity($quantity): string
    {
        if (!$this->is_weighted) {
            return number_format((float) $quantity, 0);
        }

        $q = round((float) $quantity, 4);
        $decimals = abs($q * 1000 - round($q * 1000)) > 0.0001 ? 4 : 3;

        return number_format($q, $decimals);
    }

    /**
     * Unidades en que se puede vender (o comprar) el producto:
     *  - la unidad base;
     *  - si es por peso, las otras unidades de peso (lb, oz, kg) convertidas;
     *  - las presentaciones activas (Caja x24...).
     *
     * key: 'base' | 'w:oz' | 'p:{id}'
     *
     * @return array<int, array{key:string, label:string, unit:string, factor:float, price:float, own_price:bool, integer:bool, presentation_id:int|null, barcode:?string}>
     */
    public function unitOptions(string $purpose = 'sale'): array
    {
        $price = (float) $this->sale_price;

        $options = [[
            'key' => 'base',
            'label' => $this->is_weighted ? $this->unit : 'Unidad',
            'unit' => $this->unit,
            'factor' => 1.0,
            'price' => $price,
            'own_price' => false,
            'integer' => !$this->is_weighted,
            'presentation_id' => null,
            'barcode' => $this->barcode,
        ]];

        if ($this->is_weighted) {
            foreach (self::WEIGHT_IN_LB as $code => $inLb) {
                if ($code === $this->unit) {
                    continue;
                }

                $factor = $inLb / self::WEIGHT_IN_LB[$this->unit];

                $options[] = [
                    'key' => 'w:' . $code,
                    'label' => $code,
                    'unit' => $code,
                    'factor' => $factor,
                    'price' => round($price * $factor, 4),
                    'own_price' => false,
                    'integer' => false,
                    'presentation_id' => null,
                    'barcode' => null,
                ];
            }
        }

        $flag = $purpose === 'purchase' ? 'purchasable' : 'sellable';

        foreach ($this->presentations as $p) {
            if (!$p->active || !$p->{$flag}) {
                continue;
            }

            $ownPrice = $p->sale_price !== null;

            $options[] = [
                'key' => 'p:' . $p->id,
                'label' => $p->label,
                'unit' => 'unit',
                'factor' => (float) $p->factor,
                'price' => $ownPrice ? (float) $p->sale_price : round($price * (float) $p->factor, 4),
                'own_price' => $ownPrice,
                'integer' => true,
                'presentation_id' => $p->id,
                'barcode' => $p->barcode,
            ];
        }

        return $options;
    }

    /**
     * Busca una de las unidades de unitOptions() por su clave. Acepta también
     * el código de unidad de peso suelto ("oz") por comodidad.
     */
    public function unitOption(?string $key, string $purpose = 'sale'): ?array
    {
        $key = trim((string) $key);

        if ($key === '' || $key === $this->unit) {
            $key = 'base';
        } elseif (isset(self::WEIGHT_IN_LB[$key])) {
            $key = 'w:' . $key;
        }

        foreach ($this->unitOptions($purpose) as $option) {
            if ($option['key'] === $key) {
                return $option;
            }
        }

        return null;
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function ($q) use ($term) {
            $q->where('barcode', $term)
                ->orWhere('internal_code', $term)
                ->orWhere('name', 'like', '%' . $term . '%')
                ->orWhereHas('presentations', fn ($p) => $p->where('barcode', $term));
        });
    }
}
