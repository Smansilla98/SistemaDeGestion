@extends('layouts.app')

@section('title', 'Nuevo Pedido')

@push('styles')
<style>
.pp-tile__desc { display: block; padding: .1rem .7rem 0; font-size: 13px; color: var(--g600, #4a5e59); }
/* El pedido queda a la vista mientras se recorren los productos. */
@media (min-width: 768px) {
    .pedido-resumen { position: sticky; top: 80px; max-height: calc(100vh - 100px); overflow-y: auto; }
}
/* En el celular el pedido está debajo de los productos: el aviso flota para que se vea. */
@media (max-width: 767.98px) {
    #pedidoAviso { position: fixed; left: 1rem; right: 1rem; bottom: 5.5rem; z-index: 1050; margin: 0; }
}
</style>
@endpush

@section('content')
@include('partials.variant-picker')
<div class="row mb-4">
    <div class="col-12">
        <h1 class="text-white mb-2"><i class="bi bi-receipt"></i> Nuevo Pedido</h1>
        <p class="text-muted">Crear un nuevo pedido</p>
    </div>
</div>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-body">
                @include('orders.partials.product-picker', [
                    'products' => $products,
                    'searchId' => 'productSearch',
                    'addFn' => 'addProduct',
                    'colClass' => 'col-md-4 mb-3',
                    'sectionClass' => 'category-section',
                    'layout' => 'mosaico',
                    'showDescription' => true,
                ])
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card pedido-resumen">
            <div class="card-header">
                <h5 class="mb-0">Pedido</h5>
            </div>
            <div class="card-body">
                <form action="{{ route('orders.store') }}" method="POST" id="orderForm">
                    @csrf
                    
                    @include('orders.partials.table-selector', [
                        'tables' => $tables,
                        'selectedTable' => $selectedTable ?? null,
                    ])

                    <div class="mb-3">
                        <label for="observations" class="form-label">Observaciones</label>
                        <textarea class="form-control" id="observations" name="observations" rows="3"></textarea>
                    </div>

                    <div id="orderItems" class="mb-3">
                        <h6>Items del Pedido</h6>
                        <div id="pedidoAviso" class="quick-order-aviso" role="status" aria-live="polite"></div>
                        <div id="itemsList"></div>
                        <div id="order-items-data"></div>
                        <p class="text-muted" id="emptyMessage">Tocá un producto para sumarlo.</p>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary" id="submitBtn" disabled>
                            <i class="bi bi-check-circle"></i> Crear Pedido
                        </button>
                    </div>
                </form>
                
                <script id="order-items-data" type="application/json"></script>
            </div>
        </div>
    </div>
</div>

<script>
// Selector de mesa (chip fijo o mapa visual)
(function initOrderTablePicker() {
    const root = document.querySelector('[data-order-table-picker]');
    if (!root) return;

    const chipBlock = root.querySelector('[data-table-chip]');
    const mapBlock = root.querySelector('[data-table-map]');
    const changeBtn = root.querySelector('[data-change-table]');

    function getActiveTableInput() {
        return document.getElementById('table_id') || document.getElementById('table_id_map');
    }

    function selectTable(btn) {
        root.querySelectorAll('[data-pick-table]').forEach(el => el.classList.remove('is-selected'));
        btn.classList.add('is-selected');
        const input = getActiveTableInput();
        if (input) {
            input.value = btn.dataset.tableId;
            input.disabled = false;
            input.name = 'table_id';
            input.id = 'table_id';
        }
    }

    root.querySelectorAll('[data-pick-table]').forEach(btn => {
        btn.addEventListener('click', () => selectTable(btn));
    });

    // Una sola mesa ocupada y ninguna elegida: se elige sola (antes el pedido salía sin mesa).
    const opciones = root.querySelectorAll('[data-pick-table]');
    const activa = getActiveTableInput();
    if (opciones.length === 1 && activa && !activa.value) {
        selectTable(opciones[0]);
    }

    changeBtn?.addEventListener('click', () => {
        if (!chipBlock || !mapBlock) return;
        chipBlock.classList.add('d-none');
        const hidden = chipBlock.querySelector('#table_id');
        if (hidden) {
            hidden.removeAttribute('name');
            hidden.disabled = true;
            hidden.id = 'table_id_chip';
        }
        mapBlock.classList.remove('d-none');
        const mapInput = mapBlock.querySelector('#table_id_map');
        if (mapInput) {
            mapInput.disabled = false;
            mapInput.name = 'table_id';
            mapInput.id = 'table_id';
        }
    });
})();

// Búsqueda de productos (product-picker partial)
let orderItems = [];
let itemCounter = 0;

async function addProduct(productId, productName, productPrice) {
    const choice = await AlToqueVariants.resolve(productId, productName, productPrice);
    if (!choice) return;

    // Igual que en pedido rápido: tocar otra vez el mismo producto (y sabor) suma cantidad.
    let item = orderItems.find(i => i.product_id === productId && i.variant_id === choice.variantId);
    if (item) {
        item.quantity += (choice.quantity || 1);
    } else {
        itemCounter++;
        item = {
            id: itemCounter,
            product_id: productId,
            variant_id: choice.variantId,
            name: choice.name,
            price: choice.price,
            quantity: choice.quantity || 1
        };
        orderItems.push(item);
    }
    updateItemsList();
    avisarAgregado(item.name, item.quantity);
}

// Confirmación visible y para lectores de pantalla de cada producto sumado.
let avisoTimer = null;
function avisarAgregado(nombre, cantidad) {
    const aviso = document.getElementById('pedidoAviso');
    if (!aviso) return;
    aviso.textContent = `Agregado: ${nombre}${cantidad > 1 ? ' (x' + cantidad + ')' : ''}`;
    aviso.classList.add('is-visible');
    clearTimeout(avisoTimer);
    avisoTimer = setTimeout(() => aviso.classList.remove('is-visible'), 1800);
}

function removeItem(itemId) {
    orderItems = orderItems.filter(item => item.id !== itemId);
    updateItemsList();
}

function updateQuantity(itemId, quantity) {
    const item = orderItems.find(i => i.id === itemId);
    if (item) {
        item.quantity = Math.max(1, parseInt(quantity, 10) || 1);
        updateItemsList();
    }
}

function bumpQuantity(itemId, delta) {
    const item = orderItems.find(i => i.id === itemId);
    if (!item) return;
    const next = (parseInt(item.quantity, 10) || 1) + delta;
    if (next <= 0) {
        removeItem(itemId);
        return;
    }
    item.quantity = next;
    updateItemsList();
}

function updateItemsList() {
    const itemsList = document.getElementById('itemsList');
    const emptyMessage = document.getElementById('emptyMessage');
    const submitBtn = document.getElementById('submitBtn');
    
    if (orderItems.length === 0) {
        itemsList.innerHTML = '';
        emptyMessage.style.display = 'block';
        submitBtn.disabled = true;
        return;
    }

    emptyMessage.style.display = 'none';
    submitBtn.disabled = false;

    let html = '';
    let total = 0;

    orderItems.forEach(item => {
        const itemTotal = item.price * item.quantity;
        total += itemTotal;
        
        html += `
            <div class="border rounded p-2 mb-2" data-item-id="${item.id}">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <strong>${escHtml(item.name)}</strong><br>
                        <small class="text-muted">${pesos(item.price)} c/u</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-danger" onclick="removeItem(${item.id})" aria-label="Quitar ${escHtml(item.name)}">
                        <i class="bi bi-trash" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="mt-2 d-flex align-items-center justify-content-between">
                    <span class="small text-muted">Cantidad</span>
                    <div class="order-qty-stepper">
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="bumpQuantity(${item.id}, -1)" aria-label="Restar">
                            <i class="bi bi-dash" aria-hidden="true"></i>
                        </button>
                        <span class="qty-value" aria-live="polite">${item.quantity}</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="bumpQuantity(${item.id}, 1)" aria-label="Sumar">
                            <i class="bi bi-plus" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                <div class="mt-2 text-end">
                    <strong>Subtotal: ${pesos(itemTotal)}</strong>
                </div>
            </div>
        `;
    });

    html += `
        <div class="border-top pt-2 mt-2">
            <div class="d-flex justify-content-between">
                <strong>Total:</strong>
                <strong>${pesos(total)}</strong>
            </div>
        </div>
    `;

    itemsList.innerHTML = html;
    
    // Actualizar inputs ocultos para el formulario
    const itemsContainer = document.getElementById('order-items-data');
    itemsContainer.innerHTML = '';
    orderItems.forEach((item, index) => {
        const productInput = document.createElement('input');
        productInput.type = 'hidden';
        productInput.name = `items[${index}][product_id]`;
        productInput.value = item.product_id;
        itemsContainer.appendChild(productInput);
        
        const quantityInput = document.createElement('input');
        quantityInput.type = 'hidden';
        quantityInput.name = `items[${index}][quantity]`;
        quantityInput.value = item.quantity;
        itemsContainer.appendChild(quantityInput);

        if (item.variant_id) {
            const variantInput = document.createElement('input');
            variantInput.type = 'hidden';
            variantInput.name = `items[${index}][variant_id]`;
            variantInput.value = item.variant_id;
            itemsContainer.appendChild(variantInput);
        }
    });
}

// Interceptar envío del formulario: AJAX + ventana de impresión en el clic
document.getElementById('orderForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    var mesaInput = document.getElementById('table_id');
    if (!mesaInput || !mesaInput.value) {
        Swal.fire({
            icon: 'warning',
            title: 'Falta la mesa',
            text: 'Tocá en el mapa la mesa ocupada a la que va el pedido.',
            confirmButtonColor: '#1e8081'
        });
        document.querySelector('[data-order-table-picker]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
    }

    if (orderItems.length === 0) {
        Swal.fire({
            icon: 'warning',
            title: 'Pedido vacío',
            text: 'Debes agregar al menos un item al pedido',
            confirmButtonColor: '#1e8081'
        });
        return;
    }

    // Sin 'noopener': con esa opción window.open devuelve null y la ventana en blanco
            // no se puede ni redirigir al ticket ni cerrar si el pedido falla.
            var printWin = window.open('', 'kitchen_print', 'width=450,height=700');
            try { if (printWin) printWin.opener = null; } catch (e) {}
    var submitBtn = document.getElementById('submitBtn');
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Creando...';

    try {
        var formData = {
            table_id: document.getElementById('table_id').value,
            observations: document.getElementById('observations').value,
            items: orderItems.map(function(i) {
                return { product_id: i.product_id, variant_id: i.variant_id || null, quantity: parseInt(i.quantity) || 1 };
            })
        };
        var data = await window.enviarPedido('{{ route("orders.store", absolute: false) }}', {
            table_id: formData.table_id,
            observations: formData.observations,
            items: formData.items
        }, {
            alReintentar: function() { submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Reintentando…'; }
        });
        if (!data.success) {
            var detalle = data.errors ? Object.values(data.errors).flat().filter(Boolean) : [];
            if (data.errors && data.errors.table_id) {
                detalle = ['Elegí la mesa ocupada a la que va el pedido.'];
            }
            throw new Error(detalle.length ? detalle.join(' ') : (data.message || 'No se pudo crear el pedido'));
        }
        // Abrir ticket de cocina en ventana nueva; el usuario solo acepta en el diálogo de impresión
        var printBlocked = false;
        if (data.kitchen_ticket_url && printWin && !printWin.closed) {
            printWin.location.href = data.kitchen_ticket_url;
            setTimeout(function() { try { if (printWin && !printWin.closed) printWin.close(); } catch (e) {} }, 3500);
        } else if (data.kitchen_ticket_url) {
            var w = window.open(data.kitchen_ticket_url, 'kitchen_print', 'width=450,height=700');
                    try { if (w) w.opener = null; } catch (e) {}
            if (!w || w.closed) {
                printBlocked = true;
            } else {
                setTimeout(function() { try { if (w && !w.closed) w.close(); } catch (e) {} }, 3500);
            }
        } else if (printWin === null || (printWin && printWin.closed)) {
            printBlocked = !!data.kitchen_ticket_url;
        }

        if (printBlocked && data.kitchen_ticket_url) {
            await Swal.fire({
                icon: 'warning',
                title: 'Pedido creado',
                html: 'El pedido se creó, pero el navegador bloqueó la ventana de impresión.<br><br>' +
                    '<a href="' + data.kitchen_ticket_url + '" target="_blank" rel="noopener" class="btn btn-sm btn-primary">' +
                    '<i class="bi bi-printer"></i> Abrir ticket de cocina</a>',
                confirmButtonColor: '#1e8081',
                confirmButtonText: 'Continuar'
            });
        }

        window.location.href = data.redirect || '{{ url("/orders") }}/' + data.order_id;
    } catch (err) {
        try { if (printWin && !printWin.closed) printWin.close(); } catch (e) {}
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="bi bi-check-circle"></i> Crear Pedido';
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: err.message || 'No se pudo crear el pedido',
            confirmButtonColor: '#c94a2d'
        });
    }
});

// Mostrar alerta de error si hay un error de stock
@if(session('error'))
    @if(str_contains(session('error'), 'Stock insuficiente'))
        Swal.fire({
            icon: 'error',
            title: 'Stock Insuficiente',
            text: '{{ session('error') }}',
            confirmButtonColor: '#c94a2d',
            confirmButtonText: 'Entendido'
        });
    @else
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: '{{ session('error') }}',
            confirmButtonColor: '#c94a2d',
            confirmButtonText: 'Entendido'
        });
    @endif
@endif

// Mostrar alerta de éxito
@if(session('success'))
    Swal.fire({
        icon: 'success',
        title: 'Éxito',
        text: '{{ session('success') }}',
        confirmButtonColor: '#1e8081',
        confirmButtonText: 'Entendido'
    });
@endif
</script>
@endsection

