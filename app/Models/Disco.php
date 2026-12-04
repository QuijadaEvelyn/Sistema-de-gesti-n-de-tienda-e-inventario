<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Disco extends Model
{
    protected $connection = 'mysql';

    use HasFactory;

    protected $table = 'discos';

    /**
     * La clave primaria es producto_id.
     */
    protected $primaryKey = 'producto_id';

    public $incrementing = false;

    /**
     * Esta tabla no utiliza marcas de tiempo (timestamps).
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'producto_id',
        'artista',
        'sello',
        'genero',
        'formato',
        'anio_lanzamiento',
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
            'anio_lanzamiento' => 'integer',
        ];
    }

    /**
     * Producto base al que extiende la información discográfica.
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id', 'id');
    }

    /**
     * Accesor para la imagen del disco con fallback a la lista curatorial conocida.
     */
    public function getImagenAttribute(?string $value): ?string
    {
        return $value ?? Producto::IMAGENES_CONOCIDAS[$this->producto?->nombre ?? ''] ?? null;
    }

    /**
     * Accesor para obtener la URL pública de la portada discográfica.
     */
    public function getImagenUrlAttribute(): ?string
    {
        return $this->producto?->imagen_url;
    }
}
