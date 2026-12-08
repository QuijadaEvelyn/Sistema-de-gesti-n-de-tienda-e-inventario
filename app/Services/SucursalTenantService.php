<?php

namespace App\Services;

use App\Models\Existencia;
use App\Models\Sucursal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SucursalTenantService
{
    private static function resolverHostSucursal(): string
    {
        $host = config('database.connections.mysql.host') ?: env('DB_HOST', '127.0.0.1');
        $hostStr = trim((string) $host);

        if ($hostStr === '' || strtolower($hostStr) === 'localhost') {
            return '127.0.0.1';
        }

        return $hostStr;
    }

    public static function conectar(Sucursal $sucursal): void
    {
        if (app()->environment('testing')) {
            return;
        }

        if (! $sucursal->db_database || ! $sucursal->db_username || ! $sucursal->db_password) {
            return;
        }

        try {
            $password = Crypt::decryptString($sucursal->db_password);
        } catch (\Throwable) {
            $password = $sucursal->db_password;
        }

        config([
            'database.connections.sucursal.host' => self::resolverHostSucursal(),
            'database.connections.sucursal.database' => $sucursal->db_database,
            'database.connections.sucursal.username' => $sucursal->db_username,
            'database.connections.sucursal.password' => $password,
        ]);

        DB::purge('sucursal');
        DB::reconnect('sucursal');
    }

    /**
     * Hidrata la relación `existencias` en cada variante de los productos recibidos
     * consultando los esquemas aislados de todas las sucursales activas (o de una sede específica).
     *
     * @param  iterable<mixed>  $productos
     */
    public static function hidratarExistenciasConsolidadas(iterable $productos, ?int $sucursalId = null): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $variantes = collect();
        foreach ($productos as $prod) {
            if ($prod && isset($prod->variantesSku)) {
                foreach ($prod->variantesSku as $v) {
                    $variantes->push($v);
                }
            }
        }

        if ($variantes->isEmpty()) {
            return;
        }

        $varianteIds = $variantes->pluck('id')->unique()->values()->all();

        $sucursalesQuery = Sucursal::on('mysql')
            ->where('activa', true)
            ->whereNotNull('db_database')
            ->orderBy('id');

        if ($sucursalId !== null) {
            $sucursalesQuery->where('id', $sucursalId);
        }

        $sucursales = $sucursalesQuery->get();
        if ($sucursales->isEmpty()) {
            return;
        }

        $prevConfig = config('database.connections.sucursal');
        $existenciasPorVariante = [];

        foreach ($sucursales as $suc) {
            if (! $suc->db_database || ! $suc->db_username || ! $suc->db_password) {
                continue;
            }

            try {
                self::conectar($suc);

                if (! Schema::connection('sucursal')->hasTable('existencias')) {
                    continue;
                }

                $rows = Existencia::on('sucursal')
                    ->with(['piezasUnicas', 'sucursal'])
                    ->whereIn('variante_sku_id', $varianteIds)
                    ->get();

                foreach ($rows as $row) {
                    $row->setRelation('sucursal', $suc);
                    $existenciasPorVariante[$row->variante_sku_id][] = $row;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        foreach ($variantes as $variante) {
            $lista = $existenciasPorVariante[$variante->id] ?? [];
            $variante->setRelation('existencias', new Collection($lista));
        }

        if (is_array($prevConfig)) {
            config(['database.connections.sucursal' => $prevConfig]);

            try {
                DB::purge('sucursal');
                DB::reconnect('sucursal');
            } catch (\Throwable) {
                // Evita romper la petición si la conexión anterior no puede reconectarse
            }
        }
    }

    public function provisionarSucursal(Sucursal $sucursal): void
    {
        $slug = Str::slug($sucursal->nombre, '_');
        $dbName = 'archivum_'.Str::limit($slug, 32, '');
        $dbUser = 'usr_'.Str::limit($slug, 24, '');
        $dbPass = Str::random(20).'!';

        DB::connection('mysql')->statement(
            "CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
        DB::connection('mysql')->statement(
            "CREATE USER IF NOT EXISTS '{$dbUser}'@'%' IDENTIFIED BY '{$dbPass}'"
        );
        DB::connection('mysql')->statement(
            "GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$dbUser}'@'%'"
        );
        DB::connection('mysql')->statement('FLUSH PRIVILEGES');

        $sucursal->update([
            'db_database' => $dbName,
            'db_username' => $dbUser,
            'db_password' => Crypt::encryptString($dbPass),
        ]);

        config([
            'database.connections.sucursal.host' => self::resolverHostSucursal(),
            'database.connections.sucursal.database' => $dbName,
            'database.connections.sucursal.username' => $dbUser,
            'database.connections.sucursal.password' => $dbPass,
        ]);

        DB::purge('sucursal');
        DB::reconnect('sucursal');

        if (is_dir(database_path('migrations/sucursal'))) {
            Artisan::call('migrate', [
                '--database' => 'sucursal',
                '--path' => 'database/migrations/sucursal',
                '--force' => true,
            ]);
        }
    }
}