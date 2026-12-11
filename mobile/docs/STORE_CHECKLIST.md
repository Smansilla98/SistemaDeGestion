# Checklist de publicación: Patuka (`com.patuka.app`)

Revisar antes de cada build de tienda (`eas build --profile patuka`) y antes del primer `patuka-preview` de la v2.

## Identidad y configuración
- [ ] Variables `APP_VARIANT=patuka` y `APP_ENV=production`, y `npm run config:check` en verde (también verifica que ningún perfil de `eas.json` apunte a otra marca).
- [ ] Paquete y bundle `com.patuka.app`. La `version` de `app.config.ts` (hoy 2.0.0) tiene que ser mayor que la publicada; el `versionCode` lo sube EAS (`autoIncrement`).
- [ ] URL de API `https://patuka.up.railway.app/api` (sale del registro de marca; no pasar `EXPO_PUBLIC_API_URL` en tienda).
- [ ] `EAS_PROJECT_ID` cargado en EAS (`eas init` con la cuenta `smansilla`). Comprobar que `extra.eas.projectId` lo muestre.
- [ ] Ícono, ícono adaptativo y splash de `assets/patuka/` revisados en un teléfono real (fondo negro).
- [ ] Web de Patuka: marca, paleta y `DEMO_ENTRY_ENABLED=false` en Railway.

## Push (Android)
- [ ] App Android `com.patuka.app` creada en Firebase.
- [ ] Variable de archivo `GOOGLE_SERVICES_JSON` cargada en EAS en los entornos `preview` y `production`.
- [ ] Clave de cuenta de servicio FCM V1 cargada en `eas credentials` (Android → `com.patuka.app`).
- [ ] Prueba de punta a punta: el mozo pide, cocina marca LISTO, llega "Pedido listo" y al tocarla se abre el pedido (también con la app cerrada).
- [ ] Prueba de comunidad: una inscripción o una clase suspendida llega como push y abre Talleres o la Agenda.

## Backend (Railway)
- [ ] `php artisan migrate` aplica las 4 migraciones nuevas: `payment_method` en `cash_movements`, `cash_session_counts`, `idempotency_keys` y `tendered_amount` en `payments`. Todas son aditivas y con guardas.
- [ ] `MOBILE_MIN_APP_VERSION` vacía hasta que la v2 esté en la tienda. Después, subirla a `2.0.0` si hace falta forzar la actualización de la v1.
- [ ] `API_REGISTER_ENABLED=false` (o sin definir).
- [ ] Licencias de módulos activas para la organización: talleres, contactos, caja, etc.

## Calidad
- [ ] `npm run check` (tsc + eslint + jest) y `APP_VARIANT=patuka APP_ENV=production npx expo export --platform android` sin errores.
- [ ] e2e de API (`scripts/e2e/*.ts`) en verde contra un backend local o de pruebas.
- [ ] Flujos Maestro (`.maestro/`) en un emulador con el build preview: login, pedido, cocina y sin conexión.
- [ ] Prueba manual en teléfono y en tablet (horizontal y vertical), con tema claro y oscuro y con el texto grande del sistema. Lato tiene que verse en títulos y botones.
- [ ] TalkBack: todos los botones tienen nombre, las tarjetas no tienen botones anidados y el banner de sin conexión se anuncia.

## Ficha de Play Store
- [ ] Capturas de teléfono y de tablet de 7" y 10": salón, pedido, cocina, caja, talleres y agenda.
- [ ] Descripción corta y larga, ícono de 512 px y gráfico destacado de 1024×500 (monocromo, como la marca).
- [ ] URL de la política de privacidad y formulario de Seguridad de los datos. Se recolectan: credenciales (usuario y contraseña) y token de push. No se recolectan ubicación ni contactos del teléfono. Los datos van cifrados en tránsito.
- [ ] Cuenta de prueba para la revisión: usuario y contraseña de demo con permisos acotados.
- [ ] Clasificación de contenido y público objetivo: uso interno del espacio.
- [ ] Publicar en track interno, después cerrado y al final producción con lanzamiento escalonado. Objetivo: más de 99,5 % de sesiones sin fallos en beta.
