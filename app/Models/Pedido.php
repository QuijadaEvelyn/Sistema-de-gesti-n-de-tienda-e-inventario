<?php

namespace App\Models;

use App\Services\SucursalTenantService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Pedido extends Model
{
    protected $connection = 'sucursal';

    use HasFactory;

    protected $table = 'pedidos';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'folio',
        'cliente_id',
        'direccion_envio_id',
        'estatus',
        'subtotal',
        'descuento',
        'total',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'descuento' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /**
     * Resuelve el Route Model Binding de Pedido buscando en la sucursal activa
     * y, si no aparece, recorriendo los esquemas aislados de todas las sucursales activas.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        if (app()->environment('testing')) {
            return parent::resolveRouteBinding($value, $field);
        }

        $column = $field ?? $this->getRouteKeyName();
        $sucursalPreferidaId = request()->query('sucursal_id')
            ?? (request()->hasSession() ? request()->session()->get('ultimo_pedido_sucursal_id') : null);

        if ($sucursalPreferidaId) {
            $sucPreferida = Sucursal::on('mysql')->find((int) $sucursalPreferidaId);
            if ($sucPreferida) {
                SucursalTenantService::conectar($sucPreferida);
                $found = self::on('sucursal')->where($column, $value)->first();
                if ($found) {
                    return $found;
                }
            }
        }

        $sucursales = Sucursal::on('mysql')
            ->where('activa', true)
            ->whereNotNull('db_database')
            ->orderBy('id')
            ->get();

        foreach ($sucursales as $suc) {
            SucursalTenantService::conectar($suc);
            if (! Schema::connection('sucursal')->hasTable('pedidos')) {
                continue;
            }
            $found = self::on('sucursal')->where($column, $value)->first();
            if ($found) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Cliente que realizó el pedido.
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * Dirección de entrega para el pedido (si requiere envío físico).
     */
    public function direccionEnvio(): BelongsTo
    {
        return $this->belongsTo(Direccion::class, 'direccion_envio_id');
    }

    /**
     * Líneas de detalle / artículos adquiridos en el pedido.
     */
    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePedido::class, 'pedido_id');
    }

    /**
     * Reservas de stock aseguradas para cumplir este pedido.
     */
    public function reservasStock(): HasMany
    {
        return $this->hasMany(ReservaStock::class, 'pedido_id');
    }

    /**
     * Transacciones de pago asociadas a este pedido.
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'pedido_id');
    }

    /**
     * Devoluciones tramitadas sobre artículos de este pedido.
     */
    public function devoluciones(): HasMany
    {
        return $this->hasMany(Devolucion::class, 'pedido_id');
    }

    /**
     * Guías o envíos de paquetería asociados al pedido.
     */
    public function envios(): HasMany
    {
        return $this->hasMany(Envio::class, 'pedido_id');
    }

    /**
     * Determina si el pedido puede cancelarse según su estatus y etapa de envío:
     * permitido mientras no esté en 'en_camino', 'entregado' ni 'cancelado'.
     */
    public function puedeCancelarse(): bool
    {
        if (in_array($this->estatus, ['entregado', 'cancelado'], true)) {
            return false;
        }

        $envio = $this->relationLoaded('envios')
            ? $this->envios->first()
            : $this->envios()->first();

        if ($envio) {
            if ($envio->estatus === 'entregado') {
                return false;
            }

            if (in_array($envio->estado_actual, ['en_camino', 'entregado'], true)) {
                return false;
            }
        }

        return true;
    }
}
