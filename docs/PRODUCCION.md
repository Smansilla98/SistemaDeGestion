# Checklist de producción

Antes de exponer una instalación:

## Entorno (.env)

- `APP_ENV=production` y `APP_DEBUG=false`.
- `APP_KEY` generado y guardado fuera del repo.
- `INSTALL_TOKEN` con un valor largo y aleatorio. Sin él, `/alta` no está disponible en producción. Una vez creada la instalación, borrarlo.
- `DEMO_LOGIN_ENABLED=false` (es el default; no activarlo).
- `DEMO_ENTRY_ENABLED=false` para clientes.
- `ALLOW_DEMO_SEED` sin definir. `DatabaseSeeder` no corre en producción sin esa variable.
- `INSTALL_PROFILE` apuntando a la plantilla del cliente.
- Base de datos, correo y cola configurados. Las credenciales nunca en el repo.

## Alta de la instalación

1. Base vacía, `INSTALL_TOKEN` definido.
2. Abrir `/alta`, ingresar el token, elegir la plantilla y crear el administrador.
3. Desde el panel de Instalación (`/instalacion`), revisar marca, paleta, datos legales y módulos.
4. Quitar `INSTALL_TOKEN` del entorno.

## Verificación

- `php artisan test` en verde contra una base de test separada (nunca contra la base de producción).
- `php artisan route:list` sin rutas de prueba.
- Copia de seguridad programada (`backup:database`) y prueba de restauración.

## Pendiente

- Migraciones sobre una base con datos reales: validar en un entorno de staging antes de cada despliegue.
- Pipeline de CI que corra la suite en cada push.
