<?php

namespace App\Http\Middleware;

use App\Models\Sucursal;
use App\Services\SucursalContextoService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class SwitchBranchDatabase
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('testing')) {
            return $next($request);
        }

        $sucursalId = $this->resolveSucursalId($request);

        if ($sucursalId) {
            $sucursal = Sucursal::on('mysql')->find($sucursalId);

            if ($sucursal && $sucursal->db_database && $sucursal->db_username && $sucursal->db_password) {
                try {
                    $password = Crypt::decryptString($sucursal->db_password);
                } catch (\Throwable) {
                    $password = $sucursal->db_password;
                }

                config([
                    'database.connections.sucursal.database' => $sucursal->db_database,
                    'database.connections.sucursal.username' => $sucursal->db_username,
                    'database.connections.sucursal.password' => $password,
                ]);

                DB::purge('sucursal');
                DB::reconnect('sucursal');
            }
        }

        return $next($request);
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

        $default = Sucursal::on('mysql')
            ->where('activa', true)
            ->whereNotNull('db_database')
            ->orderBy('id')
            ->value('id');

        return $default ? (int) $default : null;
    }
}
