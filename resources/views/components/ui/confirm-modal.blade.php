<div id="archivum-confirm-modal"
     style="display: none; position: fixed; inset: 0; z-index: 9999; align-items: center; justify-content: center; padding: 1rem; background: rgba(2, 6, 23, 0.6); backdrop-filter: blur(4px);"
     role="dialog"
     aria-modal="true"
     aria-labelledby="archivum-confirm-title">
    <div id="archivum-confirm-card"
         style="opacity: 0; transform: scale(0.95); transition: opacity 0.15s ease, transform 0.15s ease;"
         class="w-full max-w-md rounded-2xl bg-white dark:bg-slate-900 border border-purple-200/80 dark:border-purple-500/30 shadow-2xl p-6">
        <div class="flex items-start gap-4">
            <div id="archivum-confirm-icon-wrap"
                 class="shrink-0 w-11 h-11 rounded-xl flex items-center justify-center bg-rose-100 text-rose-600 dark:bg-rose-500/20 dark:text-rose-400">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                </svg>
            </div>
            <div class="flex-1 min-w-0">
                <h3 id="archivum-confirm-title" class="text-base font-bold text-slate-900 dark:text-white">
                    Confirmar acción
                </h3>
                <p id="archivum-confirm-message" class="mt-1.5 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                    ¿Estás seguro de continuar?
                </p>
            </div>
        </div>

        <div class="mt-6 flex items-center justify-end gap-3">
            <button type="button"
                    id="archivum-confirm-cancel"
                    class="px-4 py-2 rounded-xl text-sm font-medium border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 transition cursor-pointer">
                Cancelar
            </button>
            <button type="button"
                    id="archivum-confirm-ok"
                    class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-rose-600 hover:bg-rose-700 dark:bg-rose-600 dark:hover:bg-rose-500 shadow-sm transition cursor-pointer">
                Confirmar
            </button>
        </div>
    </div>
</div>

<script>
(function () {
    if (window.__archivumConfirmInitialized) return;
    window.__archivumConfirmInitialized = true;

    const modal = document.getElementById('archivum-confirm-modal');
    const card = document.getElementById('archivum-confirm-card');
    const titleEl = document.getElementById('archivum-confirm-title');
    const msgEl = document.getElementById('archivum-confirm-message');
    const iconWrap = document.getElementById('archivum-confirm-icon-wrap');
    const btnCancel = document.getElementById('archivum-confirm-cancel');
    const btnOk = document.getElementById('archivum-confirm-ok');

    let resolver = null;

    function closeModal(result) {
        if (!modal || !card) return;
        card.style.opacity = '0';
        card.style.transform = 'scale(0.95)';
        setTimeout(() => {
            modal.style.display = 'none';
            if (resolver) {
                const fn = resolver;
                resolver = null;
                fn(result);
            }
        }, 150);
    }

    window.archivumConfirm = function ({
        title = 'Confirmar acción',
        message = '¿Estás seguro de continuar?',
        confirmText = 'Confirmar',
        type = 'danger'
    } = {}) {
        return new Promise((resolve) => {
            resolver = resolve;
            titleEl.textContent = title;
            msgEl.textContent = message;
            btnOk.textContent = confirmText;

            if (type === 'primary') {
                iconWrap.className = 'shrink-0 w-11 h-11 rounded-xl flex items-center justify-center bg-purple-100 text-purple-600 dark:bg-purple-500/20 dark:text-purple-400';
                btnOk.className = 'px-4 py-2 rounded-xl text-sm font-semibold text-white bg-purple-600 hover:bg-purple-700 dark:bg-purple-600 dark:hover:bg-purple-500 shadow-sm transition cursor-pointer';
            } else {
                iconWrap.className = 'shrink-0 w-11 h-11 rounded-xl flex items-center justify-center bg-rose-100 text-rose-600 dark:bg-rose-500/20 dark:text-rose-400';
                btnOk.className = 'px-4 py-2 rounded-xl text-sm font-semibold text-white bg-rose-600 hover:bg-rose-700 dark:bg-rose-600 dark:hover:bg-rose-500 shadow-sm transition cursor-pointer';
            }

            modal.style.display = 'flex';
            requestAnimationFrame(() => {
                card.style.opacity = '1';
                card.style.transform = 'scale(1)';
                btnOk.focus();
            });
        });
    };

    btnCancel?.addEventListener('click', () => closeModal(false));
    btnOk?.addEventListener('click', () => closeModal(true));
    modal?.addEventListener('click', (e) => {
        if (e.target === modal) closeModal(false);
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal && modal.style.display !== 'none') {
            closeModal(false);
        }
    });

    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        const message = form.getAttribute('data-confirm');
        if (!message || form.dataset.confirmed === '1') return;

        e.preventDefault();
        const ok = await window.archivumConfirm({
            title: form.getAttribute('data-confirm-title') || 'Confirmar acción',
            message: message,
            confirmText: form.getAttribute('data-confirm-ok') || 'Confirmar',
            type: form.getAttribute('data-confirm-type') || 'danger',
        });

        if (ok) {
            form.dataset.confirmed = '1';
            form.submit();
        }
    });

    document.addEventListener('click', async (e) => {
        const trigger = e.target.closest('[data-confirm]:not(form)');
        if (!trigger) return;
        if (trigger.dataset.confirmed === '1') {
            delete trigger.dataset.confirmed;
            return;
        }

        e.preventDefault();
        const ok = await window.archivumConfirm({
            title: trigger.getAttribute('data-confirm-title') || 'Confirmar acción',
            message: trigger.getAttribute('data-confirm'),
            confirmText: trigger.getAttribute('data-confirm-ok') || 'Confirmar',
            type: trigger.getAttribute('data-confirm-type') || 'danger',
        });

        if (ok) {
            trigger.dataset.confirmed = '1';
            if (trigger.tagName === 'A' && trigger.href) {
                window.location.href = trigger.href;
            } else {
                trigger.click();
            }
        }
    });
})();
</script>
