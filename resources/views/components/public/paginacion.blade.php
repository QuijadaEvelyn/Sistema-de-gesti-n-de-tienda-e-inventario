@props(['paginator'])

@if ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $paginator->hasPages())
    <nav aria-label="Paginación del catálogo" class="mt-2 mb-12 flex flex-col sm:flex-row items-center justify-between gap-4 px-5 py-4 rounded-2xl bg-white dark:bg-[#1a1228] border border-purple-200/80 dark:border-purple-500/30 shadow-xs">
        <p class="text-xs font-label-code text-slate-600 dark:text-purple-200/80">
            Mostrando
            <span class="font-bold text-purple-800 dark:text-purple-300">{{ $paginator->firstItem() }}</span>
            –
            <span class="font-bold text-purple-800 dark:text-purple-300">{{ $paginator->lastItem() }}</span>
            de
            <span class="font-bold text-purple-800 dark:text-purple-300">{{ $paginator->total() }}</span>
            piezas
        </p>

        <div class="flex flex-wrap items-center justify-center gap-1.5">
            @if ($paginator->onFirstPage())
                <span class="px-3 py-1.5 rounded-xl text-xs font-bold border border-purple-100 dark:border-white/10 text-slate-400 dark:text-slate-600 bg-purple-50/40 dark:bg-white/5 cursor-not-allowed inline-flex items-center gap-1">
                    <span class="material-symbols-outlined text-[15px]">chevron_left</span>
                    <span>Anterior</span>
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}"
                   rel="prev"
                   class="px-3 py-1.5 rounded-xl text-xs font-bold border border-purple-200 dark:border-purple-500/40 text-purple-800 dark:text-purple-200 bg-white dark:bg-white/10 hover:bg-purple-50 dark:hover:bg-purple-500/20 transition inline-flex items-center gap-1">
                    <span class="material-symbols-outlined text-[15px]">chevron_left</span>
                    <span>Anterior</span>
                </a>
            @endif

            @foreach ($paginator->getUrlRange(1, $paginator->lastPage()) as $page => $url)
                @if ($page === $paginator->currentPage())
                    <span aria-current="page"
                          class="min-w-[34px] h-[34px] px-2.5 rounded-xl text-xs font-extrabold bg-purple-600 text-white shadow-sm inline-flex items-center justify-center">
                        {{ $page }}
                    </span>
                @else
                    <a href="{{ $url }}"
                       class="min-w-[34px] h-[34px] px-2.5 rounded-xl text-xs font-bold border border-purple-200 dark:border-purple-500/30 text-slate-700 dark:text-purple-200 bg-white dark:bg-white/5 hover:bg-purple-50 dark:hover:bg-purple-500/20 hover:border-purple-400 transition inline-flex items-center justify-center">
                        {{ $page }}
                    </a>
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}"
                   rel="next"
                   class="px-3 py-1.5 rounded-xl text-xs font-bold border border-purple-200 dark:border-purple-500/40 text-purple-800 dark:text-purple-200 bg-white dark:bg-white/10 hover:bg-purple-50 dark:hover:bg-purple-500/20 transition inline-flex items-center gap-1">
                    <span>Siguiente</span>
                    <span class="material-symbols-outlined text-[15px]">chevron_right</span>
                </a>
            @else
                <span class="px-3 py-1.5 rounded-xl text-xs font-bold border border-purple-100 dark:border-white/10 text-slate-400 dark:text-slate-600 bg-purple-50/40 dark:bg-white/5 cursor-not-allowed inline-flex items-center gap-1">
                    <span>Siguiente</span>
                    <span class="material-symbols-outlined text-[15px]">chevron_right</span>
                </span>
            @endif
        </div>
    </nav>
@endif
