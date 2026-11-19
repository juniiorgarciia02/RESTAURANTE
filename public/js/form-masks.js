/*
 * Formato de campos mientras se escribe (todas las pantallas):
 *   data-mask="phone"   → 809-555-1234       (máx. 12)
 *   data-mask="cedula"  → 001-0000000-1      (máx. 13)
 *   data-mask="rnc"     → 1-31-12345-6       (máx. 11)
 *   data-mask="doc" data-doc-type-from="<selector del select>"
 *                       → cédula, RNC o pasaporte según el tipo elegido
 *   class="text-upper"  → MAYÚSCULA
 * El servidor guarda la cédula y el RNC solo con dígitos (los guiones son visuales).
 * Funciona con campos agregados después (filas de presentaciones, ventanas emergentes).
 */
(function () {
    'use strict';

    const DOCS = {
        cedula: { groups: [3, 7, 1], max: 13 },
        rnc: { groups: [1, 2, 5, 1], max: 11 },
        phone: { groups: [3, 3, 4], max: 12 },
    };

    function group(digits, groups) {
        const parts = [];
        let i = 0;
        for (const size of groups) {
            if (i >= digits.length) break;
            parts.push(digits.slice(i, i + size));
            i += size;
        }
        return parts.join('-');
    }

    function docTypeOf(el) {
        const sel = el.dataset.docTypeFrom;
        if (!sel) return el.dataset.mask;
        const source = (el.form && el.form.querySelector(sel)) || document.querySelector(sel);
        return source ? source.value : '';
    }

    function apply(el) {
        if (!el || !el.dataset) return;
        const mask = el.dataset.mask === 'doc' ? docTypeOf(el) : el.dataset.mask;
        const spec = DOCS[mask];

        if (spec) {
            let digits = el.value.replace(/\D/g, '');
            if (mask === 'phone' && digits.length === 11 && digits[0] === '1') digits = digits.slice(1);
            const total = spec.groups.reduce((a, b) => a + b, 0);
            el.value = group(digits.slice(0, total), spec.groups);
            el.maxLength = spec.max;
            el.inputMode = 'numeric';
        } else if (mask === 'pasaporte') {
            el.value = el.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 20);
            el.maxLength = 20;
            el.inputMode = 'text';
        }
    }

    function upper(el) {
        const start = el.selectionStart, end = el.selectionEnd;
        const up = el.value.toLocaleUpperCase('es-DO');
        if (up !== el.value) {
            el.value = up;
            try { el.setSelectionRange(start, end); } catch (e) { /* type=email, etc. */ }
        }
    }

    document.addEventListener('input', (e) => {
        const el = e.target;
        if (!el.matches) return;
        if (el.matches('[data-mask]')) apply(el);
        if (el.matches('.text-upper')) upper(el);
    }, true);

    // Al cambiar el tipo de documento, se reformatea el número
    document.addEventListener('change', (e) => {
        if (e.target.tagName !== 'SELECT') return;
        document.querySelectorAll('[data-mask="doc"]').forEach((el) => {
            const sel = el.dataset.docTypeFrom;
            const source = sel && ((el.form && el.form.querySelector(sel)) || document.querySelector(sel));
            if (source === e.target) apply(el);
        });
    }, true);

    const style = document.createElement('style');
    style.textContent = '.text-upper{text-transform:uppercase}.text-upper::placeholder{text-transform:none}';
    document.head.appendChild(style);

    function init() {
        document.querySelectorAll('[data-mask]').forEach(apply);
        document.querySelectorAll('.text-upper').forEach(upper);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();

    window.FormMasks = { apply, upper };
})();
