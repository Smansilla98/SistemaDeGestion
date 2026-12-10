# App móvil (Expo) — v2 white-label

App nativa Android/iOS (tablet incluida) que consume la API JWT de Laravel (`/api`).
Una sola base de código, varias marcas: la variante se elige con `APP_VARIANT`
(`conurbania`, `patuka`, `base`). **Sin `APP_VARIANT` la app no arranca ni compila.**

Documentación: `docs/ARCHITECTURE.md`, `docs/IMPLEMENTATION_PLAN.md`, `docs/LEGACY_APP_INVENTORY.md`.

## Desarrollo

```bash
npm install
cp .env.example .env          # opcional: APP_VARIANT / APP_ENV / EXPO_PUBLIC_API_URL
```

Con el backend corriendo en tu máquina (`php artisan serve --host=0.0.0.0 --port=8000`),
desde un teléfono en la misma red usá la IP de la PC:

```bash
# Conurbania
APP_VARIANT=conurbania EXPO_PUBLIC_API_URL=http://192.168.0.10:8000/api npx expo start
# Patuka
APP_VARIANT=patuka EXPO_PUBLIC_API_URL=http://192.168.0.10:8000/api npx expo start
# Base (genérica)
APP_VARIANT=base EXPO_PUBLIC_API_URL=http://192.168.0.10:8000/api npx expo start
```

Atajos: `npm run start:conurbania`, `npm run start:patuka`, `npm run start:base`
(en desarrollo, sin `EXPO_PUBLIC_API_URL` usan `http://127.0.0.1:8000/api`, que sirve para el emulador iOS
o Android con `adb reverse tcp:8000 tcp:8000`).

Fuera de desarrollo (`APP_ENV=staging|production`) la URL sale del registro de marcas
(`src/core/brand/brands.ts`) o de `EXPO_PUBLIC_API_URL`, y tiene que ser `https`.

Notas: en Expo Go de Android no hay push remoto (se omite el registro sin error); para probar push
usá un development build (`eas build --profile conurbania-development`).

Instalar dependencias nativas siempre con la variante (la config la exige):
`APP_VARIANT=conurbania npx expo install <paquete>`.

## Push con Firebase (Conurbania, `com.conurbania.app`)

El backend manda los push por Expo (`https://exp.host/--/api/v2/push/send`, `app/Jobs/SendExpoPushNotification.php`)
con `data.order_id` (pedido listo) o `data.url` (ruta de la web); la app traduce eso a su pantalla
(`src/features/notifications/routes.ts`) al tocar la notificación, también con la app cerrada.
El token se obtiene con el projectId de EAS de la marca y se registra en `POST /devices`.
En Android el canal es `default` (importancia alta; lo crea la app y lo declara el plugin `expo-notifications`).

Para que llegue a Android hace falta Firebase (FCM V1):

1. En [console.firebase.google.com](https://console.firebase.google.com) crear (o usar) un proyecto y agregar una app
   Android con el paquete **`com.conurbania.app`**.
2. Descargar `google-services.json` y subirlo a EAS como variable de tipo archivo (una por entorno que uses):
   `npx eas-cli@latest env:create --name GOOGLE_SERVICES_JSON --type file --value ./google-services.json --visibility secret --environment preview`
   (y `--environment production` para el build de tienda). En local alcanza con dejarlo en
   `mobile/google-services.json`, que git ignora. `app.config.ts` lo toma de `GOOGLE_SERVICES_JSON` o de ese archivo
   (`android.googleServicesFile`); sin él la app funciona pero Android no recibe push.
3. Firebase → Configuración del proyecto → Cuentas de servicio → *Generar nueva clave privada* (JSON) y cargarla en
   `npx eas-cli@latest credentials` → Android → `com.conurbania.app` → *FCM V1 service account key*.
4. iOS: `npx eas-cli@latest credentials` → iOS → *Push Notifications key*.
5. Build nuevo (`eas build --platform android --profile conurbania-preview`). Para probar: iniciar sesión como mozo,
   pedir algo, marcarlo LISTO desde cocina: llega "Pedido listo" y al tocarlo abre el pedido.

## Pruebas contra el backend real (e2e de API)

`scripts/e2e/*.ts` ejercitan los mismos servicios de la app contra un backend Laravel real (sin RN):

```bash
# desde la raíz del repo, con la base de pruebas migrada y sembrada y `php artisan serve --port=8799`
cd mobile && API_URL=http://127.0.0.1:8799/api npx tsx scripts/e2e/e5-caja.ts
```

Los de comunidad (`c1c2-radio-contactos.ts`, `c3-talleres.ts`) necesitan además el seed
`scripts/e2e/seed-comunidad.php` (`php artisan tinker --execute="$(sed 1d mobile/scripts/e2e/seed-comunidad.php)"`).

## E2E de UI (Maestro)

Los flujos de `.maestro/` (login, pedido, cocina y pedido sin conexión) se corren contra un build de
desarrollo o preview instalado en un emulador Android, con el backend sembrado:
`maestro test .maestro`. Usan los `testID` de las pantallas. El de modo avión sólo funciona en Android.

## Versión mínima (B12)

`GET /api/health` devuelve `min_app_version` (variable `MOBILE_MIN_APP_VERSION` del backend). Si la versión de
la app (`version` de `app.config.ts`) es menor, la app muestra "Hay que actualizar la app" con el enlace a la tienda.
Vacío = sin mínimo. Checklist de publicación: `docs/STORE_CHECKLIST.md`.

## Verificación

```bash
npm run check          # tsc + eslint + jest
npm run config:check   # expo config de cada variante: nombre, bundle, URL, projectId y fallas sin variante
```

## Builds (EAS)

| Variante | Perfiles |
|---|---|
| Conurbania | `conurbania-development`, `conurbania-preview` (APK staging), `conurbania` (AAB producción), `conurbania-apk` |
| Patuka | `patuka-preview`, `patuka` (requiere `EAS_PROJECT_ID_PATUKA`) |
| Base | `base-development` |

Los nombres viejos `development` / `preview` / `production` / `production-apk` siguen existiendo como alias
de los perfiles de Conurbania. Identidad de Conurbania: `com.conurbania.app` (app publicada: no cambiar).

```bash
eas build --platform android --profile conurbania
```
