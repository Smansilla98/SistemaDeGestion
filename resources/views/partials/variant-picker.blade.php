{{--
    Selector de variantes para las pantallas de toma de pedidos.
    Un producto con variantes (ej. Pizza) no tiene precio propio: se vende eligiendo una
    (Napolitana, Jamón y morrones…). Expone window.AlToqueVariants.resolve().
--}}
@php
    $variantMap = \App\Models\ProductModifier::query()
        ->where('kind', \App\Models\ProductModifier::KIND_VARIANT)
        ->whereHas('product', fn ($q) => $q->where('restaurant_id', auth()->user()->restaurant_id)->where('is_active', true))
        ->orderBy('sort_order')
        ->orderBy('name')
        ->get(['id', 'product_id', 'name', 'price', 'is_active'])
        ->groupBy('product_id')
        // Sólo cuentan los productos con al menos una variante activa; las inactivas se ven como «No disponible».
        ->filter(fn ($group) => $group->contains('is_active', true))
        ->map(fn ($group) => $group->map(fn ($v) => [
            'id' => (int) $v->id,
            'name' => $v->name,
            'price' => (float) $v->price,
            'available' => (bool) $v->is_active,
        ])->sortByDesc('available')->values());
@endphp
<script>
window.AlToqueVariants = (function () {
    const map = @json($variantMap);
    const money = (n) => '$' + Number(n).toLocaleString('es-AR', { minimumFractionDigits: 0, maximumFractionDigits: 2 });

    function has(productId) {
        return Array.isArray(map[productId]) && map[productId].length > 0;
    }

    /**
     * Devuelve {variantId, name, price, quantity} listo para el carrito, o null si se canceló.
     * Sin variantes, resuelve de inmediato con el nombre y precio del producto (cantidad 1).
     * Con variantes: se elige la cantidad (opcional) y un toque en el sabor lo agrega.
     */
    async function resolve(productId, productName, productPrice) {
        if (!has(productId)) {
            return { variantId: null, name: productName, price: productPrice, quantity: 1 };
        }

        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const botones = map[productId].map((v) => `
            <button type="button" class="vp-opcion" data-variante="${v.id}" ${v.available ? '' : 'disabled aria-disabled="true"'}>
                <span class="vp-opcion__nombre">${esc(v.name)}</span>
                <span class="vp-opcion__precio">${v.available ? money(v.price) : 'No disponible'}</span>
            </button>`).join('');
        let elegida = null;
        let cantidad = 1;

        await Swal.fire({
            title: esc(productName),
            html: `
                <p class="vp-ayuda">Tocá el sabor para sumarlo al pedido.</p>
                <div class="vp-cantidad" role="group" aria-label="Cantidad">
                    <button type="button" class="vp-paso" data-paso="-1" aria-label="Una menos">−</button>
                    <output class="vp-num" aria-live="polite">1</output>
                    <button type="button" class="vp-paso" data-paso="1" aria-label="Una más">+</button>
                </div>
                <div class="vp-opciones">${botones}</div>`,
            showConfirmButton: false,
            showCancelButton: true,
            cancelButtonText: 'Cancelar',
            customClass: { popup: 'vp-popup' },
            didOpen: (popup) => {
                const num = popup.querySelector('.vp-num');
                popup.querySelectorAll('.vp-paso').forEach((b) => b.addEventListener('click', () => {
                    cantidad = Math.max(1, Math.min(99, cantidad + Number(b.dataset.paso)));
                    num.textContent = String(cantidad);
                }));
                popup.querySelectorAll('.vp-opcion:not([disabled])').forEach((b) => b.addEventListener('click', () => {
                    elegida = map[productId].find((v) => String(v.id) === b.dataset.variante && v.available);
                    Swal.close();
                }));
                const primera = popup.querySelector('.vp-opcion:not([disabled])');
                if (primera) primera.focus();
            },
        });

        if (!elegida) {
            return null;
        }

        return { variantId: elegida.id, name: `${productName} - ${elegida.name}`, price: elegida.price, quantity: cantidad };
    }

    return { has, resolve, options: (productId) => (map[productId] || []).filter((v) => v.available), money };
})();
</script>

