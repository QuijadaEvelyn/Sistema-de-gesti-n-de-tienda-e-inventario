<x-layouts.admin title="ARCHIVUM · Catálogo de Usuarios y Personal" active-route="baja-empleado">
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-on-surface font-quicksand">Catálogo de Usuarios &amp; Plantilla de Personal</h1>
                <p class="text-xs text-on-surface-variant font-label-code uppercase tracking-wider mt-1">
                    Total: {{ $totalUsuarios ?? $empleados->total() }} cuentas &middot; Activas: {{ $totalActivos ?? 0 }} &middot; Inactivas: {{ $totalInactivos ?? 0 }}
                </p>
            </div>
            <a href="{{ route('admin.empleados.alta') }}" class="btn-glass-purple px-4 py-2.5 rounded-xl text-white text-xs font-label-md font-bold uppercase tracking-wider flex items-center gap-1.5 self-start sm:self-auto">
                <span class="material-symbols-outlined text-[16px]">person_add</span>
                <span>Alta de Empleado</span>
            </a>
        </div>

        {{-- Barra de Búsqueda y Filtros por Rol y Estado --}}
        <form method="GET" action="{{ url()->current() }}" class="bg-surface-container-lowest dark:bg-[#1a1329] p-4 rounded-2xl border border-purple-200/70 dark:border-purple-800/40 flex flex-wrap items-center gap-3 shadow-2xs">
            <div class="flex-1 min-w-[220px] relative">
                <span class="material-symbols-outlined absolute left-3 top-2.5 text-[18px] text-outline">search</span>
                <input
                    type="search"
                    name="buscar"
                    value="{{ request('buscar') }}"
                    placeholder="Buscar usuario por nombre o correo electrónico..."
                    class="w-full pl-9 pr-3.5 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface focus:outline-none focus:border-primary"
                />
            </div>

            <select name="rol" onchange="this.form.submit()" class="px-3.5 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface">
                <option value="">Todos los Roles</option>
                @foreach (($rolesDisponibles ?? []) as $rolDisp)
                    <option value="{{ $rolDisp }}" @selected(request('rol') === $rolDisp)>{{ ucfirst($rolDisp) }}</option>
                @endforeach
            </select>

            <select name="estado" onchange="this.form.submit()" class="px-3.5 py-2 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e] text-on-surface">
                <option value="todos" @selected(($estadoFiltro ?? 'todos') === 'todos')>Todos los Estados</option>
                <option value="activos" @selected(($estadoFiltro ?? '') === 'activos')>Activos</option>
                <option value="inactivos" @selected(($estadoFiltro ?? '') === 'inactivos')>Inactivos / Baja</option>
            </select>

            <button type="submit" class="btn-glass-purple px-4 py-2 rounded-xl text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                Filtrar
            </button>

            @if (request()->filled('buscar') || request()->filled('rol') || (request()->filled('estado') && request('estado') !== 'todos') || request()->filled('activo'))
                <a href="{{ url()->current() }}" class="btn-glass-surface px-3.5 py-2 rounded-xl text-xs text-outline hover:text-primary transition">
                    Limpiar
                </a>
            @endif
        </form>

        <div class="bg-surface-container-lowest dark:bg-[#1a1329] rounded-2xl border border-purple-200/70 dark:border-purple-800/40 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-surface-container-low dark:bg-[#201930] border-b border-purple-200/60 dark:border-white/10 text-xs uppercase font-label-code text-secondary">
                        <tr>
                            <th class="py-3 px-4">Nombre</th>
                            <th class="py-3 px-4">Correo</th>
                            <th class="py-3 px-4">Rol</th>
                            <th class="py-3 px-4">Estado</th>
                            <th class="py-3 px-4 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-purple-100 dark:divide-white/5">
                        @forelse ($empleados as $emp)
                            @php
                                $rolesNombres = $emp->roles->pluck('nombre')->all();
                                $esPersonalInterno = count(array_intersect($rolesNombres, $rolesEmpleados ?? ['administrador', 'ventas', 'almacen', 'compras'])) > 0;
                            @endphp
                            <tr class="hover:bg-purple-50/40 dark:hover:bg-purple-950/20 transition">
                                <td class="py-3 px-4 font-bold text-on-surface">{{ $emp->nombre }}</td>
                                <td class="py-3 px-4 font-label-code text-xs">{{ $emp->email }}</td>
                                <td class="py-3 px-4 uppercase font-label-code text-xs text-primary font-bold">{{ $emp->roles->pluck('nombre')->implode(', ') ?: 'usuario' }}</td>
                                <td class="py-3 px-4">
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-label-code font-bold {{ $emp->activo ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300' }}">
                                        {{ $emp->activo ? 'Activo' : 'Inactivo' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right space-x-2">
                                    @if ($esPersonalInterno)
                                        <a href="{{ route('admin.empleados.edit', $emp) }}" class="text-xs text-primary font-semibold hover:underline">Editar</a>
                                    @endif
                                    @if ((int) $emp->id !== (int) auth()->id())
                                        <form method="POST"
                                              action="{{ route('admin.empleados.destroy', $emp) }}"
                                              class="inline"
                                              data-confirm="{{ $emp->activo ? '¿Confirma que desea DESACTIVAR a «' . addslashes($emp->nombre) . '»? Se conservará intacto su historial.' : '¿Confirma que desea REACTIVAR a «' . addslashes($emp->nombre) . '»?' }}"
                                              data-confirm-title="{{ $emp->activo ? 'Desactivar empleado' : 'Reactivar empleado' }}"
                                              data-confirm-type="{{ $emp->activo ? 'danger' : 'primary' }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2.5 py-1 rounded-lg border text-xs font-label-code font-bold cursor-pointer {{ $emp->activo ? 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100 dark:bg-rose-950/30 dark:text-rose-300 dark:border-rose-800/60' : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800/60' }}">
                                                {{ $emp->activo ? 'Desactivar' : 'Activar' }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-[11px] font-label-code text-outline">Sesión actual</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-outline text-sm">
                                    No se encontraron usuarios registrados con los criterios de búsqueda o filtro seleccionados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($empleados->hasPages())
                <div class="p-4 border-t border-purple-100 dark:border-purple-900/40">
                    {{ $empleados->links() }}
                </div>
            @endif
        </div>
    </div>
</x-layouts.admin>

