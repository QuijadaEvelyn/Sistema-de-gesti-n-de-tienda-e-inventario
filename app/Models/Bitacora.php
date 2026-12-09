<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class Bitacora extends Model
{
    protected $connection = 'mysql';

    use HasFactory;

    protected $table = 'bitacoras';

    /**
     * Esta tabla únicamente registra fecha de creación, sin fecha de actualización.
     */
    public const UPDATED_AT = null;

    /**
     * Garantiza que `usuario_id` siempre corresponda a un registro existente en `mysql.usuarios`
     * (o `null` en su defecto) antes de insertar, previniendo violaciones de llave foránea 1452.
     */
    protected static function booted(): void
    {
        static::creating(function (self $bitacora): void {
            if ($bitacora->usuario_id === null) {
                return;
            }

            $usuarioId = (int) $bitacora->usuario_id;
            if ($usuarioId <= 0) {
                $bitacora->usuario_id = null;

                return;
            }

            if (Auth::check() && (int) Auth::id() === $usuarioId) {
                $bitacora->usuario_id = $usuarioId;

                return;
            }

            if (! Usuario::on('mysql')->whereKey($usuarioId)->exists()) {
                $bitacora->usuario_id = null;
            }
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'usuario_id',
        'accion',
        'tabla_afectada',
        'registro_id',
        'detalle',
        'ip',
        'created_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registro_id' => 'integer',
            'detalle' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Usuario responsable de la acción auditada (si aplica).
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
