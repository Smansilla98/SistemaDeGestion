@extends('layouts.app')

@section('title', 'Pedido rápido')

@section('content')
@include('partials.variant-picker')
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h1 class="text-white mb-2">
                <i class="bi bi-lightning-charge" aria-hidden="true"></i> Pedido rápido
            </h1>
            <p class="mb-0">Para llevar o en barra: se cobra sin ocupar mesa.</p>
        </div>
        <div>
            @if($activeSession)
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newQuickOrderModal">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Nuevo pedido rápido
            </button>
            @else
            <button type="button" class="btn btn-primary" disabled title="Primero abrí la caja">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Nuevo pedido rápido
            </button>
            @endif
            <a href="{{ route('orders.index') }}" class="btn btn-secondary">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Pedidos
            </a>
        </div>
    </div>
</div>

<!-- Información de sesión de caja -->
@if($activeSession)
<div class="row mb-4">
    <div class="col-12">
        <div class="alert alert-info">
            <i class="bi bi-info-circle"></i> 
            <strong>Caja abierta:</strong> {{ $activeSession->cashRegister->name }} ·
            la abrió {{ $activeSession->user->name }} a las {{ $activeSession->opened_at->format('H:i') }}
        </div>
    </div>
</div>
@else
<div class="row mb-4">
    <div class="col-12">
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle"></i> 
            <strong>La caja está cerrada.</strong>
            Para tomar pedidos rápidos, primero <a href="{{ route('cash-register.index') }}" class="alert-link">abrí la caja</a>.
        </div>
    </div>
</div>
@endif

<!-- Lista de pedidos rápidos activos -->
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-list-ul" aria-hidden="true"></i> En curso</h5>
                <div>
                    <span class="badge bg-info" id="ordersCount">0</span>
                    <button type="button" class="btn btn-sm btn-outline-primary ms-2" onclick="loadQuickOrders()" id="refreshBtn">
                        <i class="bi bi-arrow-clockwise"></i> Actualizar
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div id="ordersLoading" class="text-center py-3" style="display: none;">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Cargando...</span>
                    </div>
                    <p class="text-muted mt-2">Actualizando pedidos...</p>
                </div>
                <div id="ordersContainer">
                    <!-- Los pedidos se cargarán dinámicamente aquí -->
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal para nuevo pedido rápido -->
@if($activeSession)
<div class="modal fade" id="newQuickOrderModal" tabindex="-1">
    <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
        <div class="modal-content">
            <form id="newQuickOrderForm">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-lightning-charge" aria-hidden="true"></i> Nuevo pedido rápido
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-4">
                        <div class="col-md-7 col-lg-8">
                            <div class="card border-0 shadow-sm">
                                <div class="card-header bg-primary text-white">
                                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2">
                                        <h5 class="mb-0"><i class="bi bi-card-list"></i> Productos</h5>
                                        <input type="text" class="form-control form-control-lg" id="quickOrderProductSearch" 
                                               placeholder="Buscar producto" aria-label="Buscar producto" style="max-width: 100%; min-width: 250px;">
                                    </div>
                                </div>
                                <div class="card-body quick-order-products-scroll">
                                    @include('orders.partials.product-picker', [
                                        'products' => $products,
                                        'searchId' => 'quickOrderProductSearch',
                                        'addFn' => 'quickOrderAddProduct',
                                        'colClass' => 'col-12 col-md-6 mb-2',
                                        'sectionClass' => 'category-section-modal',
                                        'showSearch' => false,
                                        'layout' => 'mosaico',
                                    ])
                                </div>
                            </div>
                        </div>

                        <div class="col-md-5 col-lg-4">
                            <div class="card border-0 shadow-sm sticky-top quick-order-summary" style="top: 20px;">
                                <div class="card-header bg-success text-white">
                                    <h5 class="mb-0"><i class="bi bi-receipt" aria-hidden="true"></i> Tu pedido</h5>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label class="form-label fw-bold" for="quickOrderObservations">Notas para cocina (opcional)</label>
                                        <textarea class="form-control" id="quickOrderObservations" rows="3" placeholder="Ej.: sin sal, celíaco, sin cebolla"></textarea>
                                    </div>

                                    <div class="form-check form-switch mb-3 p-3 bg-light rounded">
                                        <input class="form-check-input" type="checkbox" role="switch" id="quickOrderSendToKitchen" checked style="min-width: 48px; min-height: 24px;">
                                        <label class="form-check-label ms-2 fw-bold" for="quickOrderSendToKitchen">Enviar a cocina al confirmar</label>
                                    </div>

                                    <div id="quickOrderAviso" class="quick-order-aviso" role="status" aria-live="polite"></div>
                                    <div id="quickOrderItemsEmpty" class="text-muted text-center py-4">
                                        <i class="bi bi-inbox" style="font-size: 3rem; opacity: 0.3;"></i>
                                        <p class="mt-2">Tocá un producto para sumarlo.</p>
                                    </div>
                                    <div id="quickOrderItemsList" class="mb-3 quick-order-items-scroll"></div>

                                    <div class="border-top pt-3 pb-2">
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <div>
                                                <strong class="fs-5">Total:</strong> 
                                                <span id="quickOrderTotal" class="fs-3 fw-bold text-primary">$0.00</span>
                                            </div>
                                        </div>
                                        <button type="submit" class="btn btn-success btn-lg w-100" id="quickOrderConfirmBtn" disabled style="min-height: 60px; font-size: 1.25rem; font-weight: 700;">
                                            <i class="bi bi-check-circle" aria-hidden="true"></i> Confirmar pedido
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@push('styles')
<style>
.quick-order-products-scroll {
    max-height: 60vh;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    overscroll-behavior: contain;
}

.quick-order-items-scroll {
    max-height: 300px;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    overscroll-behavior: contain;
}

#newQuickOrderModal .modal-body {
    -webkit-overflow-scrolling: touch;
    overscroll-behavior: contain;
    touch-action: pan-y;
}

@media (max-width: 768px) {
    /* En mobile evitamos scroll anidado dentro del modal: que scrollee solo la modal-body */
    #newQuickOrderModal .quick-order-products-scroll,
    #newQuickOrderModal .quick-order-items-scroll {
        max-height: none !important;
        overflow: visible !important;
    }

    /* Sticky dentro de modal en mobile suele “trabar” el scroll */
    #newQuickOrderModal .quick-order-summary {
        position: static !important;
        top: auto !important;
    }
}

.category-section-modal {
    margin-bottom: 1.5rem;
}

.product-item {
    transition: all 0.2s ease;
}

.product-item:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.add-product-btn {
    min-width: 40px;
    min-height: 40px;
}
</style>
@endpush

@push('scripts')
<script>
let quickOrderItems = [];
let quickOrderItemCounter = 0;
const currentUserIsAdmin = @json(auth()->user()->canManageOrdersLikeAdmin());
const quickHasActiveSession = @json((bool) $activeSession);
const quickCashRegisterUrl = @json(route('cash-register.index'));

// Búsqueda de productos: el partial product-picker escucha #quickOrderProductSearch
function resetQuickOrderProductSearch() {
    const input = document.getElementById('quickOrderProductSearch');
    if (!input) return;
    input.value = '';
    input.dispatchEvent(new Event('input', { bubbles: true }));
}

async function quickOrderAddProduct(productId, productName, productPrice) {
    const choice = await AlToqueVariants.resolve(productId, productName, productPrice);
    if (!choice) return;

    const existingItem = quickOrderItems.find(item => item.product_id === productId && item.variant_id === choice.variantId);

    if (existingItem) {
        existingItem.quantity += (choice.quantity || 1);
    } else {
        quickOrderItems.push({
            product_id: productId,
            variant_id: choice.variantId,
            name: choice.name,
            price: choice.price,
            quantity: choice.quantity || 1,
            observations: ''
        });
    }

    renderQuickOrderItems();
    avisarAgregado(choice.name, existingItem ? existingItem.quantity : (choice.quantity || 1));
}

// Confirmación visible y para lectores de pantalla de cada producto sumado.
let avisoTimer = null;
function avisarAgregado(nombre, cantidad) {
    const aviso = document.getElementById('quickOrderAviso');
    if (!aviso) return;
    aviso.textContent = `Agregado: ${nombre}${cantidad > 1 ? ' (x' + cantidad + ')' : ''}`;
    aviso.classList.add('is-visible');
    clearTimeout(avisoTimer);
    avisoTimer = setTimeout(() => aviso.classList.remove('is-visible'), 1800);
}

// Renderizar items del pedido
function renderQuickOrderItems() {
    const container = document.getElementById('quickOrderItemsList');
    const emptyMsg = document.getElementById('quickOrderItemsEmpty');
    const totalEl = document.getElementById('quickOrderTotal');
    const confirmBtn = document.getElementById('quickOrderConfirmBtn');
    
    if (quickOrderItems.length === 0) {
        container.innerHTML = '';
        emptyMsg.style.display = 'block';
        totalEl.textContent = '$0.00';
        confirmBtn.disabled = true;
        return;
    }
    
    emptyMsg.style.display = 'none';
    
    let total = 0;
    let html = '';
    
    quickOrderItems.forEach((item, index) => {
        const price = Number(item.price) || 0;
        const qty = parseInt(item.quantity, 10) || 1;
        const subtotal = price * qty;
        total += subtotal;
        
        html += `
            <div class="card mb-2">
                <div class="card-body p-2">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div class="flex-grow-1">
                            <strong>${item.name}</strong>
                            <div class="text-muted small">$${price.toFixed(2)} c/u</div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="updateQuickOrderQuantity(${index}, -1)" aria-label="Quitar uno">
                                <i class="bi bi-dash"></i>
                            </button>
                            <span class="fw-bold">${qty}</span>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="updateQuickOrderQuantity(${index}, 1)" aria-label="Sumar uno">
                                <i class="bi bi-plus"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeQuickOrderItem(${index})" aria-label="Sacar del pedido">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </div>
                    <div class="text-end">
                        <strong>Subtotal: $${subtotal.toFixed(2)}</strong>
                    </div>
                </div>
            </div>
        `;
    });
    
    container.innerHTML = html;
    totalEl.textContent = `$${(Number(total)).toFixed(2)}`;
    
    validateQuickOrderForm();
}

// Actualizar cantidad
function updateQuickOrderQuantity(index, change) {
    if (quickOrderItems[index]) {
        quickOrderItems[index].quantity += change;
        if (quickOrderItems[index].quantity <= 0) {
            quickOrderItems.splice(index, 1);
        }
        renderQuickOrderItems();
    }
}

// Eliminar item
function removeQuickOrderItem(index) {
    quickOrderItems.splice(index, 1);
    renderQuickOrderItems();
}

// Función para validar el formulario (solo items; sin selector de cliente)
function validateQuickOrderForm() {
    const confirmBtn = document.getElementById('quickOrderConfirmBtn');
    confirmBtn.disabled = quickOrderItems.length === 0;
}

// Enviar formulario
document.getElementById('newQuickOrderForm')?.addEventListener('submit', async function(e) {
    e.preventDefault();
    
    if (quickOrderItems.length === 0) {
        Swal.fire({
            icon: 'warning',
            title: 'Pedido vacío',
            text: 'Debes agregar al menos un producto',
            confirmButtonColor: '#c9822d'
        });
        return;
    }
    
    const items = quickOrderItems.map(item => ({
        product_id: item.product_id,
        variant_id: item.variant_id || null,
        name: item.name,
        quantity: item.quantity,
        observations: item.observations || ''
    }));
    
    const formData = {
        customer_name: '',
        observations: document.getElementById('quickOrderObservations').value,
        send_to_kitchen: document.getElementById('quickOrderSendToKitchen').checked,
        idempotency_key: (typeof crypto !== 'undefined' && crypto.randomUUID)
            ? crypto.randomUUID().replace(/-/g, '').slice(0, 26)
            : String(Date.now()) + Math.random().toString(36).slice(2, 10),
        items: items
    };

    // Sin 'noopener': con esa opción window.open devuelve null y la ventana en blanco
            // no se puede ni redirigir al ticket ni cerrar si el pedido falla.
            var printWin = window.open('', 'kitchen_print', 'width=450,height=700');
            try { if (printWin) printWin.opener = null; } catch (e) {}

    // Mostrar loading
    Swal.fire({
        title: 'Creando pedido...',
        text: 'Por favor espera',
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });
    
    try {
        const response = await fetch('{{ route("orders.quick.store") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(formData)
        });
        
        // Verificar si la respuesta es JSON
        const contentType = response.headers.get('content-type');
        let data;
        
        if (contentType && contentType.includes('application/json')) {
            data = await response.json();
        } else {
            // Si no es JSON, intentar parsear el texto
            const text = await response.text();
            try {
                data = JSON.parse(text);
            } catch (e) {
                // Si no se puede parsear, es probable que sea HTML de error
                throw new Error('El servidor devolvió una respuesta no válida. Por favor, verifica los datos e intenta nuevamente.');
            }
        }
        
        if (data.success) {
            // Órdenes rápidas: imprimir desde /orders/{id}/print/item/{itemId}/ticket (un ticket por ítem)
            const urls = data.item_ticket_urls && data.item_ticket_urls.length ? data.item_ticket_urls : (data.kitchen_ticket_url ? [data.kitchen_ticket_url] : []);
            if (urls.length) {
                if (printWin && !printWin.closed) {
                    printWin.location.href = urls[0];
                } else {
                    window.open(urls[0], 'item_ticket_print', 'noopener,noreferrer,width=450,height=700');
                }
                for (let i = 1; i < urls.length; i++) {
                    setTimeout(function() {
                        window.open(urls[i], 'item_ticket_print_' + i, 'noopener,noreferrer,width=450,height=700');
                    }, 400 * i);
                }
                setTimeout(function() { try { if (printWin && !printWin.closed) printWin.close(); } catch (e) {} }, 3500);
            }

            Swal.fire({
                icon: data.print_ok === false ? 'warning' : 'success',
                title: data.print_ok === false ? 'Pedido creado (revisá impresora)' : '¡Pedido creado!',
                html: `
                    <p>${data.message || ''}</p>
                    ${data.kitchen_ticket_url ? `
                        <a href="${data.kitchen_ticket_url}" target="_blank" class="btn btn-sm ${data.print_ok === false ? 'btn-warning' : 'btn-outline-primary'} mt-2">
                            <i class="bi bi-printer"></i> ${data.print_ok === false ? 'Reimprimir' : 'Ver ticket'}
                        </a>
                    ` : ''}
                `,
                confirmButtonColor: '#1e8081',
                timer: data.print_ok === false ? undefined : 2500,
                showConfirmButton: data.print_ok === false
            });
            
            // Cerrar modal y limpiar
            const modal = bootstrap.Modal.getInstance(document.getElementById('newQuickOrderModal'));
            if (modal) {
                modal.hide();
            }
            
            // Limpiar formulario
            quickOrderItems = [];
            document.getElementById('quickOrderObservations').value = '';
            renderQuickOrderItems();
            resetQuickOrderProductSearch();
            
            // Actualizar lista de pedidos después de un breve delay
            setTimeout(() => {
                loadQuickOrders(false);
            }, 500);
        } else {
            try { if (printWin && !printWin.closed) printWin.close(); } catch (e) {}
            // Manejar errores de validación
            let errorMessage = data.message || 'Error al crear el pedido';
            if (data.errors) {
                const errorMessages = Object.values(data.errors).flat();
                errorMessage = errorMessages.join('<br>');
            }
            
            Swal.fire({
                icon: 'error',
                title: 'Error',
                html: errorMessage,
                confirmButtonColor: '#dc3545'
            });
        }
    } catch (error) {
        try { if (printWin && !printWin.closed) printWin.close(); } catch (e) {}
        console.error('Error al crear pedido:', error);
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: error.message || 'Error de conexión. Por favor intenta nuevamente.',
            confirmButtonColor: '#dc3545'
        });
    }
});

// Limpiar modal al cerrar
document.getElementById('newQuickOrderModal')?.addEventListener('hidden.bs.modal', function() {
    quickOrderItems = [];
    quickOrderItemCounter = 0;
    document.getElementById('quickOrderObservations').value = '';
    renderQuickOrderItems();
    resetQuickOrderProductSearch();
});

// ========== SISTEMA DE ACTUALIZACIÓN DINÁMICA DE PEDIDOS ==========

let ordersUpdateInterval = null;
let isUpdating = false;

// Función para cargar pedidos rápidos
async function loadQuickOrders(showLoading = false) {
    if (isUpdating) return;
    isUpdating = true;
    
    const container = document.getElementById('ordersContainer');
    const loading = document.getElementById('ordersLoading');
    const refreshBtn = document.getElementById('refreshBtn');
    
    if (showLoading) {
        loading.style.display = 'block';
        container.style.opacity = '0.5';
    }
    
    if (refreshBtn) {
        refreshBtn.disabled = true;
        refreshBtn.innerHTML = '<i class="bi bi-arrow-clockwise spin"></i>';
    }
    
    try {
        const response = await fetch('{{ route("orders.quick.api") }}', {
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        });
        
        if (!response.ok) {
            throw new Error('Error al cargar pedidos');
        }
        
        const data = await response.json();
        
        if (data.success) {
            renderOrders(data.orders);
            document.getElementById('ordersCount').textContent = data.orders.length;
        } else {
            container.innerHTML = `
                <div class="alert alert-warning">
                    <i class="bi bi-exclamation-triangle"></i> ${data.message || 'Error al cargar pedidos'}
                </div>
            `;
        }
    } catch (error) {
        console.error('Error loading orders:', error);
        container.innerHTML = `
            <div class="alert alert-danger">
                <i class="bi bi-x-circle"></i> Error al cargar pedidos. Por favor recarga la página.
            </div>
        `;
    } finally {
        loading.style.display = 'none';
        container.style.opacity = '1';
        if (refreshBtn) {
            refreshBtn.disabled = false;
            refreshBtn.innerHTML = '<i class="bi bi-arrow-clockwise"></i> Actualizar';
        }
        isUpdating = false;
    }
}

// Función para renderizar pedidos con animación suave
function renderOrders(orders) {
    const container = document.getElementById('ordersContainer');
    
    if (!orders || orders.length === 0) {
        container.innerHTML = `
            <div class="text-center py-5">
                <i class="bi bi-inbox" style="font-size: 3rem; color: var(--conurbania-medium);"></i>
                <p class="fw-bold mt-3 mb-1">No hay pedidos rápidos en curso</p>
                <p class="text-muted mb-3">Los que tomes aparecen acá hasta que se cobran.</p>
                ${quickHasActiveSession ? `
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newQuickOrderModal">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Nuevo pedido rápido
                </button>` : `
                <a href="${quickCashRegisterUrl}" class="btn btn-primary">
                    <i class="bi bi-unlock" aria-hidden="true"></i> Abrir la caja
                </a>`}
            </div>
        `;
        return;
    }
    
    // Guardar el estado actual de las filas visibles
    const currentRows = container.querySelectorAll('tr[data-order-id]');
    const currentOrderIds = Array.from(currentRows).map(row => parseInt(row.dataset.orderId));
    const newOrderIds = orders.map(o => o.id);
    
    // Identificar nuevos pedidos
    const newOrders = orders.filter(o => !currentOrderIds.includes(o.id));
    
    let html = `
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Número</th>
                        <th>Cliente</th>
                        <th>Usuario</th>
                        <th>Ítems</th>
                        <th>Total</th>
                        <th>Estado</th>
                        <th>Fecha</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
    `;
    
    orders.forEach(order => {
        const statusBadge = getStatusBadge(order.status);
        const canClose = order.status !== 'CERRADO' && order.status !== 'CANCELADO';
        const isNew = newOrders.some(o => o.id === order.id);
        
        html += `
            <tr data-order-id="${order.id}" class="${isNew ? 'table-success' : ''}" style="transition: all 0.3s ease;">
                <td><strong>${order.number}</strong></td>
                <td>${order.customer_name || 'Sin nombre'}</td>
                <td>${order.user_name}</td>
                <td>${order.items_count}</td>
                <td><strong>$${parseFloat(order.total).toFixed(2)}</strong></td>
                <td>${statusBadge}</td>
                <td>${order.created_at}</td>
                <td>
                    <div class="btn-group btn-group-sm">
                        <a href="/orders/quick/${order.id}" class="btn btn-primary">
                            <i class="bi bi-eye"></i> Ver
                        </a>
                        ${canClose ? `
                        <a href="/orders/quick/${order.id}/close" class="btn btn-success">
                            <i class="bi bi-cash-coin" aria-hidden="true"></i> Cobrar
                        </a>
                        ` : ''}
                        ${(currentUserIsAdmin || order.status === 'ABIERTO' || order.status === 'CANCELADO') ? `
                        <form action="/orders/${order.id}" method="POST" class="d-inline" id="deleteQuickOrderForm${order.id}">
                            <input type="hidden" name="_token" value="${document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''}">
                            <input type="hidden" name="_method" value="DELETE">
                            <button type="button" class="btn btn-outline-danger btn-sm" onclick="confirmDeleteQuickOrder(${order.id}, '${String(order.number).replace(/'/g, "\\'")}')" title="Eliminar pedido">
                                <i class="bi bi-trash"></i> Eliminar
                            </button>
                        </form>
                        ` : ''}
                    </div>
                </td>
            </tr>
        `;
    });
    
    html += `
                </tbody>
            </table>
        </div>
    `;
    
    // Actualizar con animación
    container.style.opacity = '0.7';
    setTimeout(() => {
        container.innerHTML = html;
        container.style.opacity = '1';
        
        // Remover clase de nuevo después de 2 segundos
        setTimeout(() => {
            container.querySelectorAll('.table-success').forEach(row => {
                row.classList.remove('table-success');
            });
        }, 2000);
    }, 200);
}

// Confirmar y enviar eliminación de pedido rápido
function confirmDeleteQuickOrder(orderId, orderNumber) {
    Swal.fire({
        icon: 'warning',
        title: '¿Eliminar pedido?',
        html: `¿Eliminar el pedido <strong>#${escHtml(orderNumber)}</strong>? Esta acción no se puede deshacer.`,
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: '<i class="bi bi-trash"></i> Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            const form = document.getElementById('deleteQuickOrderForm' + orderId);
            if (form) form.submit();
        }
    });
}

// Función para obtener el badge de estado
function getStatusBadge(status) {
    // Vista simplificada: colapsamos todos los estados intermedios a "En curso"
    if (status === 'CERRADO') {
        return `<span class="badge bg-success">Se cierra el pedido</span>`;
    }
    if (status === 'ENTREGADO') {
        return `<span class="badge bg-success">Entregado</span>`;
    }
    if (status === 'CANCELADO') {
        return `<span class="badge bg-danger">Cancelado</span>`;
    }
    return `<span class="badge bg-secondary">En curso</span>`;
}

// Inicializar carga de pedidos
document.addEventListener('DOMContentLoaded', function() {
    // Cargar pedidos al inicio
    loadQuickOrders(true);
    
    // Configurar actualización automática cada 5 segundos
    ordersUpdateInterval = setInterval(() => {
        loadQuickOrders(false);
    }, 5000);
    
    // Limpiar intervalo al salir de la página
    window.addEventListener('beforeunload', function() {
        if (ordersUpdateInterval) {
            clearInterval(ordersUpdateInterval);
        }
    });
});

// Actualizar después de crear un pedido
window.addEventListener('quickOrderCreated', function() {
    setTimeout(() => {
        loadQuickOrders(false);
    }, 1000);
});

// Agregar estilo para spinner
const style = document.createElement('style');
style.textContent = `
    .spin {
        animation: spin 1s linear infinite;
    }
    @keyframes spin {
        from { transform: rotate(0deg); }
        to { transform: rotate(360deg); }
    }
`;
document.head.appendChild(style);
</script>
@endpush
@endsection
