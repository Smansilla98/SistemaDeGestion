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
