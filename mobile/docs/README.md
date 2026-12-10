> **Variante de esta rama: Patuka** (`Patuka` @ `95cfad3c` + estos docs). Los documentos se escribieron sobre `main` @ `25083281`; la API JWT de esta rama es idéntica a la de `main` (123 definiciones / 86 URIs en `app/Core/ApiRouter.php`), así que API_CONTRACTS y BUSINESS_RULES aplican tal cual salvo lo marcado con «**Patuka @ `95cfad3c`**». La variante principal de esta rama es la de [CLIENTS.md §3](CLIENTS.md).

# Documentación de la app móvil — índice

Etapa 1 (auditoría) de la reconstrucción de la app móvil de SistemaDeGestion (rama `main`, producto base).
Fecha de la auditoría: 2026-12-10. Base auditada: `main` @ `25083281`; ajustes verificados contra `Patuka` @ `95cfad3c`.

| Documento | Qué tiene | Para quién |
|-----------|-----------|------------|
| [AUDIT.md](AUDIT.md) | Inventario de funcionalidades (Web / API / Mobile actual), qué depende solo de Blade/Livewire, qué se consume hoy por API, limitaciones de la API para mobile, veredicto sobre `mobile/` actual y extensiones por cliente (Conurbania, Patuka). | Todos |
| [API_CONTRACTS.md](API_CONTRACTS.md) | Contrato real de cada endpoint JWT (request, response, errores, permisos), ordenado por prioridad Auth → Mesas → Pedidos → Cocina → Caja → Productos/Stock → Reportes/Usuarios. | Mobile y backend |
| [BUSINESS_RULES.md](BUSINESS_RULES.md) | Roles reales, matriz de permisos (API y web), máquinas de estado (mesa, sesión de mesa, pedido, ítem, caja), precios/variantes, stock, caja; qué calcula el backend y la app no debe duplicar. | Mobile y producto |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Arquitectura definitiva de la app React Native (Expo + TS strict + expo-router + TanStack Query), design system, manejo de errores, idempotencia, offline, tablets, white-label, testing, EAS. Incluye ADRs. | Mobile |
| [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md) | Roadmap por etapas 2–10 con prioridad Mesas → Pedidos → Cocina → Caja; endpoints, propuestas de backend, criterios de finalización, tests, riesgos y estimación relativa. Plan por cliente (§11) y propuestas de backend B1–B13 (§0). | Todos |
| [CLIENTS.md](CLIENTS.md) | Diferencias por cliente (main, Conurbania @ `04b29a92`, Patuka @ `95cfad3c`): endpoints, roles propios (OPERADOR_RADIO, JEFE_OPERADORES), licencias, funciones solo web, branding, bundle ids, perfiles EAS y roadmap aplicable. | Mobile y producto |

Las ramas `main`, `Conurbania` y `Patuka` **no se mergean entre sí**; estos documentos describen `main` y tratan a los otros clientes como extensiones (ARCHITECTURE §10).

## Convenciones de estos documentos

- Toda afirmación relevante cita `archivo:línea` del código Laravel o de `mobile/` en `main`.
- **"A verificar"** marca lo que no se pudo confirmar con el código o con ejecución real.
- **"Capturado"** marca respuestas JSON obtenidas ejecutando la API real (tests de Feature contra MySQL de test y `php artisan serve`), no inventadas. Los valores de ejemplo (ids, nombres, montos) son de los datos de prueba.
- Los cambios de backend son **propuestas**: nada de esto modifica el backend.

## Cómo se obtuvieron las respuestas reales

1. Test Pest temporal (no commiteado) que arma un local con mesas, productos con variante/extra, stock y caja, loguea por rol y guarda `$response->json()` de cada endpoint.
2. `php artisan serve` contra la base de test (`nucleo`, 127.0.0.1:3307) con dos usuarios reales para medir el rate limiting efectivo con `curl` (el entorno de tests de Laravel no lo reproduce bien porque mantiene el usuario autenticado entre requests).
3. Los datos creados en la base de test se borraron al terminar.
