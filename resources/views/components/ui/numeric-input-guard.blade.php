<script>
(function () {
    if (window.__archivumNumericGuardInitialized) return;
    window.__archivumNumericGuardInitialized = true;

    const ALLOWED_INPUT_TYPES = ['text', 'tel', 'number'];

    const INT_NAME_PATTERNS = [
        'telefono', 'tel', 'celular', 'codigo_postal', 'cp', 'cvv',
        'cantidad', 'stock', 'paginas', 'anio', 'year', 'minimo', 'maximo'
    ];
    const DEC_NAME_PATTERNS = [
        'precio', 'monto', 'costo', 'subtotal', 'total', 'descuento', 'tarifa'
    ];

    function detectarModoNumerico(input) {
        if (!(input instanceof HTMLInputElement)) return null;
        if (input.disabled || input.readOnly) return null;
        if (input.dataset.numericGuard === 'off') return null;

        const type = (input.getAttribute('type') || input.type || 'text').toLowerCase();

        // Excluir estrictamente checkbox, radio, hidden, file, search, email, password, button, submit, etc.
        if (!ALLOWED_INPUT_TYPES.includes(type)) return null;

        if (input.dataset.onlyNumbers === 'decimal') return 'decimal';
        if (input.dataset.onlyNumbers === 'integer' || input.hasAttribute('data-only-numbers')) return 'integer';

        if (type === 'tel') {
            return 'integer';
        }

        const step = (input.getAttribute('step') || '').toLowerCase();
        if (type === 'number') {
            return (step === 'any' || step.includes('.')) ? 'decimal' : 'integer';
        }

        // Para input[type="text"], activar solo si está marcado explícitamente con inputmode numérico
        // o coincide de forma exacta/específica con campos numéricos (sin afectar textos libres ni checkboxes)
        const inputMode = (input.getAttribute('inputmode') || '').toLowerCase();
        if (inputMode === 'decimal') return 'decimal';
        if (inputMode === 'numeric') return 'integer';

        const name = (input.name || input.id || '').toLowerCase();
        if (INT_NAME_PATTERNS.some((p) => name === p || name.endsWith('_' + p) || name.startsWith(p + '_'))) {
            return 'integer';
        }
        if (DEC_NAME_PATTERNS.some((p) => name === p || name.endsWith('_' + p) || name.startsWith(p + '_'))) {
            return 'decimal';
        }

        return null;
    }

    function resaltarAviso(input, hintEl) {
        if (!hintEl) return;
        hintEl.classList.remove('text-slate-500', 'dark:text-purple-200/60');
        hintEl.classList.add('text-rose-600', 'dark:text-rose-400', 'font-semibold');
        input.classList.add('border-rose-500', 'ring-1', 'ring-rose-500/40');

        clearTimeout(hintEl._archivumResetTimer);
        hintEl._archivumResetTimer = setTimeout(() => {
            hintEl.classList.remove('text-rose-600', 'dark:text-rose-400', 'font-semibold');
            hintEl.classList.add('text-slate-500', 'dark:text-purple-200/60');
            input.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500/40');
        }, 1800);
    }

    function aplicarGuard(input) {
        if (input.dataset.archivumNumInit === '1') return;
        const modo = detectarModoNumerico(input);
        if (!modo) return;

        input.dataset.archivumNumInit = '1';

        if (modo === 'integer') {
            input.setAttribute('inputmode', 'numeric');
            if (!input.getAttribute('pattern')) {
                input.setAttribute('pattern', '[0-9]*');
            }
        } else {
            input.setAttribute('inputmode', 'decimal');
        }

        // Crear leyenda informativa permanente si no existe una ya
        let hintEl = null;
        const container = input.parentElement;
        if (container) {
            const existing = container.querySelector('.archivum-numeric-hint')
                || (container.parentElement && container.parentElement.querySelector('.archivum-numeric-hint'));
            if (existing) {
                hintEl = existing;
            } else {
                hintEl = document.createElement('p');
                hintEl.className = 'archivum-numeric-hint text-[11px] text-slate-500 dark:text-purple-200/60 mt-1 transition-colors duration-200';
                hintEl.textContent = modo === 'decimal'
                    ? 'Solo se permiten números y punto decimal (no ingreses letras).'
                    : 'Solo se permiten números (no ingreses letras ni símbolos).';

                // Si el input está envuelto en un contenedor relative (ej. icono $), insertar después del wrapper
                if (container.classList.contains('relative') && container.parentElement) {
                    container.insertAdjacentElement('afterend', hintEl);
                } else {
                    input.insertAdjacentElement('afterend', hintEl);
                }
            }
        }

        // Bloquear teclas no numéricas en keydown
        input.addEventListener('keydown', function (e) {
            if (e.ctrlKey || e.metaKey || e.altKey) return;
            const permitidas = [
                'Backspace', 'Delete', 'Tab', 'Escape', 'Enter',
                'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'
            ];
            if (permitidas.includes(e.key)) return;

            if (modo === 'decimal' && e.key === '.' && !String(input.value || '').includes('.')) {
                return;
            }

            if (!/^[0-9]$/.test(e.key)) {
                e.preventDefault();
                resaltarAviso(input, hintEl);
            }
        });

        // Limpiar en input / paste (por si se pega texto con letras o símbolos)
        input.addEventListener('input', function () {
            const original = String(input.value || '');
            let limpio = original;
            if (modo === 'decimal') {
                limpio = original.replace(/[^0-9.]/g, '');
                const partes = limpio.split('.');
                if (partes.length > 2) {
                    limpio = partes[0] + '.' + partes.slice(1).join('');
                }
            } else {
                limpio = original.replace(/[^0-9]/g, '');
            }

            if (limpio !== original) {
                input.value = limpio;
                resaltarAviso(input, hintEl);
            }
        });

        input.addEventListener('paste', function (e) {
            const pasted = (e.clipboardData || window.clipboardData)?.getData('text') || '';
            const invalido = modo === 'decimal' ? /[^0-9.]/.test(pasted) : /[^0-9]/.test(pasted);
            if (invalido) {
                resaltarAviso(input, hintEl);
            }
        });
    }

    function escanearInputs(root) {
        (root || document).querySelectorAll('input[type="text"], input[type="tel"], input[type="number"], input:not([type])').forEach(aplicarGuard);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => escanearInputs(document));
    } else {
        escanearInputs(document);
    }
})();
</script>
