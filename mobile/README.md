# App móvil de Patuka (Expo) — v2.0.0

App nativa Android/iOS (también para tablet) que usa la API JWT de Laravel (`/api`) de Patuka Espacio Cultural.

Es la app v2 de la rama Conurbania adaptada a Patuka:

- **Identidad:** nombre "Patuka", paquete `com.patuka.app`, slug y scheme `patuka`, owner `smansilla`.
- **Diseño:** íconos de `assets/patuka/`, tema monocromo (mismos tonos que la web) y tipografía Lato.
- **Módulos:** núcleo (mesas, pedidos, cocina, caja, venta rápida, stock, productos, catálogo, resumen, reportes, usuarios, administración) y comunidad (talleres, agenda, contactos y formularios). No incluye radio.

`APP_VARIANT=patuka` es **obligatorio y no tiene valor por defecto**. Sin esa variable, o con otro valor, la app no arranca ni compila.

Documentación: `docs/ARCHITECTURE.md`, `docs/IMPLEMENTATION_PLAN.md` (§11.3 Patuka), `docs/STORE_CHECKLIST.md`
y `../docs/PATUKA.md` (sección App).

## Desarrollo

```bash
npm install
cp .env.example .env          # APP_VARIANT=patuka, APP_ENV, EXPO_PUBLIC_API_URL, EAS_PROJECT_ID
```

Con el backend corriendo en tu máquina (`php artisan serve --host=0.0.0.0 --port=8000`), desde un teléfono
en la misma red usá la IP de la PC:

```bash
APP_VARIANT=patuka EXPO_PUBLIC_API_URL=http://192.168.0.10:8000/api npx expo start
# o
npm run start:patuka
```

En desarrollo, si no definís `EXPO_PUBLIC_API_URL`, se usa `http://127.0.0.1:8000/api`. Esa URL sirve para el
emulador de iOS, o para Android con `adb reverse tcp:8000 tcp:8000`.

En producción la URL es `https://patuka.up.railway.app/api`. Sale del registro de marca
(`src/core/brand/brands.ts`), que es el único lugar con URLs productivas. Fuera de desarrollo la URL tiene que
ser `https`. `staging` no tiene URL fija: hay que pasar `EXPO_PUBLIC_API_URL`.

Las dependencias nativas se instalan siempre con la variante, porque la config la exige:
`APP_VARIANT=patuka npx expo install <paquete>`.

Seguridad: los tokens JWT se guardan solo en SecureStore (`src/core/session/secureTokenStore.ts`). El repo no
guarda secretos: `google-services.json`, `.env` y las credenciales de firma están en `.gitignore`.

## EAS (proyecto y builds)

La primera vez, una sola, con la cuenta de Expo `smansilla`:

```bash
cd mobile
APP_VARIANT=patuka npx eas-cli@latest init      # crea el proyecto «patuka» y muestra su ID
```

Ese ID se guarda como **`EAS_PROJECT_ID`** en dos lugares:

- En `.env`, para desarrollo local.
- En EAS: `npx eas-cli@latest env:create --name EAS_PROJECT_ID --value <id> --environment production` (y en `preview`).

Por compatibilidad con la app v1 también se acepta `EAS_PROJECT_ID_PATUKA`. Sin projectId la app funciona,
pero no puede registrar el celular para recibir push.

| Perfil | Qué genera |
|---|---|
| `patuka-development` | Development build (distribución interna, API de desarrollo o `EXPO_PUBLIC_API_URL`) |
| `patuka-preview` | APK para probar, con la API de producción |
| `patuka` | AAB para Play Store, con la API de producción y `autoIncrement` del versionCode |
| `development` / `preview` / `production` | Alias de los tres anteriores |

Ningún perfil apunta a otra marca: `npm run config:check` lo verifica.

```bash
APP_VARIANT=patuka npx eas-cli@latest build --profile patuka-preview --platform android   # APK
APP_VARIANT=patuka npx eas-cli@latest build --profile patuka --platform android           # tienda
```

## Push con Firebase (`com.patuka.app`)

El backend manda los push por Expo (`app/Jobs/SendExpoPushNotification.php`). Cada push lleva `data.order_id`
(pedido listo) o `data.url` (una ruta de la web). Al tocar la notificación, la app traduce eso a su pantalla con
`src/features/notifications/routes.ts`, también con la app cerrada.

El token se obtiene con el projectId de EAS y se registra en `POST /devices`. En Android el canal es `default`,
con importancia alta.

Para que el push llegue a Android hace falta Firebase (FCM V1):

1. En [console.firebase.google.com](https://console.firebase.google.com), crear un proyecto (o usar uno existente)
   y agregarle una app Android con el paquete **`com.patuka.app`**.
2. Descargar `google-services.json` y subirlo a EAS como variable de tipo archivo, una por entorno:
   `npx eas-cli@latest env:create --name GOOGLE_SERVICES_JSON --type file --value ./google-services.json --visibility secret --environment preview`
   (repetir con `--environment production`). En local alcanza con dejarlo en `mobile/google-services.json`, que
   git ignora. `app.config.ts` toma el archivo de `GOOGLE_SERVICES_JSON` o de esa ruta (`android.googleServicesFile`).
   Sin él la app funciona, pero Android no recibe push.
3. En Firebase, ir a *Configuración del proyecto → Cuentas de servicio → Generar nueva clave privada* (JSON).
   Cargar esa clave en EAS con `npx eas-cli@latest credentials` → Android → `com.patuka.app` →
   *FCM V1 service account key*.
4. Para iOS: `npx eas-cli@latest credentials` → iOS → *Push Notifications key*.
5. Hacer un build nuevo (`patuka-preview`). Para probar: iniciar sesión como mozo, pedir algo y marcarlo LISTO
   desde cocina. Tiene que llegar "Pedido listo", y al tocarlo se abre el pedido.

## Qué contrato de backend usa

Los contratos opcionales están en `brand.backendFeatures`:

- `idempotency.header` (`Idempotency-Key`)
- `orders.payments`
- `orders.quick` (venta rápida)
- `orders.lockVersion`
- `tables.account` (cuenta y cierre de mesa)

**No incluye `print`**: Patuka no tiene impresión por API, así que la app no muestra "Imprimir comanda",
"Imprimir cuenta" ni "Imprimir ticket del ítem".

Otras diferencias con Conurbania:

- El conteo de stock pide `stock.reset`, igual que la puesta a punto. En Patuka el MOZO tiene `stock.write`.
- Los medios de cobro son los de `PaymentMethodConfiguration::types()`, sin Mercado Pago.

## Pruebas contra el backend real (e2e de API)

`scripts/e2e/*.ts` ejercitan los mismos servicios de la app contra un backend Laravel real, sin React Native:

```bash
# desde la raíz del repo, con la base de pruebas migrada y sembrada y `php artisan serve --port=8799`
cd mobile && API_URL=http://127.0.0.1:8799/api npx tsx scripts/e2e/e5-caja.ts
```

Los de comunidad (`c2-contactos.ts` y `c3-talleres.ts`) necesitan además el seed
`scripts/e2e/seed-comunidad.php`:
`php artisan tinker --execute="$(sed 1d mobile/scripts/e2e/seed-comunidad.php)"`.

## E2E de UI (Maestro)

Los flujos de `.maestro/` cubren login, pedido, cocina y pedido sin conexión. Se corren con `maestro test .maestro`
contra un build de desarrollo o preview instalado en un emulador Android, con el backend sembrado. Usan los
`testID` de las pantallas. El flujo de modo avión solo funciona en Android.

## Versión mínima

`GET /api/health` devuelve `min_app_version`, que sale de la variable `MOBILE_MIN_APP_VERSION` del backend. Si la
versión de la app (`version` en `app.config.ts`, hoy `2.0.0`) es menor, la app muestra "Hay que actualizar la app"
con el enlace a la tienda. Si la variable está vacía, no hay mínimo. Para publicar, seguir `docs/STORE_CHECKLIST.md`.

## Verificación

```bash
npm run check          # tsc + eslint + jest
npm run config:check   # expo config de Patuka (nombre, bundle, URL, projectId), fallas sin variante y perfiles de eas.json
APP_VARIANT=patuka APP_ENV=production npx expo export --platform android   # bundle de producción
```

Si `tsc` marca rutas que no existen, borrá `.expo/types`: se regenera al correr `expo start` o `expo export`.
