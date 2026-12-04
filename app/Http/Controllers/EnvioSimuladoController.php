<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Sucursal;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class EnvioSimuladoController extends Controller
{
    /**
     * Coordenadas reales de las sucursales ARCHIVUM.
     *
     * @var array<string, array{lat: float, lng: float, nombre: string}>
     */
    public const COORDENADAS_SUCURSALES = [
        'bellas_artes' => [
            'lat' => 19.4352,
            'lng' => -99.1412,
            'nombre' => 'Sucursal Central Bellas Artes',
        ],
        'coyoacan' => [
            'lat' => 19.3467,
            'lng' => -99.1617,
            'nombre' => 'Sucursal Coyoacán',
        ],
        'almacen' => [
            'lat' => 19.4894,
            'lng' => -99.1819,
            'nombre' => 'Almacén General',
        ],
    ];

    /**
     * Cotiza tarifas de envío estilo Amazon y geocodifica el CP destino en México.
     */
    public function cotizar(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'codigo_postal' => ['required', 'digits:5'],
            'sucursal_id' => ['nullable', 'integer'],
        ], [
            'codigo_postal.required' => 'Ingresa un código postal de 5 dígitos.',
            'codigo_postal.digits' => 'El código postal debe tener exactamente 5 dígitos.',
        ]);

        $cp = (string) $validated['codigo_postal'];
        $origen = $this->resolverOrigen($validated['sucursal_id'] ?? null);
        $destino = $this->geocodificarCodigoPostal($cp);

        $distanciaLineaRecta = $this->calcularHaversineKm(
            $origen['lat'],
            $origen['lng'],
            $destino['lat'],
            $destino['lng']
        );
        // Factor vial aproximado (1.25x) con mínimo 2.5 km
        $distanciaKm = round(max(2.5, $distanciaLineaRecta * 1.25), 1);

        $costoEstandar = round(89.0 + min($distanciaKm * 0.45, 90.0), 2);
        $costoExpress = round(159.0 + min($distanciaKm * 0.65, 130.0), 2);
        $costo24h = round(249.0 + min($distanciaKm * 0.90, 180.0), 2);

        $hoy = Carbon::now('America/Mexico_City');

        $opciones = [
            [
                'codigo' => 'estandar',
                'nombre' => 'Estándar ARCHIVUM',
                'plazo' => '4 a 5 días hábiles',
                'paqueteria' => 'ARCHIVUM Logística Estándar',
                'descripcion' => 'Entrega programada con seguimiento paso a paso y empaque protector.',
                'precio' => $costoEstandar,
                'fecha_estimada' => $hoy->copy()->addWeekdays(5)->locale('es')->translatedFormat('D d M'),
                'badge' => 'ECONÓMICO',
            ],
            [
                'codigo' => 'express',
                'nombre' => 'Express Prioritario',
                'plazo' => '2 a 3 días hábiles',
                'paqueteria' => 'ARCHIVUM Express Air/Terrestre',
                'descripcion' => 'Despacho prioritario con rastreo GPS y caja reforzada.',
                'precio' => $costoExpress,
                'fecha_estimada' => $hoy->copy()->addWeekdays(3)->locale('es')->translatedFormat('D d M'),
                'badge' => 'RECOMENDADO',
            ],
            [
                'codigo' => 'coleccionista_24h',
                'nombre' => 'Coleccionista Asegurado 24h',
                'plazo' => 'Entrega al día siguiente',
                'paqueteria' => 'ARCHIVUM Bóveda Blindada 24h',
                'descripcion' => 'Embalaje rígido de museo, manejo exclusivo y seguro total contra daños.',
                'precio' => $costo24h,
                'fecha_estimada' => $hoy->copy()->addWeekday()->locale('es')->translatedFormat('D d M'),
                'badge' => 'ASEGURADO 24H',
            ],
        ];

        $minutosEstimados = max(18, (int) round(($distanciaKm / 38.0) * 60));
        $tiempoTexto = $minutosEstimados >= 60
            ? floor($minutosEstimados / 60).' h '.($minutosEstimados % 60).' min'
            : $minutosEstimados.' min';

        return response()->json([
            'status' => 'ok',
            'origen' => $origen,
            'destino' => $destino,
            'distancia_km' => $distanciaKm,
            'tiempo_estimado' => $tiempoTexto,
            'opciones' => $opciones,
        ]);
    }

    /**
     * @return array{id: int|null, nombre: string, lat: float, lng: float}
     */
    protected function resolverOrigen(?int $sucursalId): array
    {
        $sucursal = $sucursalId
            ? Sucursal::on('mysql')->find($sucursalId)
            : Sucursal::on('mysql')->where('activa', true)->orderBy('id')->first();

        $nombre = $sucursal?->nombre ?? 'Sucursal Central Bellas Artes';
        $norm = mb_strtolower($nombre);

        if (str_contains($norm, 'coyoac')) {
            $coords = self::COORDENADAS_SUCURSALES['coyoacan'];
        } elseif (str_contains($norm, 'almac')) {
            $coords = self::COORDENADAS_SUCURSALES['almacen'];
        } else {
            $coords = self::COORDENADAS_SUCURSALES['bellas_artes'];
        }

        return [
            'id' => $sucursal?->id,
            'nombre' => $nombre,
            'lat' => $coords['lat'],
            'lng' => $coords['lng'],
        ];
    }

    /**
     * @return array{cp: string, colonia: string, municipio: string, estado: string, display_name: string, lat: float, lng: float}
     */
    protected function geocodificarCodigoPostal(string $cp): array
    {
        return Cache::remember("archivum_geo_cp_{$cp}", now()->addHours(24), function () use ($cp): array {
            try {
                $response = Http::timeout(4)
                    ->withHeaders(['User-Agent' => 'ARCHIVUM-Logistica/1.0 (contacto@archivum.com)'])
                    ->get('https://nominatim.openstreetmap.org/search', [
                        'postalcode' => $cp,
                        'country' => 'Mexico',
                        'format' => 'json',
                        'addressdetails' => 1,
                        'limit' => 1,
                    ]);

                if ($response->successful()) {
                    $data = $response->json();
                    if (is_array($data) && ! empty($data[0]['lat']) && ! empty($data[0]['lon'])) {
                        $addr = $data[0]['address'] ?? [];
                        $colonia = $addr['suburb'] ?? $addr['neighbourhood'] ?? $addr['quarter'] ?? "CP {$cp}";
                        $municipio = $addr['city'] ?? $addr['town'] ?? $addr['municipality'] ?? $addr['county'] ?? 'México';
                        $estado = $addr['state'] ?? 'México';

                        return [
                            'cp' => $cp,
                            'colonia' => (string) $colonia,
                            'municipio' => (string) $municipio,
                            'estado' => (string) $estado,
                            'display_name' => "{$colonia}, {$municipio}, {$estado} (CP {$cp})",
                            'lat' => (float) $data[0]['lat'],
                            'lng' => (float) $data[0]['lon'],
                        ];
                    }
                }
            } catch (\Throwable) {
                // Respaldo determinista si Nominatim no responde
            }

            return $this->respaldoCodigoPostal($cp);
        });
    }

    /**
     * Coordenadas de respaldo para CPs frecuentes de México y cálculo determinista si no hay red.
     *
     * @return array{cp: string, colonia: string, municipio: string, estado: string, display_name: string, lat: float, lng: float}
     */
    protected function respaldoCodigoPostal(string $cp): array
    {
        $conocidos = [
            '06700' => ['Roma Norte', 'Cuauhtémoc', 'CDMX', 19.4194, -99.1627],
            '06000' => ['Centro Histórico', 'Cuauhtémoc', 'CDMX', 19.4326, -99.1332],
            '04000' => ['Villa Coyoacán', 'Coyoacán', 'CDMX', 19.3498, -99.1620],
            '55000' => ['San Cristóbal Centro', 'Ecatepec de Morelos', 'Estado de México', 19.6012, -99.0507],
            '56100' => ['Texcoco Centro', 'Texcoco', 'Estado de México', 19.5119, -98.8829],
            '44100' => ['Zona Centro', 'Guadalajara', 'Jalisco', 20.6767, -103.3475],
            '64000' => ['Centro', 'Monterrey', 'Nuevo León', 25.6714, -100.3090],
            '72000' => ['Centro Histórico', 'Puebla', 'Puebla', 19.0414, -98.2063],
        ];

        if (isset($conocidos[$cp])) {
            [$col, $mun, $est, $lat, $lng] = $conocidos[$cp];

            return [
                'cp' => $cp,
                'colonia' => $col,
                'municipio' => $mun,
                'estado' => $est,
                'display_name' => "{$col}, {$mun}, {$est} (CP {$cp})",
                'lat' => $lat,
                'lng' => $lng,
            ];
        }

        $prefijo = (int) substr($cp, 0, 2);
        $offsetLat = (($prefijo % 11) - 5) * 0.035;
        $offsetLng = (((int) substr($cp, 2, 2) % 11) - 5) * 0.035;

        return [
            'cp' => $cp,
            'colonia' => "Zona Postal {$cp}",
            'municipio' => $prefijo <= 16 ? 'Ciudad de México' : 'Área Metropolitana',
            'estado' => $prefijo <= 16 ? 'CDMX' : 'México',
            'display_name' => "Zona Postal {$cp}, México",
            'lat' => round(19.4326 + $offsetLat, 5),
            'lng' => round(-99.1332 + $offsetLng, 5),
        ];
    }

    protected function calcularHaversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $r * $c;
    }
}
