<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VarianteSku extends Model
{
    protected $connection = 'mysql';

    use HasFactory;

    protected $table = 'variantes_sku';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'producto_id',
        'sku',
        'descripcion',
        'precio',
        'activa',
        'imagen',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'activa' => 'boolean',
        ];
    }

    /**
     * Producto padre de la variante.
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    /**
     * Existencias de esta variante distribuidas por sucursal.
     */
    public function existencias(): HasMany
    {
        return $this->hasMany(Existencia::class, 'variante_sku_id');
    }

    /**
     * Elementos en carritos de compra asociados a este SKU.
     */
    public function carritoItems(): HasMany
    {
        return $this->hasMany(CarritoItem::class, 'variante_sku_id');
    }

    /**
     * Líneas de detalle de pedidos asociados a este SKU.
     */
    public function detallePedidos(): HasMany
    {
        return $this->hasMany(DetallePedido::class, 'variante_sku_id');
    }

    /**
     * Accesor para obtener la imagen de la variante o fallback al producto padre.
     */
    public function getImagenAttribute(): ?string
    {
        return $this->attributes['imagen']
            ?? $this->producto?->imagen;
    }
}
