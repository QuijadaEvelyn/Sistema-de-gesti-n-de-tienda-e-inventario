<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\CheckoutSimuladoController;
use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Catalogo;
use App\Models\Coleccionable;
use App\Models\Disco;
use App\Models\Existencia;
use App\Models\Libro;
use App\Models\MovimientoInventario;
use App\Models\PiezaUnica;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\VarianteSku;
use App\Services\ImportacionProductosService;
use App\Services\SucursalContextoService;
use App\Services\SucursalTenantService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProductoController extends Controller
{
    /**
     * Listado maestro de productos con filtros rápidos por estado (Activos / Dados de Baja / Todos),
     * búsqueda por SKU/Nombre y catálogo, accesible para Administradores y Empleados.
     */
    public function index(Request $request): View|JsonResponse
    {
        $estadoFiltro = $request->string('estado')->lower()->trim()->toString() ?: 'activos';

        $baseQuery = Producto::query()
            ->with([
                'catalogo',
                'variantesSku.existencias.sucursal',
                'libro',
                'disco',
                'coleccionable',
            ])
            ->withCount('variantesSku');

        // Métricas de estado para las pestañas de filtro rápido
        $totalProductos = (int) Producto::count();
        $totalActivos = (int) Producto::where('activo', true)->count();
        $totalBaja = (int) Producto::where('activo', false)->count();

        // Aplicación del filtro por estado
        if ($estadoFiltro === 'activos') {
            $baseQuery->where('activo', true);
        } elseif ($estadoFiltro === 'baja' || $estadoFiltro === 'inactivos') {
            $baseQuery->where('activo', false);
        }

        // Filtro por término de búsqueda (nombre, SKU o autor/artista)
        if ($buscar = $request->string('buscar')->trim()->toString()) {
            $baseQuery->where(function (Builder $q) use ($buscar): void {
                $q->where('nombre', 'like', "%{$buscar}%")
                    ->orWhere('descripcion', 'like', "%{$buscar}%")
                    ->orWhereHas('variantesSku', fn (Builder $sku) => $sku->where('sku', 'like', "%{$buscar}%"))
                    ->orWhereHas('libro', fn (Builder $l) => $l->where('autor', 'like', "%{$buscar}%")->orWhere('editorial', 'like', "%{$buscar}%"))
                    ->orWhereHas('disco', fn (Builder $d) => $d->where('artista', 'like', "%{$buscar}%")->orWhere('sello', 'like', "%{$buscar}%"))
                    ->orWhereHas('coleccionable', fn (Builder $c) => $c->where('marca', 'like', "%{$buscar}%"));
            });
        }

        // Filtro por Catálogo específico
        if ($catalogoId = $request->input('catalogo_id')) {
            $baseQuery->where('catalogo_id', $catalogoId);
        }

        $productos = $baseQuery
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $catalogos = Schema::hasTable('catalogos')
            ? Catalogo::where('activo', true)->orderBy('nombre')->get()
            : collect();

        $sucursales = Schema::hasTable('sucursales')
            ? Sucursal::where('activa', true)->orderBy('id')->get()
            : collect();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'data' => $productos,
                'metricas' => [
                    'total' => $totalProductos,
                    'activos' => $totalActivos,
                    'baja' => $totalBaja,
                ],
            ]);
        }

        return view('admin.productos.index', [
            'productos' => $productos,
            'catalogos' => $catalogos,
            'sucursales' => $sucursales,
            'estadoFiltro' => $estadoFiltro,
            'totalProductos' => $totalProductos,
            'totalActivos' => $totalActivos,
            'totalBaja' => $totalBaja,
        ]);
    }

    /**
     * Muestra el formulario para dar de alta un nuevo producto.
     */
    public function create(Request $request): View
    {
        $catalogos = Schema::hasTable('catalogos')
            ? Catalogo::where('activo', true)->orderBy('nombre')->get()
            : collect();

        $sucursales = Schema::hasTable('sucursales')
            ? Sucursal::where('activa', true)->orderBy('id')->get()
            : collect();

        $user = $request->user();
        $sucursalActivaId = ($user && ! $user->esAdmin() && $user->sucursal_id)
            ? (int) $user->sucursal_id
            : ($request->session()->get(SucursalContextoService::SESSION_SUCURSAL_KEY) ?: $sucursales->first()?->id);

        $skusExistentes = Schema::hasTable('variantes_sku')
            ? VarianteSku::on('mysql')->pluck('sku')->map(fn ($s): string => strtoupper((string) $s))->values()->all()
            : [];

        return view('admin.productos.create', [
            'catalogos' => $catalogos,
            'sucursales' => $sucursales,
            'sucursalActivaId' => $sucursalActivaId,
            'skusExistentes' => $skusExistentes,
        ]);
    }

    /**
     * Guarda una imagen subida en el disco `public` (`storage/app/public/productos`),
     * servido directamente por Nginx en `/storage/productos/...`.
     */
    private function guardarImagenSubida(UploadedFile $archivo): string
    {
        return (string) $archivo->store('productos', 'public');
    }

    /**
     * Procesa y registra el alta de un nuevo producto, su variante SKU,
     * ficha especializada, existencia física inicial (y pieza única si aplica) y auditoría en bitácora.
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->has('isbn') && (! is_string($request->input('isbn')) || trim((string) $request->input('isbn')) === '')) {
            $request->merge(['isbn' => null]);
        }

        $user = $request->user();
        if ($user && ! $user->esAdmin() && $user->sucursal_id) {
            $request->merge(['sucursal_id' => (int) $user->sucursal_id]);
        }

        if ($request->filled('sku') && is_string($request->input('sku'))) {
            $request->merge(['sku' => strtoupper(trim((string) $request->input('sku')))]);
        }

        $anioActual = (int) date('Y');

        $validated = $request->validate([
            'catalogo_id' => ['required', 'integer', 'exists:catalogos,id'],
            'nombre' => ['required', 'string', 'min:3', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'precio' => ['required', 'numeric', 'min:0.01'],
            'sku' => ['required', 'string', 'max:100', 'unique:variantes_sku,sku'],
            'estado_conservacion' => ['nullable', 'string', 'max:100'],
            'imagen' => ['nullable', 'image', 'max:4096'],
            'sucursal_id' => ['nullable', 'integer', 'exists:sucursales,id'],
            'stock_inicial' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'es_pieza_unica' => ['nullable', 'boolean'],
            'numero_serie' => ['nullable', 'string', 'max:100'],

            // Metadatos de Libros
            'autor' => ['nullable', 'string', 'max:255'],
            'editorial' => ['nullable', 'string', 'max:255'],
            'genero' => ['nullable', 'string', 'max:100'],
            'anio_publicacion' => ['nullable', 'integer', 'min:1450', 'max:'.$anioActual],
            'paginas' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'isbn' => ['nullable', 'string', 'max:32', Rule::unique('libros', 'isbn')],
            'tapa' => ['nullable', 'string', 'max:100'],

            // Metadatos de Discos
            'artista' => ['nullable', 'string', 'max:255'],
            'sello_discografico' => ['nullable', 'string', 'max:255'],
            'disquera' => ['nullable', 'string', 'max:255'],
            'formato' => ['nullable', 'string', 'max:100'],
            'anio_lanzamiento' => ['nullable', 'integer', 'min:1450', 'max:'.$anioActual],
            'rpm' => ['nullable', 'string', 'max:50'],

            // Metadatos de Coleccionables
            'fabricante' => ['nullable', 'string', 'max:255'],
            'serie' => ['nullable', 'string', 'max:255'],
            'material' => ['nullable', 'string', 'max:255'],
            'categoria' => ['nullable', 'string', 'max:100'],
            'anio_edicion' => ['nullable', 'integer', 'min:1450', 'max:'.$anioActual],
        ], [
            'precio.min' => 'El precio del producto debe ser de al menos $0.01 MXN.',
            'imagen.image' => 'El archivo adjunto debe ser una imagen válida (JPG, PNG, WEBP).',
            'imagen.max' => 'La fotografía del producto no debe exceder 4MB.',
            'sku.unique' => 'Este código SKU ya está registrado en el inventario.',
            'isbn.unique' => 'Este código ISBN ya pertenece a otro libro registrado.',
            'anio_publicacion.max' => "El año no puede ser mayor al año actual ({$anioActual}).",
            'anio_lanzamiento.max' => "El año no puede ser mayor al año actual ({$anioActual}).",
            'anio_edicion.max' => "El año no puede ser mayor al año actual ({$anioActual}).",
        ]);

        $imagenRuta = null;
        if ($request->hasFile('imagen')) {
            $imagenRuta = $this->guardarImagenSubida($request->file('imagen'));
        }

        try {
            $resultadoCentral = DB::connection('mysql')->transaction(function () use ($validated, $request, $imagenRuta): array {
                $catalogo = Catalogo::find($validated['catalogo_id']);
                $descripcion = $validated['descripcion'] ?? $validated['nombre'];
                $graduacion = ($validated['estado_conservacion'] ?? null) ?: 'MINT (M)';
                $cantidadInicial = ! empty($validated['stock_inicial']) ? (int) $validated['stock_inicial'] : 1;
                $esPiezaUnica = $request->has('es_pieza_unica')
                    ? $request->boolean('es_pieza_unica')
                    : ($cantidadInicial === 1);

                if ($esPiezaUnica) {
                    $cantidadInicial = 1;
                }

                $datosProducto = [
                    'catalogo_id' => $validated['catalogo_id'],
                    'nombre' => $validated['nombre'],
                    'descripcion' => $descripcion,
                    'precio' => $validated['precio'],
                    'activo' => true,
                ];
                if ($imagenRuta !== null && Schema::hasColumn('productos', 'imagen')) {
                    $datosProducto['imagen'] = $imagenRuta;
                }

                $producto = Producto::create($datosProducto);

                // Variante SKU inicial
                $datosVariante = [
                    'producto_id' => $producto->id,
                    'sku' => strtoupper(trim($validated['sku'])),
                    'descripcion' => "{$graduacion} · {$validated['nombre']}",
                    'precio' => $validated['precio'],
                    'activa' => true,
                ];
                if ($imagenRuta !== null && Schema::hasColumn('variantes_sku', 'imagen')) {
                    $datosVariante['imagen'] = $imagenRuta;
                }

                $variante = VarianteSku::create($datosVariante);

                // Sincronización de ficha especializada según tipo de catálogo
                if ($catalogo) {
                    $tipoCatalogo = strtolower((string) $catalogo->tipo);
                    $nombreCatalogo = strtolower((string) $catalogo->nombre);
                    $esVinilo = $tipoCatalogo === 'disco' || $tipoCatalogo === 'vinilo' || str_contains($nombreCatalogo, 'disco') || str_contains($nombreCatalogo, 'vinil');
                    $esLibro = $tipoCatalogo === 'libro' || str_contains($nombreCatalogo, 'libro');
                    $esColeccionable = $tipoCatalogo === 'coleccionable' || str_contains($nombreCatalogo, 'coleccion');

                    if ($esVinilo && Schema::hasTable('discos')) {
                        $formatoNormalizado = 'vinilo';
                        $formatoRaw = strtolower((string) ($request->input('formato') ?: 'vinilo'));
                        if (str_contains($formatoRaw, 'cd')) {
                            $formatoNormalizado = 'CD';
                        } elseif (str_contains($formatoRaw, 'cassette')) {
                            $formatoNormalizado = 'cassette';
                        }

                        $sello = $request->input('sello_discografico') ?: ($request->input('disquera') ?: 'Edición Oficial');
                        $datosDisco = [
                            'artista' => $request->input('artista') ?: $producto->nombre,
                            'sello' => $sello,
                            'genero' => $request->input('genero') ?: 'Música',
                            'formato' => $formatoNormalizado,
                            'anio_lanzamiento' => $request->filled('anio_lanzamiento') ? (int) $request->input('anio_lanzamiento') : (int) date('Y'),
                            'rpm' => $request->input('rpm') ?: ($formatoNormalizado === 'CD' ? 'PCM' : '33 RPM'),
                        ];
                        if ($imagenRuta !== null && Schema::hasColumn('discos', 'imagen')) {
                            $datosDisco['imagen'] = $imagenRuta;
                        }
                        Disco::updateOrCreate(['producto_id' => $producto->id], $datosDisco);
                    } elseif ($esLibro && Schema::hasTable('libros')) {
                        $isbn = filled($request->input('isbn')) ? trim((string) $request->input('isbn')) : null;
                        $datosLibro = [
                            'autor' => $request->input('autor') ?: 'Autor',
                            'editorial' => $request->input('editorial') ?: 'Editorial',
                            'genero' => $request->input('genero') ?: 'novela',
                            'anio_publicacion' => $request->filled('anio_publicacion') ? (int) $request->input('anio_publicacion') : (int) date('Y'),
                            'paginas' => $request->filled('paginas') ? (int) $request->input('paginas') : 250,
                            'isbn' => $isbn,
                            'tapa' => $request->input('tapa') ?: 'Tapa dura',
                        ];
                        if ($imagenRuta !== null && Schema::hasColumn('libros', 'imagen')) {
                            $datosLibro['imagen'] = $imagenRuta;
                        }
                        Libro::updateOrCreate(['producto_id' => $producto->id], $datosLibro);
                    } elseif ($esColeccionable && Schema::hasTable('coleccionables')) {
                        $datosColeccionable = [
                            'marca' => $request->input('fabricante') ?: ($request->input('autor') ?: 'Colección Oficial'),
                            'serie' => $request->input('serie') ?: 'Edición Especial',
                            'categoria' => $request->input('categoria') ?: 'figuras',
                            'material' => $request->input('material') ?: 'Original',
                            'edicion_limitada' => $esPiezaUnica,
                        ];
                        if ($imagenRuta !== null && Schema::hasColumn('coleccionables', 'imagen')) {
                            $datosColeccionable['imagen'] = $imagenRuta;
                        }
                        Coleccionable::updateOrCreate(['producto_id' => $producto->id], $datosColeccionable);
                    }
                }

                return [$producto, $variante, $cantidadInicial, $esPiezaUnica];
            });

            [$producto, $variante, $cantidadInicial, $esPiezaUnica] = $resultadoCentral;

            // Asignación de existencia en bases de datos aisladas por sucursal (después de confirmar la transacción central)
            $sucursales = Schema::connection('mysql')->hasTable('sucursales')
                ? Sucursal::on('mysql')->where('activa', true)->get()
                : collect();

            if ($sucursales->isNotEmpty()) {
                $sucursalSeleccionadaId = ! empty($validated['sucursal_id'])
                    ? (int) $validated['sucursal_id']
                    : ($request->session()->get(SucursalContextoService::SESSION_SUCURSAL_KEY)
                        ?: $sucursales->first()->id);

                $sucursalActivaObj = $sucursales->firstWhere('id', $sucursalSeleccionadaId) ?? $sucursales->first();

                foreach ($sucursales as $suc) {
                    $esSedeIngreso = ((int) $suc->id === (int) $sucursalSeleccionadaId);
                    $cant = $esSedeIngreso ? $cantidadInicial : 0;

                    SucursalTenantService::conectar($suc);

                    DB::connection('sucursal')->transaction(function () use (
                        $suc,
                        $variante,
                        $producto,
                        $cant,
                        $esPiezaUnica,
                        $esSedeIngreso,
                        $validated,
                        $request,
                        $imagenRuta
                    ): void {
                        $existencia = Existencia::updateOrCreate(
                            [
                                'variante_sku_id' => $variante->id,
                                'sucursal_id' => $suc->id,
                            ],
                            [
                                'cantidad' => $cant,
                                'stock_minimo' => 1,
                            ]
                        );

                        if ($cant > 0 && $esPiezaUnica && Schema::connection('sucursal')->hasTable('piezas_unicas')) {
                            $serieUnica = ! empty($validated['numero_serie'])
                                ? strtoupper(trim((string) $validated['numero_serie']))
                                : ('ARC-'.$variante->sku.'-'.str_pad((string) $producto->id, 3, '0', STR_PAD_LEFT));

                            PiezaUnica::firstOrCreate(
                                ['existencia_id' => $existencia->id],
                                [
                                    'numero_serie' => $serieUnica,
                                    'certificado' => 'COA-'.strtoupper(substr(md5($variante->sku), 0, 8)),
                                    'estado' => 'disponible',
                                ]
                            );
                        }

                        if ($cant > 0 && Schema::connection('sucursal')->hasTable('movimientos_inventario')) {
                            MovimientoInventario::create([
                                'existencia_id' => $existencia->id,
                                'usuario_id' => $request->user()?->id,
                                'tipo' => 'entrada',
                                'cantidad' => $cant,
                                'motivo' => "Alta de producto [{$validated['sku']}] por {$request->user()?->nombre}",
                                'created_at' => now(),
                            ]);
                        }

                        if ($esSedeIngreso && Schema::connection('sucursal')->hasTable('bitacoras')) {
                            Bitacora::create([
                                'usuario_id' => $request->user()?->id,
                                'accion' => 'ALTA_PRODUCTO',
                                'tabla_afectada' => 'productos',
                                'registro_id' => $producto->id,
                                'detalle' => [
                                    'nombre' => $producto->nombre,
                                    'sku' => $validated['sku'],
                                    'precio' => $producto->precio,
                                    'stock_inicial' => $cant,
                                    'es_pieza_unica' => $esPiezaUnica,
                                    'usuario_nombre' => $request->user()?->nombre,
                                    'usuario_rol' => $request->user()?->roles->pluck('nombre')->all(),
                                    'imagen' => $imagenRuta,
                                ],
                                'ip' => $request->ip() ?? '127.0.0.1',
                                'created_at' => now(),
                            ]);
                        }
                    });
                }

                // Restaurar conexión a la sucursal de trabajo del usuario
                if ($sucursalActivaObj) {
                    SucursalTenantService::conectar($sucursalActivaObj);
                }
            }
        } catch (Throwable $e) {
            return back()
                ->withInput()
                ->withErrors(['database' => 'Error al guardar el producto en la base de datos: '.$e->getMessage()]);
        }

        return redirect()
            ->route('admin.productos.index')
            ->with('status', "Producto «{$validated['nombre']}» (SKU: {$validated['sku']}) dado de alta exitosamente.");
    }

    /**
     * Muestra el formulario para editar un producto existente.
     */
    public function edit(Producto $producto): View
    {
        $producto->loadMissing([
            'catalogo',
            'libro',
            'disco',
            'coleccionable',
            'variantesSku.existencias.sucursal',
            'variantesSku.existencias.piezasUnicas',
        ]);

        $variante = $producto->variantesSku->first();
        $piezaUnica = $variante ? CheckoutSimuladoController::obtenerPiezaUnicaDeVariante((int) $variante->id) : null;
        $esPiezaUnica = $variante !== null && (
            $piezaUnica !== null
            || (bool) ($producto->coleccionable?->edicion_limitada ?? false)
            || CheckoutSimuladoController::esVariantePiezaUnica($variante)
        );
        $stockActual = $variante ? (int) $variante->existencias->sum('cantidad') : 0;

        $catalogos = Schema::hasTable('catalogos')
            ? Catalogo::where('activo', true)->orderBy('nombre')->get()
            : collect();

        $sucursales = Schema::hasTable('sucursales')
            ? Sucursal::where('activa', true)->orderBy('id')->get()
            : collect();

        return view('admin.productos.edit', [
            'producto' => $producto,
            'catalogos' => $catalogos,
            'sucursales' => $sucursales,
            'esPiezaUnica' => $esPiezaUnica,
            'piezaUnica' => $piezaUnica,
            'stockActual' => $stockActual,
        ]);
    }

    /**
     * Actualiza la información de un producto, su variante SKU, existencias (solo para productos comunes) y ficha especializada.
     */
    public function update(Request $request, Producto $producto): RedirectResponse
    {
        $producto->loadMissing([
            'coleccionable',
            'variantesSku.existencias.piezasUnicas',
        ]);

        $variante = $producto->variantesSku->first();
        $piezaUnica = $variante ? CheckoutSimuladoController::obtenerPiezaUnicaDeVariante((int) $variante->id) : null;
        $esPiezaUnica = $variante !== null && (
            $piezaUnica !== null
            || (bool) ($producto->coleccionable?->edicion_limitada ?? false)
            || CheckoutSimuladoController::esVariantePiezaUnica($variante)
        );

        $anioActual = (int) date('Y');

        $rules = [
            'nombre' => ['required', 'string', 'min:3', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'precio' => ['required', 'numeric', 'min:0.01'],
            'sku' => ['required', 'string', 'max:100', Rule::unique('variantes_sku', 'sku')->ignore($variante?->id)],
            'imagen' => ['nullable', 'image', 'max:4096'],

            // Metadatos
            'autor' => ['nullable', 'string', 'max:255'],
            'editorial' => ['nullable', 'string', 'max:255'],
            'genero' => ['nullable', 'string', 'max:100'],
            'anio_publicacion' => ['nullable', 'integer', 'min:1450', 'max:'.$anioActual],
            'artista' => ['nullable', 'string', 'max:255'],
            'sello_discografico' => ['nullable', 'string', 'max:255'],
            'anio_lanzamiento' => ['nullable', 'integer', 'min:1450', 'max:'.$anioActual],
            'fabricante' => ['nullable', 'string', 'max:255'],
            'anio_edicion' => ['nullable', 'integer', 'min:1450', 'max:'.$anioActual],
        ];

        // Si el producto es Común, exigir y validar `stock` (integer >= 0).
        // Si es Pieza Única / Exclusiva, ignorar o rechazar cambios de stock para proteger su exclusividad.
        if (! $esPiezaUnica) {
            $rules['stock'] = ['required', 'integer', 'min:0', 'max:100000'];
        }

        $validated = $request->validate($rules, [
            'precio.required' => 'El precio del producto es obligatorio.',
            'precio.numeric' => 'El precio debe ser un valor numérico válido.',
            'precio.min' => 'El precio debe ser de al menos $0.01 MXN.',
            'stock.required' => 'El stock disponible es obligatorio para productos comunes.',
            'stock.integer' => 'El stock disponible debe ser un número entero de unidades.',
            'stock.min' => 'El stock disponible no puede ser negativo.',
        ]);

        $imagenRuta = null;
        if ($request->hasFile('imagen')) {
            $imagenRuta = $this->guardarImagenSubida($request->file('imagen'));
        }

        try {
            DB::transaction(function () use ($validated, $request, $producto, $variante, $imagenRuta, $esPiezaUnica): void {
                $precioAnterior = round((float) $producto->precio, 2);
                $nuevoPrecio = round((float) $validated['precio'], 2);

                $datosProducto = [
                    'nombre' => $validated['nombre'],
                    'descripcion' => $validated['descripcion'] ?? $producto->descripcion,
                    'precio' => $nuevoPrecio,
                ];
                if ($imagenRuta !== null && Schema::hasColumn('productos', 'imagen')) {
                    $datosProducto['imagen'] = $imagenRuta;
                }

                $producto->update($datosProducto);

                if ($variante) {
                    $datosVariante = [
                        'sku' => strtoupper(trim($validated['sku'])),
                        'precio' => $nuevoPrecio,
                    ];
                    if ($imagenRuta !== null && Schema::hasColumn('variantes_sku', 'imagen')) {
                        $datosVariante['imagen'] = $imagenRuta;
                    }
                    if (! $esPiezaUnica && isset($validated['stock']) && Schema::hasColumn('variantes_sku', 'stock')) {
                        $datosVariante['stock'] = (int) $validated['stock'];
                    }
                    $variante->update($datosVariante);
                }

                if (Schema::hasTable('variantes_sku') && Schema::hasColumn('variantes_sku', 'precio')) {
                    $producto->variantesSku()->update(['precio' => $nuevoPrecio]);
                }

                $stockAnterior = $variante ? (int) Existencia::where('variante_sku_id', $variante->id)->sum('cantidad') : 0;
                $stockFinal = $stockAnterior;

                // Actualizar existencias ÚNICAMENTE si el producto es Común (nunca para Piezas Únicas / Exclusivas)
                if (! $esPiezaUnica && $variante && array_key_exists('stock', $validated) && Schema::hasTable('existencias')) {
                    $nuevoStock = (int) $validated['stock'];
                    $diferenciaStock = $nuevoStock - $stockAnterior;

                    if ($diferenciaStock !== 0) {
                        $existencias = Existencia::where('variante_sku_id', $variante->id)
                            ->orderByDesc('cantidad')
                            ->orderBy('id')
                            ->lockForUpdate()
                            ->get();

                        if ($existencias->isEmpty()) {
                            $sucursalId = $request->session()->get(SucursalContextoService::SESSION_SUCURSAL_KEY)
                                ?: (Schema::hasTable('sucursales') ? Sucursal::where('activa', true)->orderBy('id')->value('id') : null);

                            if ($sucursalId) {
                                $nuevaExistencia = Existencia::create([
                                    'variante_sku_id' => $variante->id,
                                    'sucursal_id' => (int) $sucursalId,
                                    'cantidad' => $nuevoStock,
                                    'stock_minimo' => 1,
                                ]);

                                if ($nuevoStock > 0 && Schema::hasTable('movimientos_inventario')) {
                                    MovimientoInventario::create([
                                        'existencia_id' => $nuevaExistencia->id,
                                        'usuario_id' => $request->user()?->id,
                                        'tipo' => 'entrada',
                                        'cantidad' => $nuevoStock,
                                        'motivo' => 'Ajuste manual desde edición de producto',
                                        'created_at' => now(),
                                    ]);
                                }
                            }
                        } elseif ($diferenciaStock > 0) {
                            $sucursalActivaId = $request->session()->get(SucursalContextoService::SESSION_SUCURSAL_KEY);
                            $existenciaPrincipal = ($sucursalActivaId
                                ? $existencias->firstWhere('sucursal_id', (int) $sucursalActivaId)
                                : null) ?? $existencias->first();

                            $existenciaPrincipal->increment('cantidad', $diferenciaStock);

                            if (Schema::hasTable('movimientos_inventario')) {
                                MovimientoInventario::create([
                                    'existencia_id' => $existenciaPrincipal->id,
                                    'usuario_id' => $request->user()?->id,
                                    'tipo' => 'entrada',
                                    'cantidad' => $diferenciaStock,
                                    'motivo' => 'Ajuste manual desde edición de producto',
                                    'created_at' => now(),
                                ]);
                            }
                        } else {
                            $porDescontar = abs($diferenciaStock);
                            foreach ($existencias as $existencia) {
                                if ($porDescontar <= 0) {
                                    break;
                                }
                                $actualSede = (int) $existencia->cantidad;
                                if ($actualSede <= 0) {
                                    continue;
                                }
                                $descuento = min($actualSede, $porDescontar);
                                $existencia->decrement('cantidad', $descuento);
                                $porDescontar -= $descuento;

                                if (Schema::hasTable('movimientos_inventario')) {
                                    MovimientoInventario::create([
                                        'existencia_id' => $existencia->id,
                                        'usuario_id' => $request->user()?->id,
                                        'tipo' => 'ajuste',
                                        'cantidad' => $descuento,
                                        'motivo' => 'Ajuste manual desde edición de producto',
                                        'created_at' => now(),
                                    ]);
                                }
                            }
                        }

                        $stockFinal = $nuevoStock;
                    }
                }

                // Actualizar metadatos según ficha
                if ($producto->libro) {
                    $datosLibroUpdate = array_filter([
                        'autor' => $request->input('autor'),
                        'editorial' => $request->input('editorial'),
                        'genero' => $request->input('genero'),
                    ]);
                    if ($imagenRuta !== null && Schema::hasColumn('libros', 'imagen')) {
                        $datosLibroUpdate['imagen'] = $imagenRuta;
                    }
                    if (! empty($datosLibroUpdate)) {
                        $producto->libro->update($datosLibroUpdate);
                    }
                } elseif ($producto->disco) {
                    $datosDiscoUpdate = array_filter([
                        'artista' => $request->input('artista'),
                        'sello' => $request->input('sello_discografico'),
                        'genero' => $request->input('genero'),
                    ]);
                    if ($imagenRuta !== null && Schema::hasColumn('discos', 'imagen')) {
                        $datosDiscoUpdate['imagen'] = $imagenRuta;
                    }
                    if (! empty($datosDiscoUpdate)) {
                        $producto->disco->update($datosDiscoUpdate);
                    }
                } elseif ($producto->coleccionable) {
                    $datosColeccionableUpdate = array_filter([
                        'marca' => $request->input('fabricante'),
                    ]);
                    if ($imagenRuta !== null && Schema::hasColumn('coleccionables', 'imagen')) {
                        $datosColeccionableUpdate['imagen'] = $imagenRuta;
                    }
                    if (! empty($datosColeccionableUpdate)) {
                        $producto->coleccionable->update($datosColeccionableUpdate);
                    }
                }

                Bitacora::create([
                    'usuario_id' => $request->user()?->id,
                    'accion' => 'EDICION_PRODUCTO',
                    'tabla_afectada' => 'productos',
                    'registro_id' => $producto->id,
                    'detalle' => [
                        'nombre' => $producto->nombre,
                        'sku' => $validated['sku'],
                        'precio_anterior' => $precioAnterior,
                        'precio' => $nuevoPrecio,
                        'es_pieza_unica' => $esPiezaUnica,
                        'stock_anterior' => $stockAnterior,
                        'stock_actual' => $stockFinal,
                        'usuario_nombre' => $request->user()?->nombre,
                    ],
                    'ip' => $request->ip() ?? '127.0.0.1',
                    'created_at' => now(),
                ]);
            });
        } catch (Throwable $e) {
            return back()
                ->withInput()
                ->withErrors(['database' => 'Error al actualizar el producto en la base de datos: '.$e->getMessage()]);
        }

        return redirect()
            ->route('admin.productos.index')
            ->with('status', "Producto «{$validated['nombre']}» actualizado correctamente.");
    }

    /**
     * Alterna el estado activo/baja de un producto (Dar de Baja o Reactivar).
     * Oculta o habilita inmediatamente el producto en el catálogo público sin borrar historiales.
     */
    public function toggleEstado(Request $request, Producto $producto): RedirectResponse|JsonResponse
    {
        $estadoAnterior = (bool) $producto->activo;
        $nuevoEstado = $request->has('activo')
            ? (bool) $request->input('activo')
            : ! $estadoAnterior;

        $producto->activo = $nuevoEstado;
        $producto->save();

        // Cascada a sus variantes SKU para consistencia de tienda
        $producto->variantesSku()->update(['activa' => $nuevoEstado]);

        $accionAudit = $nuevoEstado ? 'REACTIVACION_PRODUCTO' : 'BAJA_PRODUCTO';
        $mensaje = $nuevoEstado
            ? "Producto «{$producto->nombre}» reactivado y habilitado exitosamente en el catálogo público."
            : "Producto «{$producto->nombre}» dado de baja y ocultado de la tienda pública sin borrar su historial.";

        Bitacora::create([
            'usuario_id' => $request->user()?->id,
            'accion' => $accionAudit,
            'tabla_afectada' => 'productos',
            'registro_id' => $producto->id,
            'detalle' => [
                'nombre' => $producto->nombre,
                'estado_anterior' => $estadoAnterior ? 'activo' : 'baja',
                'nuevo_estado' => $nuevoEstado ? 'activo' : 'baja',
                'usuario_nombre' => $request->user()?->nombre,
                'usuario_rol' => $request->user()?->roles->pluck('nombre')->all(),
            ],
            'ip' => $request->ip() ?? '127.0.0.1',
            'created_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'activo' => $nuevoEstado,
                'message' => $mensaje,
            ]);
        }

        return back()->with('status', $mensaje);
    }

    /**
     * Acción explícita para Dar de Baja un producto.
     */
    public function baja(Request $request, Producto $producto): RedirectResponse|JsonResponse
    {
        $request->merge(['activo' => false]);

        return $this->toggleEstado($request, $producto);
    }

    /**
     * Acción explícita para Reactivar / Dar de Alta un producto previamente dado de baja.
     */
    public function reactivar(Request $request, Producto $producto): RedirectResponse|JsonResponse
    {
        $request->merge(['activo' => true]);

        return $this->toggleEstado($request, $producto);
    }

    /**
     * Actualiza la fotografía de portada de un producto existente.
     */
    public function actualizarImagen(Request $request, Producto $producto): RedirectResponse
    {
        $request->validate([
            'imagen' => ['required', 'image', 'max:4096'],
        ], [
            'imagen.required' => 'Debe seleccionar un archivo de imagen.',
            'imagen.image' => 'El archivo debe ser una imagen válida (JPG, PNG, WEBP).',
            'imagen.max' => 'La imagen no debe superar los 4MB.',
        ]);

        $imagenRuta = $this->guardarImagenSubida($request->file('imagen'));

        $producto->update(['imagen' => $imagenRuta]);
        $producto->variantesSku()->update(['imagen' => $imagenRuta]);

        if ($producto->disco && Schema::hasColumn('discos', 'imagen')) {
            $producto->disco->update(['imagen' => $imagenRuta]);
        } elseif ($producto->libro && Schema::hasColumn('libros', 'imagen')) {
            $producto->libro->update(['imagen' => $imagenRuta]);
        } elseif ($producto->coleccionable && Schema::hasColumn('coleccionables', 'imagen')) {
            $producto->coleccionable->update(['imagen' => $imagenRuta]);
        }

        Bitacora::create([
            'usuario_id' => $request->user()?->id,
            'accion' => 'ACTUALIZACION_IMAGEN_PRODUCTO',
            'tabla_afectada' => 'productos',
            'registro_id' => $producto->id,
            'detalle' => [
                'nombre' => $producto->nombre,
                'nueva_imagen' => $imagenRuta,
                'usuario_nombre' => $request->user()?->nombre,
            ],
            'ip' => $request->ip() ?? '127.0.0.1',
            'created_at' => now(),
        ]);

        return back()->with('status', "Fotografía de «{$producto->nombre}» actualizada exitosamente.");
    }

    /**
     * Modifica rápida y directamente el precio de un producto desde las tablas de Catálogo e Inventario.
     * Actualiza tanto el producto como sus variantes SKU y registra la auditoría en Bitácora.
     * Los carritos activos con Productos Comunes conservan su `precio_unitario_congelado`.
     */
    public function actualizarPrecio(Request $request, Producto $producto): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'precio' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
        ], [
            'precio.required' => 'Por favor ingrese el nuevo precio del producto.',
            'precio.numeric' => 'El precio debe ser un valor numérico válido.',
            'precio.min' => 'El precio debe ser de al menos $0.01 MXN.',
            'precio.max' => 'El precio ingresado excede el límite permitido.',
        ]);

        $precioAnterior = round((float) $producto->precio, 2);
        $nuevoPrecio = round((float) $validated['precio'], 2);

        DB::transaction(function () use ($request, $producto, $precioAnterior, $nuevoPrecio): void {
            $producto->update(['precio' => $nuevoPrecio]);

            if (Schema::hasTable('variantes_sku') && Schema::hasColumn('variantes_sku', 'precio')) {
                $producto->variantesSku()->update(['precio' => $nuevoPrecio]);
            }

            if (Schema::hasTable('bitacoras')) {
                Bitacora::create([
                    'usuario_id' => $request->user()?->id,
                    'accion' => 'ACTUALIZAR_PRECIO_PRODUCTO',
                    'tabla_afectada' => 'productos',
                    'registro_id' => $producto->id,
                    'detalle' => [
                        'nombre' => $producto->nombre,
                        'precio_anterior' => $precioAnterior,
                        'precio_nuevo' => $nuevoPrecio,
                        'usuario_nombre' => $request->user()?->nombre,
                        'usuario_rol' => $request->user()?->roles->pluck('nombre')->all(),
                    ],
                    'ip' => $request->ip() ?? '127.0.0.1',
                    'created_at' => now(),
                ]);
            }
        });

        $precioFormateado = '$'.number_format($nuevoPrecio, 2).' MXN';
        $mensaje = "Precio actualizado correctamente para «{$producto->nombre}» a {$precioFormateado}.";

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $mensaje,
                'producto_id' => $producto->id,
                'precio_anterior' => $precioAnterior,
                'precio' => $nuevoPrecio,
                'precio_formateado' => '$'.number_format($nuevoPrecio, 2),
            ]);
        }

        return back()->with('status', $mensaje);
    }

    /**
     * Descarga la plantilla oficial Excel (.xlsx) con 3 pestañas (Libros, Discos y Coleccionables).
     */
    public function descargarPlantillaExcel(ImportacionProductosService $importador): StreamedResponse
    {
        $contenido = $importador->generarPlantillaExcel();

        return response()->streamDownload(function () use ($contenido): void {
            echo $contenido;
        }, 'plantilla_productos_archivum.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Descarga la plantilla oficial CSV (UTF-8) para carga masiva de productos.
     */
    public function descargarPlantillaCsv(ImportacionProductosService $importador): StreamedResponse
    {
        $contenido = $importador->generarPlantillaCsv();

        return response()->streamDownload(function () use ($contenido): void {
            echo $contenido;
        }, 'plantilla_productos_archivum.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Procesa la importación masiva de productos desde un Excel (.xlsx) o CSV (UTF-8) y un ZIP opcional de imágenes.
     */
    public function importarCsv(Request $request, ImportacionProductosService $importador): RedirectResponse
    {
        $request->validate([
            'archivo_csv' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'archivo_zip' => ['nullable', 'file', 'mimes:zip', 'max:51200'],
        ], [
            'archivo_csv.required' => 'Debe seleccionar un archivo Excel (.xlsx) o CSV para ejecutar la carga masiva.',
            'archivo_csv.file' => 'El archivo adjunto no es válido.',
            'archivo_csv.mimes' => 'El archivo de datos debe tener extensión .xlsx, .xls, .csv o .txt.',
            'archivo_csv.max' => 'El archivo de datos no debe superar los 10 MB.',
            'archivo_zip.file' => 'El archivo ZIP adjunto no es válido.',
            'archivo_zip.mimes' => 'El paquete de imágenes debe ser un archivo .zip válido.',
            'archivo_zip.max' => 'El archivo ZIP no debe superar los 50 MB.',
        ]);

        try {
            $resumen = $importador->importar(
                archivoDatos: $request->file('archivo_csv'),
                archivoZip: $request->file('archivo_zip'),
                usuario: $request->user(),
                ip: $request->ip() ?? '127.0.0.1'
            );
        } catch (RuntimeException|Throwable $e) {
            return redirect()
                ->route('admin.productos.index')
                ->withErrors(['archivo_csv' => $e->getMessage()]);
        }

        $totalAplicados = $resumen['creados'] + $resumen['actualizados'];
        $mensaje = "Carga masiva finalizada: {$resumen['creados']} productos creados, {$resumen['actualizados']} actualizados, {$resumen['imagenes_extraidas']} imágenes extraídas y {$resumen['omitidos']} filas con error.";

        return redirect()
            ->route('admin.productos.index')
            ->with('status', $totalAplicados > 0 ? $mensaje : null)
            ->with('importacion_resumen', $resumen);
    }

    /**
     * Oculta/desactiva el producto sin borrar el historial ni relaciones.
     */
    public function destroy(Request $request, Producto $producto): RedirectResponse
    {
        return $this->baja($request, $producto);
    }
}
