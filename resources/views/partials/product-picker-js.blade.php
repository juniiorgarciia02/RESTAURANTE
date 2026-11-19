{{--
    Buscador de productos reutilizable (compras, ajustes).
    Uso: productPicker(inputElement, function (product) { ... });
    Al presionar Enter con un código exacto (escáner) toma el primer resultado.
--}}
<script>
window.productPicker = function (input, onPick) {
    const url = @json(route('products.search'));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const menu = document.createElement('div');
    menu.className = 'dropdown-menu w-100';
    menu.style.maxHeight = '300px';
    menu.style.overflow = 'auto';
    input.parentNode.style.position = 'relative';
    input.parentNode.appendChild(menu);

    let items = [], timer = null, seq = 0;

    async function search(term) {
        const mySeq = ++seq;
        if (term.trim().length < 2) { menu.classList.remove('show'); items = []; return; }
        const res = await fetch(url + '?q=' + encodeURIComponent(term), {headers: {'Accept': 'application/json'}});
        if (mySeq !== seq) return;
        items = res.ok ? await res.json() : [];
        menu.innerHTML = items.length
            ? items.map((p, i) => `<a href="#" class="dropdown-item" data-i="${i}">
                <div class="font-weight-bold">${esc(p.name)}</div>
                <small class="text-muted">${esc(p.barcode || '')} ${p.internal_code ? 'PLU ' + esc(p.internal_code) : ''} · Exist: ${Number(p.stock)}</small></a>`).join('')
            : '<span class="dropdown-item-text text-muted">Sin resultados</span>';
        menu.classList.add('show');
        return items;
    }

    function pick(i) {
        const p = items[i];
        if (!p) return;
        menu.classList.remove('show');
        input.value = '';
        onPick(p);
    }

    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => search(input.value), 250); });
    input.addEventListener('keydown', async (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        clearTimeout(timer);
        await search(input.value);
        if (items.length) pick(0);
    });
    menu.addEventListener('click', (e) => {
        e.preventDefault();
        const a = e.target.closest('[data-i]');
        if (a) pick(Number(a.dataset.i));
    });
    document.addEventListener('click', (e) => { if (e.target !== input && !menu.contains(e.target)) menu.classList.remove('show'); });
};
</script>
