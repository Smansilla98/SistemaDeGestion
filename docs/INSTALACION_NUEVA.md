# Instalación nueva (cliente desde cero)

Cada instalación se define con un perfil en `profiles/<nombre>.php`. El núcleo es el mismo; lo que cambia es el perfil y el `.env`.

## Pasos

1. Copiar `profiles/_plantilla.php` a `profiles/<nombre>.php` y completar marca, paleta, módulos, datos legales y tipo de organización (`kind`).
2. En el `.env` de la instalación: `INSTALL_PROFILE=<nombre>`. Ajustar la base de datos y `APP_URL`.
3. `php artisan migrate` (sin seeders: no cargan datos de demo).
4. `php artisan app:install --admin-usuario=... --admin-email=...`. La clave se pide sin mostrarla, o se pasa con `--admin-clave`.
5. Para una instalación de cliente, `DEMO_ENTRY_ENABLED=false` y `APP_LANDING_ENABLED=false` (o los valores del perfil).

## Qué define el perfil

| Clave | Uso |
|---|---|
| `kind` | Tipo de organización: `RESTAURANTE`, `ESPACIO_CULTURAL`, `ESCUELA`, `MERCADO`, `NODO_AGROECOLOGICO`, `EVENTOS`, `OTRO`. |
| `brand.*` | Nombre, frase, línea de módulos, logo y paleta por defecto. |
| `landing`, `demo_entry` | Portada pública y entrada demo. |
| `modules.enabled` | Módulos que quedan habilitados al crear la organización. Las claves salen de `config/sellable_modules.php`. |
| `legal.*` | Desarrollador, correo de contacto y paquete para la política de privacidad. |
| `quote.from` | Firma del presupuesto comercial. |

## Precedencia

`.env` > perfil > valor por defecto del código. Si una variable de entorno está definida, gana sobre el perfil.

## Qué todavía no es configurable

- Los nombres de los módulos y sus precios siguen en `config/sellable_modules.php`.
- Los roles y permisos siguen en `config/permissions.php` y `config/rbac.php`.
- Los comandos de mantenimiento propios de un cliente (por ejemplo `conurbania:repair`) viven en el código.

## Alta por pantalla (sin consola)

Con la base vacía, `/` lleva a `/alta`: se elige el tipo de negocio (cada plantilla de `profiles/` que no empieza con `_`), se completa el administrador y se crea la instalación. Cuando ya hay datos, `/alta` responde 404.

## Campos personalizados de la plantilla

Una plantilla puede declarar `campos` por entidad (`producto`, `cliente`, ...). Al crear la instalación quedan como campos de ámbito PLANTILLA, y el cliente puede agregar o ajustar los suyos (ámbito INSTALACION), que pisan a los de la plantilla si comparten clave. Tipos: `texto`, `numero`, `fecha`, `booleano`, `lista`. Ejemplo: `profiles/lenceria.php`.

Motor: `App\Services\Campos\CamposService`. Tablas: `campo_definiciones` y `campo_valores`.
