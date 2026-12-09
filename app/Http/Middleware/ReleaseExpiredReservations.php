<?php

namespace App\Http\Middleware;

use App\Services\ReservaService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ReleaseExpiredReservations
{
    /**
     * Intervalo mínimo (en segundos) entre barridos globales de reservas vencidas
     * en peticiones de solo lectura (GET/HEAD) sin reservas activas en sesión.
     */
    private const THROTTLE_SECONDS = 30;

    /**
     * Inyecta el servicio de gestión de reservas de stock.
     */
    public function __construct(
        protected ReservaService $reservaService,
    ) {}

    /**
     * Antes de procesar solicitudes de checkout o consulta de stock, libera
     * automáticamente las reservas de inventario que hayan expirado.
     *
     * En peticiones de solo lectura sin reservas activas en sesión se aplica
     * un throttle ligero basado en archivo para evitar consultar/bloquear
     * `reservas_stock` y abrir conexiones a `sucursal` en cada recarga.
     *
     * Uso en rutas: ->middleware('reservas.liberar')
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('storage/*', 'up')) {
            return $next($request);
        }

        $debeEjecutar = $this->debeLiberarEnEstaPeticion($request);

        if ($debeEjecutar) {
            try {
                $liberadas = $this->reservaService->liberarReservasVencidas();

                if ($liberadas > 0) {
                    Log::info("[ReleaseExpiredReservations] {$liberadas} reserva(s) vencida(s) liberadas antes de procesar la solicitud.", [
                        'url' => $request->fullUrl(),
                        'method' => $request->method(),
                    ]);
                }
            } catch (\Throwable $e) {
                // No interrumpir la solicitud si el proceso de liberación falla;
                // se registra el error para revisión posterior sin bloquear al usuario.
                Log::error('[ReleaseExpiredReservations] Error al liberar reservas vencidas.', [
                    'exception' => $e->getMessage(),
                    'url' => $request->fullUrl(),
                ]);
            }
        }

        // Marca la petición como verificada para evitar que el controlador repita el barrido
        $request->attributes->set('archivum_reservas_verificadas', true);

        return $next($request);
    }

    /**
     * Determina si debe ejecutarse el barrido de reservas vencidas en esta petición.
     */
    protected function debeLiberarEnEstaPeticion(Request $request): bool
    {
        if (app()->environment('testing')) {
            return true;
        }

        // Siempre ejecutar en peticiones de escritura o rutas de carrito/checkout
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return true;
        }

        if ($request->is('checkout', 'checkout/*', 'carrito/*')) {
            return true;
        }

        // Siempre ejecutar si la sesión actual tiene reservas activas
        if ($request->hasSession() && ! empty($request->session()->get('carrito_reservas_ids', []))) {
            return true;
        }

        $markerPath = storage_path('framework/cache/archivum_reservas_last_check.txt');
        $now = time();

        try {
            if (is_file($markerPath)) {
                $lastCheck = (int) @file_get_contents($markerPath);
                if ($lastCheck > 0 && ($now - $lastCheck) < self::THROTTLE_SECONDS) {
                    return false;
                }
            }

            $dir = dirname($markerPath);
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            @file_put_contents($markerPath, (string) $now, LOCK_EX);
        } catch (\Throwable) {
            // Si no es posible leer/escribir el marcador en disco, ejecutar normalmente
            return true;
        }

        return true;
    }
}
