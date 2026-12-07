# Frontend: Blade + React Islands

Convivencia progresiva: Laravel sirve las rutas y las vistas Blade; React monta componentes
(islas) dentro de ellas. Sin Inertia ni SPA.

## Piezas

| Pieza | Ubicación |
|---|---|
| Entry React (Vite) | `resources/js/react/index.tsx` |
| Registro de islas | `resources/js/react/islands/registry.ts` |
| Montaje (una vez por nodo) | `resources/js/react/islands/mount.tsx` |
| Cliente HTTP (sesión + CSRF) | `resources/js/react/services/http.ts` |
| Sesión web (JSON) | `GET /json/sesion` → `SessionJsonController` → `JwtAuthService::me` |
| Contexto de sesión y permisos | `resources/js/react/contexts/SessionContext.tsx` |
| Componentes base | `resources/js/react/components/ui/` |
| Tokens de diseño | `resources/css/design-system/tokens.css` |
| Estilos de componentes | `resources/css/design-system/components.css` |

## Usar una isla desde Blade

El entry solo se carga en las vistas que lo piden:

```blade
@push('react-entry')
    @viteReactRefresh
    @vite('resources/js/react/index.tsx')
@endpush

<div data-react-island="nombre" data-react-props="{{ json_encode($props) }}"></div>
```

Antes de usarla, registrar el componente en `islands/registry.ts`. `data-react-props` debe
ser un objeto JSON; si no lo es, la isla recibe props vacías y se registra un aviso en consola.

## Reglas

- **Autorización:** el servidor decide. `can(permiso)` de `useSession()` solo oculta acciones.
- **Sin lógica de negocio en React:** las consultas y reglas siguen en los servicios de Laravel.
- **Marca por restaurante:** los tokens `--ds-*` referencian `--conurbania-*`, que el layout inyecta
  desde la configuración del local. No definir colores de marca fijos.
- **Errores:** `request()` lanza `HttpError` con `kind` (`unauthenticated`, `csrf`, `forbidden`,
  `validation`, `conflict`, `server`, `network`). Un `ErrorBoundary` aísla cada isla.
- **Estilos:** solo tokens `--ds-*`; sin estilos inline ni colores literales en componentes.

## Tests

- `npx vitest run`: componentes, cliente HTTP y montaje de islas.
- `npx tsc --noEmit`: tipos.
- `npm run build`: build de producción.
- `php artisan test`: backend, incluida la sesión JSON.
