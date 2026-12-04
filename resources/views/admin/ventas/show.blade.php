<x-layouts.admin title="ARCHIVUM · Detalle de Pedido" active-route="ventas">
    <div class="space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-on-surface font-quicksand">Pedido {{ $pedido->folio }}</h1>
                <p class="text-xs text-on-surface-variant font-label-code uppercase">Estatus actual: {{ $pedido->estatus }} &middot; Total: ${{ number_format((float) $pedido->total, 2) }}</p>
            </div>
            <a href="{{ route('ventas.pedidos') }}" class="px-4 py-2 rounded-xl border border-purple-200 bg-white text-xs font-label-md text-primary">&larr; Volver a Pedidos</a>
        </div>

        @if (! empty($transicionesDisponibles))
            <div class="bg-surface-container-lowest dark:bg-[#171024] p-4 rounded-2xl border border-purple-200/70 dark:border-purple-800/60 flex flex-wrap items-center gap-3">
                <span class="text-xs font-label-code uppercase text-outline">Cambiar estatus:</span>
                @foreach ($transicionesDisponibles as $nuevoEstatus)
                    @if ($nuevoEstatus !== 'cancelado')
                        <form method="POST" action="{{ route('ventas.pedidos.estatus', $pedido) }}" class="inline">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="estatus" value="{{ $nuevoEstatus }}" />
                            <button type="submit" class="px-4 py-2 rounded-xl bg-primary-container hover:bg-primary text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                                Marcar como {{ $nuevoEstatus }}
                            </button>
                        </form>
                    @endif
                @endforeach
            </div>
        @endif

        @if ($pedido->puedeCancelarse())
            <div class="bg-surface-container-lowest dark:bg-[#171024] p-5 rounded-2xl border border-rose-200/80 dark:border-rose-800/60 space-y-3">
                <div>
                    <h2 class="text-sm font-bold text-rose-700 dark:text-rose-300 font-quicksand">Cancelar Pedido y Reintegrar Inventario</h2>
                    <p class="text-xs text-on-surface-variant dark:text-purple-200/80 mt-0.5">
                        Esta acción cambiará el estatus a cancelado, reintegrará las existencias a la sucursal y liberará piezas únicas o reservas activas.
                    </p>
                </div>
                <form method="POST"
                      action="{{ route('pedidos.cancelar', $pedido) }}"
                      data-confirm="¿Confirmas cancelar el pedido {{ $pedido->folio }}?" data-confirm-title="Confirmar acción"
                      class="flex flex-col sm:flex-row sm:items-end gap-3">
                    @csrf
                    @method('PATCH')
                    <div class="flex-1">
                        <label for="motivo-cancelacion-show" class="block text-[11px] font-label-code uppercase text-outline mb-1">Motivo de cancelación (opcional)</label>
                        <input id="motivo-cancelacion-show"
                               type="text"
                               name="motivo"
                               maxlength="500"
                               placeholder="Ej. Solicitud del cliente, falta de validación de pago..."
                               class="w-full px-3 py-2 rounded-xl border border-purple-200 dark:border-purple-800 bg-white dark:bg-[#1b132a] text-xs text-on-surface dark:text-purple-100 focus:outline-none focus:ring-2 focus:ring-rose-500/30" />
                    </div>
                    <button type="submit"
                            class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold uppercase tracking-wider transition cursor-pointer shrink-0">
                        Cancelar pedido
                    </button>
                </form>
            </div>
        @endif
    </div>
</x-layouts.admin>

