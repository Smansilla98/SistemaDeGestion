# Checklist de publicación — Conurbania (`com.conurbania.app`)

Antes de cada build de tienda (`eas build --profile conurbania`) y del primer `conurbania-preview` de la v2.

## Identidad y configuración
- [ ] `APP_VARIANT=conurbania`, `APP_ENV=production`; `npm run config:check` en verde.
- [ ] Paquete/bundle `com.conurbania.app` (app publicada: no cambiar) y `version` de `app.config.ts` subida respecto de la publicada; `versionCode` lo incrementa EAS (`autoIncrement`).
- [ ] URL de API `https` de producción (registro de marcas o `EXPO_PUBLIC_API_URL`).
- [ ] projectId de EAS de Conurbania (`8079310e-…`) en `extra.eas.projectId`.
- [ ] Ramas de cliente: marca, paleta y `DEMO_ENTRY` apagado tras mergear.

## Push (Android)
- [ ] `GOOGLE_SERVICES_JSON` (variable de archivo de EAS) cargada en los entornos `preview` y `production`.
- [ ] Clave de cuenta de servicio FCM V1 cargada en `eas credentials` (Android → `com.conurbania.app`).
- [ ] Prueba: mozo pide, cocina marca LISTO → llega "Pedido listo" y al tocarla abre el pedido (también con la app cerrada).

## Backend
- [ ] `php artisan migrate` (la v2 no agrega migraciones; ver cambios de API aditivos en el informe de la rama).
- [ ] `MOBILE_MIN_APP_VERSION` vacío hasta que la v2 esté en la tienda; después, subirlo para forzar la actualización de la app vieja si hace falta.
- [ ] Licencias de módulos (radio, contactos, talleres) activas para la organización.

## Calidad
- [ ] `npm run check` (tsc + eslint + jest) y `APP_VARIANT=conurbania npx expo export --platform android` OK.
- [ ] e2e de API contra staging (`scripts/e2e/*.ts`) en verde.
- [ ] Flujos Maestro (`.maestro/`) en un emulador con el build preview: login, pedido, cocina, offline.
- [ ] Prueba manual en teléfono y tablet (horizontal y vertical), tema claro/oscuro y texto grande del sistema.
- [ ] TalkBack: todos los botones con nombre; tarjetas sin botones anidados; banner offline anunciado.

## Ficha de Play Store
- [ ] Capturas de teléfono y tablet de 7"/10" (salón, pedido, cocina, caja, talleres).
- [ ] Descripción corta/larga, ícono 512 px, gráfico destacado 1024×500.
- [ ] Política de privacidad (URL) y formulario de Seguridad de los datos: credenciales (usuario/contraseña), token de push, sin ubicación ni contactos del teléfono; datos cifrados en tránsito.
- [ ] Cuenta de prueba para revisión (usuario/contraseña de demo con permisos acotados).
- [ ] Clasificación de contenido y público objetivo (uso interno/profesional).
- [ ] Track interno → cerrado → producción con lanzamiento escalonado; crash-free > 99,5 % en beta.
