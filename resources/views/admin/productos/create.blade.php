<x-layouts.admin title="ARCHIVUM · Dar de Alta Producto" active-route="admin-productos">
    <div class="max-w-5xl mx-auto space-y-6">

        {{-- Encabezado Bento --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <a href="{{ route('admin.productos.index') }}" class="inline-flex items-center gap-1.5 text-xs font-label-code text-primary dark:text-purple-300 hover:underline mb-1">
                    <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                    <span>Regresar al Catálogo de Productos</span>
                </a>
                <h1 class="text-2xl font-bold text-on-surface dark:text-white font-quicksand">
                    Dar de Alta Producto en Catálogo
                </h1>
                <p class="text-xs text-on-surface-variant dark:text-purple-200/70 font-label-code uppercase tracking-wider mt-0.5">
                    Registro de nuevo producto &middot; Autorizado para Administradores y Personal Operativo
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.inventario') }}" class="px-3.5 py-2 rounded-xl border border-purple-200 bg-purple-100 hover:bg-purple-200 text-purple-800 dark:bg-white/5 dark:border-purple-500/30 dark:text-purple-300 text-xs font-label-md flex items-center gap-1.5 transition">
                    <span class="material-symbols-outlined text-[16px]">warehouse</span>
                    <span>Ver Inventario</span>
                </a>
            </div>
        </div>

        {{-- Alertas de Error --}}
        @if ($errors->any())
            <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-300 dark:border-rose-700/60 text-rose-800 dark:text-rose-200 text-sm space-y-1.5 shadow-xs">
                <div class="flex items-center gap-2 font-bold text-xs uppercase tracking-wider">
                    <span class="material-symbols-outlined text-rose-600 dark:text-rose-400 text-[18px]">error</span>
                    <span>Corrige los siguientes campos para continuar:</span>
                </div>
                <ul class="list-disc list-inside text-xs space-y-1 pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Formulario Principal con Estilo Bento y Soporte de Modo Claro / Oscuro --}}
        <form id="form_alta_producto" method="POST" action="{{ route('admin.productos.store') }}" enctype="multipart/form-data" class="space-y-6" novalidate>
            @csrf

            {{-- 1. Información General del Producto --}}
            <div class="bg-surface-container-lowest dark:bg-[#1a1329] p-6 rounded-3xl border border-purple-200/70 dark:border-purple-800/40 shadow-xs space-y-4">
                <div class="flex items-center gap-2 border-b border-purple-100 dark:border-purple-900/40 pb-3">
                    <span class="material-symbols-outlined text-primary dark:text-purple-300 text-[22px]">inventory_2</span>
                    <h2 class="text-sm font-bold uppercase font-label-code text-on-surface dark:text-white">1. Identificación Principal del Producto</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    {{-- Catálogo / Categoría --}}
                    <div>
                        <label for="select_catalogo" class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">
                            Categoría / Catálogo <span class="text-rose-500">*</span>
                        </label>
                        <select
                            id="select_catalogo"
                            name="catalogo_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white focus:outline-none focus:border-primary"
                        >
                            @foreach ($catalogos as $cat)
                                <option
                                    value="{{ $cat->id }}"
                                    data-tipo="{{ strtolower($cat->tipo ?? '') }}"
                                    data-nombre="{{ strtolower($cat->nombre ?? '') }}"
                                    @selected((string) old('catalogo_id') === (string) $cat->id)
                                >
                                    {{ $cat->nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Código SKU --}}
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <label for="input_sku" class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold">
                                Código SKU <span class="text-rose-500">*</span>
                            </label>
                            <span id="badge_sku_auto" class="text-[10px] font-label-code font-bold px-2 py-0.5 rounded-full bg-purple-100 text-purple-700 dark:bg-purple-900/50 dark:text-purple-300">
                                Autogenerado por sucursal
                            </span>
                        </div>
                        <div class="relative flex items-center gap-1.5">
                            <input
                                type="text"
                                id="input_sku"
                                name="sku"
                                value="{{ old('sku') }}"
                                required
                                readonly
                                placeholder="Ej. BA-LIB-1967-SUDAM-01"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-purple-50/50 dark:bg-[#161124] text-on-surface dark:text-white font-label-code uppercase focus:outline-none focus:border-primary"
                            />
                            <button
                                type="button"
                                id="btn_toggle_sku_manual"
                                title="Editar manualmente"
                                class="shrink-0 px-2.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 bg-white dark:bg-[#1f1a2e] text-purple-700 dark:text-purple-300 hover:bg-purple-50 dark:hover:bg-purple-900/40 text-xs font-semibold flex items-center gap-1 transition cursor-pointer"
                            >
                                <span id="icon_sku_lock" class="material-symbols-outlined text-[16px]">lock</span>
                                <span id="text_sku_lock" class="hidden sm:inline text-[11px]">Editar</span>
                            </button>
                        </div>
                        <p id="err_input_sku" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>

                    {{-- Estado de Conservación / Graduación --}}
                    <div>
                        <label for="select_conservacion" class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">
                            Estado de Conservación
                        </label>
                        <select
                            id="select_conservacion"
                            name="estado_conservacion"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white focus:outline-none focus:border-primary"
                        >
                            <option value="MINT (M)" @selected(old('estado_conservacion') === 'MINT (M)')>MINT (M) &middot; Impecable / Como Nuevo</option>
                            <option value="NEAR MINT (NM)" @selected(old('estado_conservacion') === 'NEAR MINT (NM)')>NEAR MINT (NM) &middot; Casi Nuevo</option>
                            <option value="VERY FINE (VF)" @selected(old('estado_conservacion') === 'VERY FINE (VF)')>VERY FINE (VF) &middot; Muy Fino de Época</option>
                            <option value="FINE (F)" @selected(old('estado_conservacion') === 'FINE (F)')>FINE (F) &middot; Buen Estado Conservado</option>
                            <option value="VERY GOOD (VG)" @selected(old('estado_conservacion') === 'VERY GOOD (VG)')>VERY GOOD (VG) &middot; Desgaste Clásico de Época</option>
                        </select>
                    </div>

                    {{-- Título / Nombre Completo del Producto --}}
                    <div class="md:col-span-3">
                        <label for="input_nombre" class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">
                            Título / Nombre de la Pieza <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="input_nombre"
                            name="nombre"
                            value="{{ old('nombre') }}"
                            required
                            placeholder="Ej. Cien Años de Soledad (Primera Edición Editorial Sudamericana 1967)"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white font-medium focus:outline-none focus:border-primary"
                        />
                        <p id="err_input_nombre" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>
                </div>
            </div>

            {{-- 2. Ficha Curatorial Dinámica según Categoría (Libros, Discos o Coleccionables) --}}
            <div class="bg-surface-container-lowest dark:bg-[#1a1329] p-6 rounded-3xl border border-purple-200/70 dark:border-purple-800/40 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-purple-100 dark:border-purple-900/40 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary dark:text-purple-300 text-[22px]" id="icono_ficha">auto_stories</span>
                        <h2 class="text-sm font-bold uppercase font-label-code text-on-surface dark:text-white" id="titulo_ficha">
                            2. Ficha Técnica del Producto
                        </h2>
                    </div>
                    <span id="badge_ficha" class="text-[10px] font-label-code text-primary dark:text-purple-300 uppercase font-bold bg-purple-100 dark:bg-purple-900/50 px-2.5 py-0.5 rounded-full border border-purple-300 dark:border-purple-700/60">
                        Metadatos &middot; Libros
                    </span>
                </div>

                {{-- Panel A: LIBROS --}}
                <div id="panel_libro" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Autor / Escritor</label>
                        <input type="text" name="autor" value="{{ old('autor') }}" placeholder="Ej. Gabriel García Márquez" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white" />
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Editorial</label>
                        <input type="text" id="input_editorial" name="editorial" value="{{ old('editorial') }}" placeholder="Ej. Editorial Sudamericana" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white" />
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Género Literario</label>
                        <input type="text" name="genero" value="{{ old('genero') }}" placeholder="Ej. Novela / Realismo Mágico" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white" />
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Año de Publicación</label>
                        <input type="number" id="input_anio_publicacion" name="anio_publicacion" min="1450" max="{{ date('Y') }}" step="1" value="{{ old('anio_publicacion') }}" placeholder="1967" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white font-tabular-data" />
                        <p id="err_input_anio_publicacion" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Número de Páginas</label>
                        <input type="number" id="input_paginas" name="paginas" min="1" max="20000" step="1" value="{{ old('paginas') }}" placeholder="471" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white font-tabular-data" />
                        <p id="err_input_paginas" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Código ISBN (Opcional)</label>
                        <input type="text" id="input_isbn" name="isbn" value="{{ old('isbn') }}" placeholder="978-950-07-0000-0" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white font-label-code" />
                        <p id="err_input_isbn" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>
                </div>

                {{-- Panel B: DISCOS Y VINILOS --}}
                <div id="panel_disco" class="hidden grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Artista / Intérprete</label>
                        <input type="text" name="artista" value="{{ old('artista') }}" placeholder="Ej. Miles Davis / The Beatles" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white" />
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Sello Discográfico</label>
                        <input type="text" id="input_sello" name="sello_discografico" value="{{ old('sello_discografico') }}" placeholder="Ej. Columbia Records / Blue Note" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white" />
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Formato Fonográfico</label>
                        <select name="formato" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white">
                            <option value="vinilo">Vinilo LP 180g (Prensado Analógico)</option>
                            <option value="CD">Disco Compacto (CD Audiofilia)</option>
                            <option value="cassette">Cassette Original</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Año de Lanzamiento</label>
                        <input type="number" id="input_anio_lanzamiento" name="anio_lanzamiento" min="1450" max="{{ date('Y') }}" step="1" value="{{ old('anio_lanzamiento') }}" placeholder="1959" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white font-tabular-data" />
                        <p id="err_input_anio_lanzamiento" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Velocidad / RPM</label>
                        <input type="text" name="rpm" value="{{ old('rpm') }}" placeholder="33 ⅓ RPM" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white" />
                    </div>
                </div>

                {{-- Panel C: COLECCIONABLES Y MEMORABILIA --}}
                <div id="panel_coleccionable" class="hidden grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Fabricante / Marca</label>
                        <input type="text" id="input_fabricante" name="fabricante" value="{{ old('fabricante') }}" placeholder="Ej. Kaiyodo / Royal Mint / Lego" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white" />
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Subcategoría</label>
                        <select name="categoria" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white">
                            <option value="figuras">Figuras (Cultura Pop & Anime)</option>
                            <option value="numismatica">Numismática (Monedas & Billetes)</option>
                            <option value="juguetes">Juguetes y Manufacturas</option>
                            <option value="historicos">Objetos Históricos Notariados</option>
                            <option value="videojuegos">Memorabilia Gamer & Retro</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Material de Confección</label>
                        <input type="text" name="material" value="{{ old('material') }}" placeholder="Ej. Resina Polystone / Oro Puro 900" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white" />
                    </div>
                    <div>
                        <label class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">Año de Fabricación / Edición</label>
                        <input type="number" id="input_anio_edicion" name="anio_edicion" min="1450" max="{{ date('Y') }}" step="1" value="{{ old('anio_edicion') }}" placeholder="1982" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white font-tabular-data" />
                        <p id="err_input_anio_edicion" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>
                </div>
            </div>

            {{-- 3. Precios, Existencia y Fotografía de Portada --}}
            <div class="bg-surface-container-lowest dark:bg-[#1a1329] p-6 rounded-3xl border border-purple-200/70 dark:border-purple-800/40 shadow-xs space-y-4">
                <div class="flex items-center gap-2 border-b border-purple-100 dark:border-purple-900/40 pb-3">
                    <span class="material-symbols-outlined text-primary dark:text-purple-300 text-[22px]">payments</span>
                    <h2 class="text-sm font-bold uppercase font-label-code text-on-surface dark:text-white">3. Precio, Sucursal de Ingreso &amp; Fotografía</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    {{-- Precio Base --}}
                    <div>
                        <label for="input_precio" class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">
                            Precio (MXN) <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute left-3 top-2.5 text-sm font-bold text-outline">$</span>
                            <input
                                type="number"
                                step="0.01"
                                min="0.01"
                                id="input_precio"
                                name="precio"
                                value="{{ old('precio') }}"
                                required
                                placeholder="18500.00"
                                class="w-full pl-8 pr-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white font-tabular-data font-bold focus:outline-none focus:border-primary"
                            />
                        </div>
                        <p id="err_input_precio" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>

                    {{-- Stock Inicial --}}
                    <div>
                        <label for="input_stock" class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">
                            Stock Inicial (Piezas) <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="number"
                            min="1"
                            max="10000"
                            step="1"
                            id="input_stock"
                            name="stock_inicial"
                            value="{{ old('stock_inicial', 1) }}"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white font-tabular-data focus:outline-none focus:border-primary"
                        />
                        <p id="err_input_stock" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                        <p class="text-[10px] text-on-surface-variant dark:text-purple-200/70 mt-1 font-label-code">
                            Pieza única: 1 unidad &middot; Producto común: &gt;1 unidades
                        </p>
                    </div>

                    {{-- Régimen del Producto: Común vs Pieza Única --}}
                    <div class="md:col-span-3 p-3.5 rounded-2xl bg-purple-50/60 dark:bg-purple-950/30 border border-purple-200/80 dark:border-purple-800/50 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <label class="inline-flex items-center gap-2.5 cursor-pointer text-xs font-semibold text-on-surface dark:text-white">
                            <input
                                type="checkbox"
                                id="check_es_pieza_unica"
                                name="es_pieza_unica"
                                value="1"
                                @checked(old('es_pieza_unica', false))
                                class="w-4 h-4 rounded border-purple-300 text-primary focus:ring-primary"
                            />
                            <span>Registrar como Pieza Única / Exclusiva (1/1 con número de serie y stock fijo de 1 unidad)</span>
                        </label>
                        <input
                            type="text"
                            id="input_numero_serie"
                            name="numero_serie"
                            value="{{ old('numero_serie') }}"
                            placeholder="N.º de serie opcional (ej. ARC-2026-001)"
                            class="px-3 py-1.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white font-label-code uppercase"
                        />
                    </div>

                    {{-- Sucursal / Sede de Custodia --}}
                    <div>
                        <label for="select_sucursal" class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">
                            Sede de Ingreso Inicial
                        </label>
                        @if (auth()->user()?->esAdmin())
                            <select
                                id="select_sucursal"
                                name="sucursal_id"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white focus:outline-none focus:border-primary"
                            >
                                @foreach ($sucursales as $suc)
                                    <option value="{{ $suc->id }}" data-nombre="{{ $suc->nombre }}" @selected((int) old('sucursal_id', $sucursalActivaId) === $suc->id)>
                                        {{ $suc->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        @else
                            @php
                                $sucFija = $sucursales->firstWhere('id', (int) $sucursalActivaId) ?? auth()->user()?->sucursal;
                            @endphp
                            <input type="hidden" id="select_sucursal" name="sucursal_id" value="{{ $sucFija?->id ?? $sucursalActivaId }}" data-nombre="{{ $sucFija?->nombre ?? 'Sucursal' }}" />
                            <div class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-purple-50/70 dark:bg-[#161124] text-purple-900 dark:text-purple-200 font-semibold flex items-center gap-2">
                                <span class="material-symbols-outlined text-[16px] text-primary">lock</span>
                                <span>{{ $sucFija?->nombre ?? 'Sucursal asignada' }}</span>
                            </div>
                        @endif
                    </div>

                    {{-- Descripción del Producto --}}
                    <div class="md:col-span-3">
                        <label for="input_descripcion" class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold mb-1">
                            Descripción del Producto
                        </label>
                        <textarea
                            id="input_descripcion"
                            name="descripcion"
                            rows="3"
                            placeholder="Describa las características, edición, estado de conservación o detalles del producto..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white focus:outline-none focus:border-primary resize-y"
                        >{{ old('descripcion') }}</textarea>
                    </div>

                    {{-- Fotografía con Dropzone y Vista Previa --}}
                    <div class="md:col-span-3 space-y-2">
                        <label for="input_imagen" class="block text-xs font-label-code uppercase text-on-surface dark:text-white font-semibold">
                            Fotografía de Portada (JPG, PNG, WEBP &middot; Máx 4MB)
                        </label>

                        <div class="flex flex-col sm:flex-row items-center gap-4 p-4 rounded-2xl border-2 border-dashed border-purple-200 dark:border-purple-800/60 bg-surface-container-low/40 dark:bg-[#140d20]">
                            <img
                                id="create_preview_img"
                                src=""
                                alt="Vista previa"
                                class="hidden w-20 h-20 object-cover rounded-xl border border-purple-300 dark:border-purple-700 shadow-xs"
                            />
                            <div class="flex-1 space-y-1 text-center sm:text-left">
                                <p id="create_preview_label" class="text-xs font-semibold text-on-surface dark:text-white">
                                    Seleccione o arrastre la fotografía oficial de la pieza
                                </p>
                                <p class="text-[11px] text-on-surface-variant dark:text-purple-200/70 font-label-code">
                                    Se publicará en la galería y carrusel 3D de la tienda pública
                                </p>
                            </div>
                            <input
                                type="file"
                                id="input_imagen"
                                name="imagen"
                                accept="image/*"
                                class="text-xs file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-primary file:text-white hover:file:opacity-90 border border-purple-200 dark:border-purple-800/60 rounded-xl p-1.5 bg-white dark:bg-[#1f1a2e] text-on-surface dark:text-white cursor-pointer"
                            />
                        </div>
                    </div>
                </div>
            </div>

            {{-- Botones de Acción Final --}}
            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="{{ route('admin.productos.index') }}" class="px-5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-xs font-semibold text-outline dark:text-purple-300 hover:text-on-surface transition">
                    Cancelar
                </a>
                <button
                    type="submit"
                    id="btn_submit_producto"
                    class="btn-glass-purple px-6 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider shadow-md flex items-center gap-2 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    <span class="material-symbols-outlined text-[18px]">verified</span>
                    <span>Registrar &amp; Dar de Alta en Tienda</span>
                </button>
            </div>
        </form>

    </div>

    <script>
        (function () {
            const ANIO_ACTUAL = new Date().getFullYear();
            const SKUS_EXISTENTES = new Set(@json($skusExistentes ?? []));

            const form = document.getElementById('form_alta_producto');
            const btnSubmit = document.getElementById('btn_submit_producto');
            const selectCat = document.getElementById('select_catalogo');
            const selectSucursal = document.getElementById('select_sucursal');
            const panelLibro = document.getElementById('panel_libro');
            const panelDisco = document.getElementById('panel_disco');
            const panelColeccionable = document.getElementById('panel_coleccionable');
            const badgeFicha = document.getElementById('badge_ficha');
            const iconoFicha = document.getElementById('icono_ficha');

            const inputSku = document.getElementById('input_sku');
            const badgeSkuAuto = document.getElementById('badge_sku_auto');
            const btnToggleSku = document.getElementById('btn_toggle_sku_manual');
            const iconSkuLock = document.getElementById('icon_sku_lock');
            const textSkuLock = document.getElementById('text_sku_lock');

            const inputNombre = document.getElementById('input_nombre');
            const inputDescripcion = document.getElementById('input_descripcion');
            const inputPrecio = document.getElementById('input_precio');
            const inputStock = document.getElementById('input_stock');
            const checkUnica = document.getElementById('check_es_pieza_unica');

            const inputEditorial = document.getElementById('input_editorial');
            const inputSello = document.getElementById('input_sello');
            const inputFabricante = document.getElementById('input_fabricante');

            const inputAnioPub = document.getElementById('input_anio_publicacion');
            const inputAnioLanz = document.getElementById('input_anio_lanzamiento');
            const inputAnioEd = document.getElementById('input_anio_edicion');
            const inputPaginas = document.getElementById('input_paginas');
            const inputIsbn = document.getElementById('input_isbn');

            let skuManual = Boolean(@json(old('sku') ? true : false));

            const PLACEHOLDERS = {
                DIS: {
                    titulo: 'Ej. Abbey Road (Prensado Original Reino Unido 1969)',
                    sku: 'Ej. COY-DIS-1969-APPLE-01',
                    descripcion: 'Ej. Vinilo LP 180g, funda gatefold original sin rayones, incluye inserto...',
                },
                LIB: {
                    titulo: 'Ej. Cien Años de Soledad (Primera Edición Editorial Sudamericana 1967)',
                    sku: 'Ej. BA-LIB-1967-SUDAM-01',
                    descripcion: 'Ej. Tapa dura con sobrecubierta original, páginas limpias sin subrayados...',
                },
                COL: {
                    titulo: 'Ej. Moneda Libertad Onza Plata Pura 1982 (Acabado Proof)',
                    sku: 'Ej. ALM-COL-1982-CASAM-01',
                    descripcion: 'Ej. Pieza certificada en cápsula acrílica protectora, incluye certificado de autenticidad...',
                },
            };

            function limpiarTexto(str) {
                return (str || '')
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .toUpperCase()
                    .replace(/[^A-Z0-9]/g, '');
            }

            function obtenerCategoriaActual() {
                const opt = selectCat?.selectedOptions?.[0];
                const tipo = (opt?.dataset.tipo || '').toLowerCase();
                const nombre = (opt?.dataset.nombre || '').toLowerCase();

                if (tipo === 'disco' || tipo === 'vinilo' || nombre.includes('disco') || nombre.includes('vinil')) {
                    return 'DIS';
                }
                if (tipo === 'coleccionable' || nombre.includes('coleccion') || nombre.includes('memora')) {
                    return 'COL';
                }
                return 'LIB';
            }

            function obtenerPrefijoSucursal() {
                let nombreSuc = '';
                if (selectSucursal?.tagName === 'SELECT') {
                    const opt = selectSucursal.selectedOptions?.[0];
                    nombreSuc = opt?.dataset.nombre || opt?.textContent || '';
                } else if (selectSucursal) {
                    nombreSuc = selectSucursal.dataset.nombre || '';
                }
                const norm = nombreSuc.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
                if (norm.includes('bellas artes')) return 'BA';
                if (norm.includes('coyoacan')) return 'COY';
                if (norm.includes('almacen')) return 'ALM';
                const limpio = limpiarTexto(nombreSuc);
                return limpio.slice(0, 3) || 'SUC';
            }

            function generarSkuAutomatico() {
                if (skuManual || !inputSku) return;
                const cat = obtenerCategoriaActual();
                const prefSuc = obtenerPrefijoSucursal();

                let anioVal = '';
                if (cat === 'DIS') anioVal = (inputAnioLanz?.value || '').trim();
                else if (cat === 'COL') anioVal = (inputAnioEd?.value || '').trim();
                else anioVal = (inputAnioPub?.value || '').trim();

                const anioNum = parseInt(anioVal, 10);
                const anioStr = (!isNaN(anioNum) && anioNum >= 1450 && anioNum <= ANIO_ACTUAL)
                    ? String(anioNum)
                    : String(ANIO_ACTUAL);

                let fuente = '';
                if (cat === 'DIS') fuente = inputSello?.value || inputNombre?.value || 'VINIL';
                else if (cat === 'COL') fuente = inputFabricante?.value || inputNombre?.value || 'PIEZA';
                else fuente = inputEditorial?.value || inputNombre?.value || 'LIBRO';

                const abrev = limpiarTexto(fuente).slice(0, 5) || 'ITEM';
                const base = `${prefSuc}-${cat}-${anioStr}-${abrev}`;

                let seq = 1;
                let candidato = `${base}-${String(seq).padStart(2, '0')}`;
                while (SKUS_EXISTENTES.has(candidato) && seq < 999) {
                    seq++;
                    candidato = `${base}-${String(seq).padStart(2, '0')}`;
                }

                inputSku.value = candidato;
                validarCampo(inputSku);
            }

            function actualizarEstadoSkuUi() {
                if (!inputSku) return;
                if (skuManual) {
                    inputSku.removeAttribute('readonly');
                    inputSku.classList.remove('bg-purple-50/50', 'dark:bg-[#161124]');
                    inputSku.classList.add('bg-white', 'dark:bg-[#1f1a2e]');
                    if (badgeSkuAuto) badgeSkuAuto.textContent = 'Edición manual';
                    if (iconSkuLock) iconSkuLock.textContent = 'lock_open';
                    if (textSkuLock) textSkuLock.textContent = 'Auto';
                } else {
                    inputSku.setAttribute('readonly', 'readonly');
                    inputSku.classList.add('bg-purple-50/50', 'dark:bg-[#161124]');
                    inputSku.classList.remove('bg-white', 'dark:bg-[#1f1a2e]');
                    if (badgeSkuAuto) badgeSkuAuto.textContent = 'Autogenerado por sucursal';
                    if (iconSkuLock) iconSkuLock.textContent = 'lock';
                    if (textSkuLock) textSkuLock.textContent = 'Editar';
                    generarSkuAutomatico();
                }
            }

            btnToggleSku?.addEventListener('click', function () {
                skuManual = !skuManual;
                actualizarEstadoSkuUi();
                if (skuManual) inputSku?.focus();
            });

            function actualizarFicha() {
                if (!selectCat) return;
                const cat = obtenerCategoriaActual();

                panelLibro.classList.add('hidden');
                panelDisco.classList.add('hidden');
                panelColeccionable.classList.add('hidden');

                if (cat === 'DIS') {
                    panelDisco.classList.remove('hidden');
                    badgeFicha.textContent = 'Metadatos · Discos & Vinilos';
                    iconoFicha.textContent = 'album';
                } else if (cat === 'COL') {
                    panelColeccionable.classList.remove('hidden');
                    badgeFicha.textContent = 'Metadatos · Coleccionables';
                    iconoFicha.textContent = 'history_edu';
                } else {
                    panelLibro.classList.remove('hidden');
                    badgeFicha.textContent = 'Metadatos · Libros';
                    iconoFicha.textContent = 'auto_stories';
                }

                const ph = PLACEHOLDERS[cat] || PLACEHOLDERS.LIB;
                if (inputNombre) inputNombre.placeholder = ph.titulo;
                if (inputSku) inputSku.placeholder = ph.sku;
                if (inputDescripcion) inputDescripcion.placeholder = ph.descripcion;

                generarSkuAutomatico();
                actualizarEstadoBotonSubmit();
            }

            // Validación reactiva
            const erroresActivos = new Set();

            function marcarError(input, mensaje) {
                if (!input) return;
                const errEl = document.getElementById('err_' + input.id);
                if (mensaje) {
                    erroresActivos.add(input.id);
                    input.classList.remove('border-purple-200', 'dark:border-purple-800/60', 'border-emerald-500');
                    input.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
                    if (errEl) {
                        errEl.textContent = mensaje;
                        errEl.classList.remove('hidden');
                    }
                } else {
                    erroresActivos.delete(input.id);
                    input.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
                    if ((input.value || '').trim() !== '') {
                        input.classList.add('border-emerald-500');
                    } else {
                        input.classList.remove('border-emerald-500');
                        input.classList.add('border-purple-200', 'dark:border-purple-800/60');
                    }
                    if (errEl) {
                        errEl.textContent = '';
                        errEl.classList.add('hidden');
                    }
                }
                actualizarEstadoBotonSubmit();
            }

            function actualizarEstadoBotonSubmit() {
                if (btnSubmit) {
                    btnSubmit.disabled = erroresActivos.size > 0;
                }
            }

            function validarAnio(input) {
                if (!input) return true;
                const val = (input.value || '').trim();
                if (val === '') {
                    marcarError(input, '');
                    return true;
                }
                if (!/^\d+$/.test(val)) {
                    marcarError(input, 'Ingresa un año numérico entero válido.');
                    return false;
                }
                const num = parseInt(val, 10);
                if (num > ANIO_ACTUAL) {
                    marcarError(input, `El año no puede ser mayor al año actual (${ANIO_ACTUAL}).`);
                    return false;
                }
                if (num < 1450) {
                    marcarError(input, 'El año debe ser igual o mayor a 1450.');
                    return false;
                }
                marcarError(input, '');
                return true;
            }

            function validarCampo(input) {
                if (!input) return true;
                const id = input.id;
                const val = (input.value || '').trim();

                if (id === 'input_nombre') {
                    if (val.length < 3) {
                        marcarError(input, 'El título debe tener al menos 3 caracteres.');
                        return false;
                    }
                    marcarError(input, '');
                    return true;
                }

                if (id === 'input_sku') {
                    const upper = val.toUpperCase();
                    if (!/^[A-Z0-9-]{4,100}$/.test(upper)) {
                        marcarError(input, 'El SKU debe tener al menos 4 caracteres alfanuméricos o guiones.');
                        return false;
                    }
                    if (SKUS_EXISTENTES.has(upper)) {
                        marcarError(input, `El código SKU "${upper}" ya existe en el catálogo.`);
                        return false;
                    }
                    marcarError(input, '');
                    return true;
                }

                if (id === 'input_precio') {
                    const num = parseFloat(val);
                    if (val === '' || isNaN(num) || num <= 0) {
                        marcarError(input, 'El precio debe ser un número mayor a $0.00 MXN.');
                        return false;
                    }
                    marcarError(input, '');
                    return true;
                }

                if (id === 'input_stock') {
                    if (!/^\d+$/.test(val) || parseInt(val, 10) < 1 || parseInt(val, 10) > 10000) {
                        marcarError(input, 'El stock inicial debe ser un entero entre 1 y 10,000.');
                        return false;
                    }
                    marcarError(input, '');
                    return true;
                }

                if (id === 'input_anio_publicacion' || id === 'input_anio_lanzamiento' || id === 'input_anio_edicion') {
                    return validarAnio(input);
                }

                if (id === 'input_paginas') {
                    if (val !== '' && (!/^\d+$/.test(val) || parseInt(val, 10) < 1 || parseInt(val, 10) > 20000)) {
                        marcarError(input, 'Ingresa un número entero de páginas entre 1 y 20,000.');
                        return false;
                    }
                    marcarError(input, '');
                    return true;
                }

                if (id === 'input_isbn') {
                    if (val !== '' && !/^[0-9Xx-\s]{10,20}$/.test(val)) {
                        marcarError(input, 'El ISBN solo puede contener dígitos, guiones y la letra X (10 a 20 caracteres).');
                        return false;
                    }
                    marcarError(input, '');
                    return true;
                }

                return true;
            }

            // Enlazar eventos
            const camposValidables = [
                inputNombre, inputSku, inputPrecio, inputStock,
                inputAnioPub, inputAnioLanz, inputAnioEd, inputPaginas, inputIsbn
            ].filter(Boolean);

            camposValidables.forEach((el) => {
                el.addEventListener('input', () => {
                    validarCampo(el);
                    if (el === inputNombre || el === inputAnioPub || el === inputAnioLanz || el === inputAnioEd) {
                        generarSkuAutomatico();
                    }
                });
                el.addEventListener('blur', () => validarCampo(el));
            });

            [inputEditorial, inputSello, inputFabricante].filter(Boolean).forEach((el) => {
                el.addEventListener('input', generarSkuAutomatico);
            });

            selectCat?.addEventListener('change', actualizarFicha);
            selectSucursal?.addEventListener('change', generarSkuAutomatico);

            // Sincronización entre checkbox Pieza Única y Stock Inicial
            checkUnica?.addEventListener('change', function () {
                if (this.checked && inputStock) {
                    inputStock.value = '1';
                    inputStock.setAttribute('readonly', 'readonly');
                    validarCampo(inputStock);
                } else if (inputStock) {
                    inputStock.removeAttribute('readonly');
                }
            });

            inputStock?.addEventListener('input', function () {
                if (parseInt(this.value || '1', 10) > 1 && checkUnica) {
                    checkUnica.checked = false;
                    this.removeAttribute('readonly');
                }
            });

            // Validación al enviar el formulario
            form?.addEventListener('submit', function (e) {
                const cat = obtenerCategoriaActual();
                const camposAValidar = [inputNombre, inputSku, inputPrecio, inputStock];
                if (cat === 'LIB') camposAValidar.push(inputAnioPub, inputPaginas, inputIsbn);
                else if (cat === 'DIS') camposAValidar.push(inputAnioLanz);
                else if (cat === 'COL') camposAValidar.push(inputAnioEd);

                let primerInvalido = null;
                camposAValidar.filter(Boolean).forEach((el) => {
                    if (!validarCampo(el) && !primerInvalido) {
                        primerInvalido = el;
                    }
                });

                if (primerInvalido || erroresActivos.size > 0) {
                    e.preventDefault();
                    const target = primerInvalido || document.getElementById(Array.from(erroresActivos)[0]);
                    target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    target?.focus();
                }
            });

            // Previsualización de imagen
            document.getElementById('input_imagen')?.addEventListener('change', function (e) {
                const file = e.target.files[0];
                const imgPreview = document.getElementById('create_preview_img');
                const lbl = document.getElementById('create_preview_label');

                if (file) {
                    lbl.textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB) listo para publicar';
                    const reader = new FileReader();
                    reader.onload = function (evt) {
                        imgPreview.src = evt.target.result;
                        imgPreview.classList.remove('hidden');
                    };
                    reader.readAsDataURL(file);
                }
            });

            // Inicialización
            actualizarFicha();
            actualizarEstadoSkuUi();
        })();
    </script>
</x-layouts.admin>
