<x-layouts.admin title="ARCHIVUM · Sucursales y Sedes" active-route="sucursales">
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-on-surface font-quicksand">Sucursales &amp; Sedes Operativas</h1>
                <p class="text-xs text-on-surface-variant font-label-code uppercase tracking-wider mt-1">
                    Total: {{ $totalSucursales ?? $sucursales->total() }} sedes &middot; Activas: {{ $totalActivas ?? 0 }} &middot; Inactivas: {{ $totalInactivas ?? 0 }}
                </p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.sucursales.store') }}" class="bg-surface-container-lowest dark:bg-[#1a1329] p-6 rounded-2xl border border-purple-200/70 dark:border-purple-800/40 grid grid-cols-1 md:grid-cols-4 gap-4 items-end shadow-2xs">
            @csrf
            <div>
                <label class="block text-xs font-label-code uppercase mb-1">Nombre de Sucursal</label>
                <input type="text" name="nombre" required placeholder="Ej. Sucursal Roma Norte" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 bg-white dark:bg-[#1f1a2e] text-sm" />
            </div>
            <div class="md:col-span-2">
                <label class="block text-xs font-label-code uppercase mb-1">Dirección</label>
                <input type="text" name="direccion" placeholder="Calle, número y colonia" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 bg-white dark:bg-[#1f1a2e] text-sm" />
            </div>
            <div>
                <label class="block text-xs font-label-code uppercase mb-1">Teléfono</label>
                <input type="text" name="telefono" placeholder="5512345678" class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 bg-white dark:bg-[#1f1a2e] text-sm" />
            </div>
            <div class="md:col-span-4 flex justify-end">
                <button type="submit" class="btn-glass-purple px-5 py-2.5 rounded-xl text-white text-xs font-bold uppercase tracking-wider cursor-pointer">Registrar Sucursal</button>
            </div>
        </form>

        {{-- Buscador y Filtros por Estado --}}
        <form method="GET" action="{{ route('admin.sucursales') }}" class="bg-surface-container-lowest dark:bg-[#1a1329] p-4 rounded-2xl border border-purple-200/70 dark:border-purple-800/40 flex flex-wrap items-center gap-3 shadow-2xs">
            <div class="flex-1 min-w-[220px] relative">
                <span class="material-symbols-outlined absolute left-3 top-2.5 text-[18px] text-outline">search</span>
                <input
                    type="search"
                    name="buscar"
                    value="{{ request('buscar') }}"
                    placeholder="Buscar sucursal por nombre, dirección o teléfono..."
                    class="w-full pl-9 pr-3.5 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface focus:outline-none focus:border-primary"
                />
            </div>

            <select name="estado" onchange="this.form.submit()" class="px-3.5 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface">
                <option value="todas" @selected(($estadoFiltro ?? 'todas') === 'todas')>Todas las Sucursales</option>
                <option value="activas" @selected(($estadoFiltro ?? '') === 'activas')>Solo Activas</option>
                <option value="inactivas" @selected(($estadoFiltro ?? '') === 'inactivas')>Solo Inactivas</option>
            </select>

            <button type="submit" class="btn-glass-purple px-4 py-2 rounded-xl text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                Filtrar
            </button>

            @if (request()->filled('buscar') || (request()->filled('estado') && request('estado') !== 'todas'))
                <a href="{{ route('admin.sucursales') }}" class="btn-glass-surface px-3.5 py-2 rounded-xl text-xs text-outline hover:text-primary transition">
                    Limpiar
                </a>
            @endif
        </form>

        <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-surface-container-low dark:bg-[#201930] border-b border-purple-200/60 dark:border-white/10 text-xs uppercase font-label-code text-secondary">
                        <tr>
                            <th class="py-3 px-4">Sucursal</th>
                            <th class="py-3 px-4">Dirección &amp; Teléfono</th>
                            <th class="py-3 px-4 text-right">Unidades Disponibles</th>
                            <th class="py-3 px-4 text-center">Estado</th>
                            <th class="py-3 px-4 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-purple-100 dark:divide-white/5">
                        @forelse ($sucursales as $suc)
                            <tr class="hover:bg-purple-50/40 dark:hover:bg-purple-950/20 transition">
                                <td class="py-3 px-4 font-bold text-on-surface">{{ $suc->nombre }}</td>
                                <td class="py-3 px-4 text-xs text-on-surface-variant">
                                    <div>{{ $suc->direccion ?? 'Sin dirección registrada' }}</div>
                                    @if ($suc->telefono)
                                        <div class="font-label-code text-[11px] text-outline mt-0.5">Tel: {{ $suc->telefono }}</div>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-right font-tabular-data font-bold">{{ (int) $suc->unidades_totales }}</td>
                                <td class="py-3 px-4 text-center">
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-label-code font-bold {{ $suc->activa ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300' }}">
                                        {{ $suc->activa ? 'Activa' : 'Inactiva' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <form method="POST" action="{{ route('admin.sucursales.toggle', $suc) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="px-3 py-1.5 rounded-xl border text-xs font-label-code font-bold transition cursor-pointer {{ $suc->activa ? 'bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-200 dark:bg-rose-950/30 dark:text-rose-300 dark:border-rose-800/60' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800/60' }}">
                                            {{ $suc->activa ? 'Desactivar' : 'Activar' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-outline text-sm">
                                    No se encontraron sucursales registradas con los criterios de búsqueda o filtro seleccionados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($sucursales->hasPages())
                <div class="p-4 border-t border-purple-100 dark:border-purple-900/40">
                    {{ $sucursales->links() }}
                </div>
            @endif
        </div>
    </div>
</x-layouts.admin>

