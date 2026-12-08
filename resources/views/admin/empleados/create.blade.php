<x-layouts.admin title="ARCHIVUM · Alta de Empleado" active-route="alta-empleado">
    <div class="max-w-2xl space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-on-surface font-quicksand">Alta de Nuevo Empleado</h1>
                @if (! empty($sucursalFija))
                    <p class="text-xs text-purple-700 dark:text-purple-300 font-label-code uppercase mt-0.5">
                        Sede asignada: {{ $sucursalFija->nombre }}
                    </p>
                @endif
            </div>
            <a href="{{ route('admin.empleados.index') }}" class="text-xs font-label-md text-primary hover:underline">&larr; Ver Plantilla</a>
        </div>

        @if ($errors->any())
            <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-200 text-xs space-y-1">
                <p class="font-bold uppercase tracking-wider">Revisa los siguientes campos:</p>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.empleados.store') }}" class="bg-surface-container-lowest dark:bg-[#1a1329] p-6 rounded-2xl border border-purple-200/70 dark:border-purple-800/40 space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-label-code uppercase mb-1">Nombre Completo</label>
                <input type="text" name="nombre" value="{{ old('nombre') }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 bg-white dark:bg-[#1f1a2e] text-sm" />
            </div>
            <div>
                <label class="block text-xs font-label-code uppercase mb-1">Correo Institucional</label>
                <input type="email" name="email" value="{{ old('email') }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 bg-white dark:bg-[#1f1a2e] text-sm" />
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-label-code uppercase mb-1">Contraseña Inicial (Mín. 8)</label>
                    <input type="password" name="password" minlength="8" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 bg-white dark:bg-[#1f1a2e] text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-label-code uppercase mb-1">Rol Operativo</label>
                    <select name="rol" required class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e]">
                        @foreach ($rolesPermitidos ?? \App\Http\Controllers\Admin\EmpleadoController::ROLES_OPERATIVOS_GERENTE as $rolNombre)
                            <option value="{{ $rolNombre }}" @selected(old('rol') === $rolNombre)>{{ ucfirst($rolNombre) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-label-code uppercase mb-1">Sucursal Asignada</label>
                @if (auth()->user()?->esAdmin())
                    <select name="sucursal_id" class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 text-sm bg-white dark:bg-[#1f1a2e]">
                        <option value="">Global (Sin sede fija)</option>
                        @foreach ($sucursales ?? collect() as $suc)
                            <option value="{{ $suc->id }}" @selected((string) old('sucursal_id') === (string) $suc->id)>{{ $suc->nombre }}</option>
                        @endforeach
                    </select>
                @else
                    <input type="hidden" name="sucursal_id" value="{{ $sucursalFija?->id ?? auth()->user()?->sucursal_id }}" />
                    <div class="w-full px-3.5 py-2.5 rounded-xl border border-purple-200 dark:border-purple-800/60 bg-purple-50/70 dark:bg-[#161124] text-purple-900 dark:text-purple-200 text-sm font-semibold flex items-center gap-2">
                        <span class="material-symbols-outlined text-[16px] text-primary">lock</span>
                        <span>{{ $sucursalFija?->nombre ?? auth()->user()?->sucursal?->nombre ?? 'Sucursal asignada' }}</span>
                    </div>
                @endif
            </div>

            <input type="hidden" name="activo" value="1" />
            <button type="submit" class="px-6 py-3 rounded-xl bg-primary-container hover:bg-primary text-white text-xs font-bold uppercase tracking-wider cursor-pointer transition">Registrar Empleado</button>
        </form>
    </div>
</x-layouts.admin>
