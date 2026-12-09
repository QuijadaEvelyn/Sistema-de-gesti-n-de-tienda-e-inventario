<?php

namespace App\Http\Middleware;

use App\Models\Sucursal;
use App\Services\SucursalContextoService;
use App\Services\SucursalTenantService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SwitchBranchDatabase
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('testing') || $request->is('storage/*', 'up')) {
            return $next($request);
        }

        $sucursal = $this->resolveSucursal($request);

        if ($sucursal !== null) {
            // Configura la conexión `sucursal` de forma perezosa (sin DB::reconnect() anticipado)
            // para evitar abrir conexiones MySQL en peticiones que no consultan `sucursal`.
            SucursalTenantService::conectar($sucursal);
        }

        return $next($request);
    }

    protected function resolveSucursal(Request $request): ?Sucursal
    {
        $sucursalId = $this->resolveSucursalId($request);
        $sucursales = SucursalTenantService::obtenerSucursalesActivasConBd();

        if ($sucursalId !== null) {
            $encontrada = $sucursales->firstWhere('id', $sucursalId);
            if ($encontrada instanceof Sucursal) {
                return $encontrada;
            }

            return Sucursal::on('mysql')->find($sucursalId);
        }

        $primera = $sucursales->first();

        return $primera instanceof Sucursal ? $primera : null;
    }

    protected function resolveSucursalId(Request $request): ?int
    {
        $user = Auth::user();

        if ($user) {
            if (method_exists($user, 'esAdmin') && $user->esAdmin()) {
                $sessionBranch = $request->session()->get('sucursal_activa_id');
                if ($sessionBranch) {
                    return (int) $sessionBranch;
                }
            } elseif (! empty($user->sucursal_id)) {
                $requested = $request->route('sucursal_id')
                    ?? $request->query('sucursal_id')
                    ?? $request->input('sucursal_id');

                if ($requested !== null && $requested !== '' && (string) $requested !== (string) $user->sucursal_id) {
                    abort(403, 'Acceso denegado: solo puedes operar en tu sucursal asignada.');
                }

                return (int) $user->sucursal_id;
            }
        }

        $publicBranch = $request->session()->get('sucursal_publica_id')
            ?? $request->session()->get(SucursalContextoService::SESSION_SUCURSAL_KEY);
        if ($publicBranch) {
            return (int) $publicBranch;
        }

        return null;
    }
}
