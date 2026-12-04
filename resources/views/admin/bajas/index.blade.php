<x-layouts.admin title="ARCHIVUM · Archivo de Bajas y Reactivaciones" active-route="admin-bajas">
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <span class="inline-flex items-center gap-1.5 text-[10px] font-label-code uppercase tracking-widest text-primary dark:text-purple-300 font-bold mb-1">
                    <span class="material-symbols-outlined text-[14px]">restore_from_trash</span>
                    <span>Papelera Lógica &middot; Historial Protegido</span>
                </span>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white tracking-tight">
                    Archivo de Bajas y Reactivaciones
                </h1>
                <p class="text-sm text-slate-600 dark:text-slate-400 mt-1">
                    Ningún producto ni empleado se elimina físicamente. Consulta, filtra y reactiva registros dados de baja.
                </p>
            </div>
        </div>

        @if (session('status'))
            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/60 text-emerald-800 dark:text-emerald-200 text-sm font-medium">
                {{ session('status') }}
            </div>
        @endif

        <div class="flex flex-wrap gap-2">
            @php
                $tabs = [
                    'todos' => ['label' => 'Todos', 'count' => $contadores['todos']],
                    'libros' => ['label' => 'Libros', 'count' => $contadores['libros']],
                    'discos' => ['label' => 'Discos / Vinilos', 'count' => $contadores['discos']],
                    'coleccionables' => ['label' => 'Coleccionables', 'count' => $contadores['coleccionables']],
                    'empleados' => ['label' => 'Empleados', 'count' => $contadores['empleados']],
                ];
            @endphp
            @foreach ($tabs as $key => $tab)
                <a href="{{ route('admin.bajas.index', array_filter(['categoria' => $key, 'buscar' => $buscar])) }}"
                   class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 border {{ $categoria === $key
                        ? 'bg-purple-600 text-white border-purple-600 shadow-sm'
                        : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-purple-200/70 dark:border-purple-500/30 hover:bg-purple-50 dark:hover:bg-slate-800' }}">
                    <span>{{ $tab['label'] }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] {{ $categoria === $key ? 'bg-white/20 text-white' : 'bg-purple-100 dark:bg-purple-500/20 text-purple-700 dark:text-purple-300' }}">
                        {{ $tab['count'] }}
                    </span>
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('admin.bajas.index') }}" class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-purple-200/70 dark:border-purple-500/20 flex flex-wrap items-center gap-3">
            <input type="hidden" name="categoria" value="{{ $categoria }}" />
            <input type="text"
                   name="buscar"
                   value="{{ $buscar }}"
                   placeholder="Buscar por título, SKU, nombre o correo..."
                   class="flex-1 min-w-[220px] px-3.5 py-2 rounded-xl border border-purple-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm text-slate-900 dark:text-white" />
            <button type="submit"
                    class="px-4 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold uppercase tracking-wider transition cursor-pointer">
                Buscar
            </button>
            @if ($buscar !== '')
                <a href="{{ route('admin.bajas.index', ['categoria' => $categoria]) }}"
                   class="px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800">
                    Limpiar
                </a>
            @endif
        </form>

        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-purple-200/70 dark:border-purple-500/20 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-purple-100 dark:border-slate-800 bg-purple-50/60 dark:bg-slate-800/60 text-[11px] font-bold uppercase tracking-wider text-purple-900 dark:text-purple-300">
                            <th class="py-3 px-4">Tipo / Categoría</th>
                            <th class="py-3 px-4">Identificador</th>
                            <th class="py-3 px-4">Nombre / Ficha Técnica</th>
                            <th class="py-3 px-4">Detalle / Rol o Sucursal</th>
                            <th class="py-3 px-4">Fecha de Baja</th>
                            <th class="py-3 px-4 text-right">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-purple-100/70 dark:divide-slate-800 text-sm">
                        @forelse ($items as $item)
                            <tr class="hover:bg-purple-50/40 dark:hover:bg-slate-800/40 transition">
                                <td class="py-3 px-4">
                                    <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800 dark:bg-purple-500/20 dark:text-purple-300">
                                        {{ $item['badge'] }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 font-mono text-xs text-slate-600 dark:text-slate-300">
                                    {{ $item['identificador'] }}
                                </td>
                                <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">
                                    {{ $item['nombre'] }}
                                </td>
                                <td class="py-3 px-4 text-slate-600 dark:text-slate-400">
                                    {{ $item['detalle'] }}
                                </td>
                                <td class="py-3 px-4 text-xs text-slate-500 dark:text-slate-400">
                                    {{ $item['fecha_baja'] ? $item['fecha_baja']->format('d/m/Y H:i') : '—' }}
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <form method="POST"
                                          action="{{ route('admin.bajas.reactivar', ['tipo' => $item['tipo'], 'id' => $item['id'], 'categoria' => $categoria, 'buscar' => $buscar]) }}"
                                          data-confirm="¿Desea reactivar «{{ addslashes($item['nombre']) }}» en el sistema?"
                                          data-confirm-title="Reactivar registro"
                                          data-confirm-type="primary"
                                          data-confirm-ok="Reactivar">
                                        @csrf
                                        <button type="submit"
                                                class="px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/30 dark:hover:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800/60 text-xs font-bold uppercase tracking-wider transition inline-flex items-center gap-1.5 cursor-pointer">
                                            <span class="material-symbols-outlined text-[15px]">restore_from_trash</span>
                                            <span>Reactivar</span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-10 text-center text-slate-500 dark:text-slate-400">
                                    No hay registros dados de baja con los filtros actuales.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-layouts.admin>
