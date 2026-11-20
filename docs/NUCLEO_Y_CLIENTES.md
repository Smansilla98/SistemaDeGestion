# Núcleo y clientes: límite y plan de separación

Objetivo: un núcleo versionado (dominio, módulos, API, panel de instalación) del que salen las instalaciones de cada cliente (bar, centro cultural, escuela, mercado) con su perfil, su marca y su configuración. Este documento fija el límite y los pasos. La separación en paquetes y repos todavía no se hizo.

## Qué es núcleo

Código que se comparte entre todas las instalaciones:

- `app/Models`, `app/Services`, `app/Domain`, `app/Core`: dominio y servicios.
- `app/Http/Controllers` de los módulos de `config/sellable_modules.php`.
- `app/Support/Branding.php`, `InstallationSettings.php`, `CommercialQuote.php`: leen la configuración, no tienen marca fija.
- `config/` salvo `install.php` y los perfiles.
- `database/migrations` del núcleo.
- `resources/views` de los módulos y layouts, sin marca fija.
- Panel de instalación (`app/Http/Controllers/Instalacion`, `resources/views/instalacion`).

## Qué es de cada cliente

- `profiles/<cliente>.php`: marca, paleta, módulos habilitados, datos legales.
- `.env` de la instalación: base, `APP_URL`, `INSTALL_PROFILE`, claves.
- Assets: logo y favicons en `public/`.
- Código propio de un cliente: comandos de mantenimiento (`ConurbaniaRepairIntegrity`), tests end-to-end de un cliente, documentación de un cliente.

## Inventario actual (ramas de cliente contra main)

Relevado el 19/11/2026 sobre `restaurante-laravel`:

| Rama | Archivos vs main | Qué habría que mover al núcleo |
|---|---|---|
| Conurbania | 73 (+450 / -235) | Pago por medio en caja (`CashRegisterService`, `CashMovement`, migración); gate de demo; `isOptIn()` de módulos comunitarios |
| Patuka | 189 (+12666 / -1183) | Módulos Comunidad, Diseño, Guía, Talleres, Eventos con vendedores, Menús especiales; registro con aprobación de cuentas; editor gráfico `resources/opendesign/` |

Dos cosas a revisar antes de cualquier merge: Patuka borra `DetectMobile`, `MobileDashboardController` y `landing.blade.php` de main, y ambas ramas tocan los mismos archivos de marca (`Branding.php`, `config/app.php`, `layouts/app.blade.php`), con valores distintos.

## Pasos

1. **Congelar main como núcleo.** Ya está: el perfil, el panel de instalación y el alta limpia viven en la rama `config-por-entorno`. Falta mergearla a main después de correr la suite con base de test.
2. **Base de test separada.** Hecho: la base `nucleo` corre en su propio contenedor (ver sección abajo). Los 210 tests pasan.
3. **Migrar las ramas de cliente a perfil.** Para Conurbania y Patuka: mover marca y paleta a `profiles/`, y los cambios de dominio que sirven a todos a main. Cada cambio que pasa a main se prueba en la base de test. Después la rama de cliente queda con solo perfil, assets y código propio.
4. **Paquete del núcleo.** Recién cuando el paso 3 esté hecho: extraer el núcleo a un paquete Composer privado, con tags semver (`v1.0.0`), y que cada cliente lo requiera. Se decide el nombre del paquete y el vendor.
5. **Repos de cliente.** Un repo por cliente con `composer.json` que requiere el núcleo, perfil, assets y código propio. Para la app móvil, un repo o perfil de EAS por cliente, porque cada uno tiene su bundle id y su ficha en tiendas.
6. **Demo "Al Toque".** Repo propio del producto, con su perfil.

## Qué necesita confirmación antes de hacer

- Crear repos nuevos en GitHub y empujar a ellos (acción visible hacia afuera).
- Nombre y vendor del paquete del núcleo.
- Si las ramas `Conurbania` y `Patuka` se reconstruyen desde main, o se mantienen como están hasta migrarlas.
- Si la app móvil va en un solo repo con perfiles de EAS o en un repo por cliente.

## Base de test del núcleo

Los tests corren contra un MySQL propio, separado del servidor de otros proyectos (el del puerto 3306 es de DCAC y no se toca).

- Contenedor: `nucleo-mysql` (`mysql:8.0`), publicado en `127.0.0.1:3307`, base `nucleo`.
- Credenciales: en `.env.testing` (ignorado por git). Laravel lo lee cuando `APP_ENV=testing`.
- Para recrearlo: `docker run -d --name nucleo-mysql -p 127.0.0.1:3307:3306 -e MYSQL_ROOT_PASSWORD=... -e MYSQL_DATABASE=nucleo -e MYSQL_USER=nucleo -e MYSQL_PASSWORD=... mysql:8.0`, y copiar la clave de usuario a `.env.testing`.
- Correr todo: `php artisan test`. Último resultado: 210 tests, 1559 aserciones, todos pasando.
