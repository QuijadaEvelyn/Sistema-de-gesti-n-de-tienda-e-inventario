<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Libro extends Model
{
    protected $connection = 'mysql';

    use HasFactory;

    protected $table = 'libros';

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
        'isbn',
        'autor',
        'genero',
        'editorial',
        'anio_publicacion',
        'paginas',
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
            'anio_publicacion' => 'integer',
            'paginas' => 'integer',
        ];
    }

    /**
     * Producto base al que extiende la información bibliográfica.
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id', 'id');
    }

    /**
     * Accesor para obtener la URL pública de la portada bibliográfica.
     */
    public function getImagenUrlAttribute(): ?string
    {
        return $this->producto?->imagen_url;
    }
}
