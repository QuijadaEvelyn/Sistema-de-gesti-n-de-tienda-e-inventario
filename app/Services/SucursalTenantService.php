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
    /**
     * Caché en memoria por petición de sucursales activas con BD configurada.
     *
     * @var Collection<int, Sucursal>|null
     */
    private static ?Collection $sucursalesActivasCache = null;

    /**
     * Caché en memoria por petición de existencia de tabla `existencias` por conexión.
     *
     * @var array<string, bool>
     */
    private static array $tablaExistenciasCache = [];

    private static function resolverHostSucursal(): string
    {
        $host = config('database.connections.mysql.host') ?: env('DB_HOST', '127.0.0.1');
        $hostStr = trim((string) $host);

        if ($hostStr === '' || strtolower($hostStr) === 'localhost') {
            return '127.0.0.1';
        }

        return $hostStr;
    }

    /**
     * Desencripta de forma segura la contraseña de BD de la sucursal.
     */
    private static function resolverPasswordSucursal(Sucursal $sucursal): string
    {
        try {
            return Crypt::decryptString((string) $sucursal->db_password);
        } catch (\Throwable) {
            return (string) $sucursal->db_password;
        }
    }

    /**
     * Obtiene las sucursales activas con BD configurada (memoizado en la petición actual).
     *
     * @return Collection<int, Sucursal>
     */
    public static function obtenerSucursalesActivasConBd(?int $sucursalId = null): Collection
    {
        if (app()->environment('testing')) {
            return collect();
        }

        if (self::$sucursalesActivasCache === null) {
            self::$sucursalesActivasCache = Sucursal::on('mysql')
                ->where('activa', true)
                ->whereNotNull('db_database')
                ->orderBy('id')
                ->get();
        }

        if ($sucursalId !== null) {
            return self::$sucursalesActivasCache
                ->where('id', $sucursalId)
                ->values();
        }

        return self::$sucursalesActivasCache;
    }

    /**
     * Limpia las cachés estáticas en memoria (útil en pruebas o tras provisionar una sucursal).
     */
    public static function limpiarCacheEnMemoria(): void
    {
        self::$sucursalesActivasCache = null;
        self::$tablaExistenciasCache = [];
    }

    /**
     * Devuelve un nombre de conexión reutilizable para la sucursal sin purgar ni reconectar
     * repetidamente la conexión `sucursal` durante la misma petición HTTP.
     *
     * - Si la sucursal apunta a la misma BD y usuario que `mysql`, reutiliza `mysql` (0 conexiones nuevas).
     * - En caso contrario, registra una conexión dedicada `sucursal_tenant_{id}` que Laravel mantiene
     *   en memoria durante toda la petición (máx. 1 conexión por BD física distinta por petición).
     */
    public static function obtenerNombreConexion(Sucursal $sucursal): string
    {
        if (app()->environment('testing')) {
            return (string) config('database.default', 'sqlite');
        }

        if (! $sucursal->db_database || ! $sucursal->db_username || ! $sucursal->db_password) {
            return 'sucursal';
        }

        $host = self::resolverHostSucursal();
        $mysqlHost = self::resolverHostSucursal();
        $mysqlDb = (string) config('database.connections.mysql.database', '');
        $mysqlUser = (string) config('database.connections.mysql.username', '');

        if (
            $host === $mysqlHost
            && (string) $sucursal->db_database === $mysqlDb
            && (string) $sucursal->db_username === $mysqlUser
        ) {
            return 'mysql';
        }

        $connectionName = 'sucursal_tenant_'.$sucursal->id;
        $currentConfig = config("database.connections.{$connectionName}");

        if (
            ! is_array($currentConfig)
            || ($currentConfig['database'] ?? null) !== $sucursal->db_database
            || ($currentConfig['username'] ?? null) !== $sucursal->db_username
            || ($currentConfig['host'] ?? null) !== $host
        ) {
            $baseConfig = (array) config('database.connections.sucursal', config('database.connections.mysql', []));
            $baseConfig['host'] = $host;
            $baseConfig['database'] = $sucursal->db_database;
            $baseConfig['username'] = $sucursal->db_username;
            $baseConfig['password'] = self::resolverPasswordSucursal($sucursal);

            config(["database.connections.{$connectionName}" => $baseConfig]);
            DB::purge($connectionName);
        }

        return $connectionName;
    }

    /**
     * Configura la conexión por defecto `sucursal` de forma perezosa (lazy):
     * - No ejecuta DB::purge() ni DB::reconnect() si la conexión ya apunta a la misma BD/usuario.
     * - Al cambiar de sucursal, solo purga la conexión previa para que Laravel abra la nueva
     *   únicamente si realmente se ejecuta una consulta sobre `sucursal`.
     */
    public static function conectar(Sucursal $sucursal): void
    {
        if (app()->environment('testing')) {
            return;
        }

        if (! $sucursal->db_database || ! $sucursal->db_username || ! $sucursal->db_password) {
            return;
        }

        $host = self::resolverHostSucursal();
        $password = self::resolverPasswordSucursal($sucursal);

        $current = (array) config('database.connections.sucursal', []);
        $alreadyConfigured = ($current['host'] ?? null) === $host
            && ($current['database'] ?? null) === $sucursal->db_database
            && ($current['username'] ?? null) === $sucursal->db_username
            && ($current['password'] ?? null) === $password;

        if ($alreadyConfigured) {
            return;
        }

        config([
            'database.connections.sucursal.host' => $host,
            'database.connections.sucursal.database' => $sucursal->db_database,
            'database.connections.sucursal.username' => $sucursal->db_username,
            'database.connections.sucursal.password' => $password,
        ]);

        // Purga sin DB::reconnect() inmediato: evita abrir conexiones MySQL que nunca se consultan
        DB::purge('sucursal');
    }

    /**
     * Hidrata la relación `existencias` en cada variante de los productos recibidos
     * consultando los esquemas aislados de todas las sucursales activas (o de una sede específica)
     * reutilizando conexiones dedicadas por sucursal sin purgar/reconectar en bucle.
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
        $sucursales = self::obtenerSucursalesActivasConBd($sucursalId);

        if ($sucursales->isEmpty()) {
            return;
        }

        $existenciasPorVariante = [];

        foreach ($sucursales as $suc) {
            if (! $suc->db_database || ! $suc->db_username || ! $suc->db_password) {
                continue;
            }

            try {
                $connName = self::obtenerNombreConexion($suc);

                if (! array_key_exists($connName, self::$tablaExistenciasCache)) {
                    self::$tablaExistenciasCache[$connName] = Schema::connection($connName)->hasTable('existencias');
                }

                if (! self::$tablaExistenciasCache[$connName]) {
                    continue;
                }

                $rows = Existencia::on($connName)
                    ->with(['piezasUnicas'])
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
