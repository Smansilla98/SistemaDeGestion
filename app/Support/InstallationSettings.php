<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ajustes de la instalación que se editan desde el panel de superadmin.
 *
 * Precedencia: variable de entorno > ajuste guardado en el panel > perfil (profiles/*.php) > código.
 * Si una variable de entorno fija un campo, el panel lo muestra bloqueado para no contradecir el .env.
 */
final class InstallationSettings
{
    public const TABLA = 'ajustes_instalacion';

    public const EVENTO_AUDITORIA = 'instalacion.actualizada';

    private const CLAVE_CACHE = 'instalacion.ajustes';

    /**
     * Campos editables. "regla" valida el valor que llega del formulario; "destinos" dice qué claves
     * de config() cambian y qué variable de entorno, si existe, las fija.
     *
     * @var array<string, array{label: string, grupo: string, tipo: string, regla: list<string>, destinos: array<string, string|null>}>
     */
    public const CAMPOS = [
        'brand.name' => [
            'label' => 'Nombre de la organización',
            'grupo' => 'Marca',
            'tipo' => 'texto',
            'regla' => ['required', 'string', 'max:80'],
            'destinos' => ['app.brand.name' => 'APP_BRAND_NAME', 'app.name' => 'APP_NAME', 'install.brand.name' => null],
        ],
        'brand.tagline' => [
            'label' => 'Frase corta (login y portada)',
            'grupo' => 'Marca',
            'tipo' => 'texto',
            'regla' => ['required', 'string', 'max:160'],
            'destinos' => ['app.brand.tagline' => 'APP_BRAND_TAGLINE', 'install.brand.tagline' => null],
        ],
        'brand.modules' => [
            'label' => 'Línea de módulos (login y pie)',
            'grupo' => 'Marca',
            'tipo' => 'texto',
            'regla' => ['nullable', 'string', 'max:200'],
            'destinos' => ['app.brand.modules' => 'APP_BRAND_MODULES', 'install.brand.modules' => null],
        ],
        'brand.palette.primary' => [
            'label' => 'Color principal',
            'grupo' => 'Paleta',
            'tipo' => 'color',
            'regla' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'destinos' => ['app.brand.palette.primary' => 'APP_BRAND_PRIMARY', 'install.brand.palette.primary' => null],
        ],
        'brand.palette.secondary' => [
            'label' => 'Color secundario',
            'grupo' => 'Paleta',
            'tipo' => 'color',
            'regla' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'destinos' => ['app.brand.palette.secondary' => 'APP_BRAND_SECONDARY', 'install.brand.palette.secondary' => null],
        ],
        'brand.palette.accent' => [
            'label' => 'Color de acento',
            'grupo' => 'Paleta',
            'tipo' => 'color',
            'regla' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'destinos' => ['app.brand.palette.accent' => 'APP_BRAND_ACCENT', 'install.brand.palette.accent' => null],
        ],
        'landing' => [
            'label' => 'Portada pública en /',
            'grupo' => 'Portada y acceso',
            'tipo' => 'bool',
            'regla' => ['boolean'],
            'destinos' => ['app.landing' => 'APP_LANDING_ENABLED', 'install.landing' => null],
        ],
        'demo_entry' => [
            'label' => 'Entrada demo para admin y superadmin',
            'grupo' => 'Portada y acceso',
            'tipo' => 'bool',
            'regla' => ['boolean'],
            'destinos' => ['app.demo_entry' => 'DEMO_ENTRY_ENABLED', 'install.demo_entry' => null],
        ],
        'modules.enabled' => [
            'label' => 'Módulos que quedan encendidos en organizaciones nuevas',
            'grupo' => 'Módulos',
            'tipo' => 'modulos',
            'regla' => ['array'],
            'destinos' => ['install.modules.enabled' => null],
        ],
        'legal.developer' => [
            'label' => 'Responsable del desarrollo (política de privacidad)',
            'grupo' => 'Datos legales',
            'tipo' => 'texto',
            'regla' => ['required', 'string', 'max:120'],
            'destinos' => ['app.legal.developer' => null],
        ],
        'legal.contact_email' => [
            'label' => 'Correo de contacto (política de privacidad)',
            'grupo' => 'Datos legales',
            'tipo' => 'email',
            'regla' => ['required', 'email', 'max:255'],
            'destinos' => ['app.legal.contact_email' => null],
        ],
        'legal.package_name' => [
            'label' => 'Paquete de la app móvil (política de privacidad)',
            'grupo' => 'Datos legales',
            'tipo' => 'texto',
            'regla' => ['nullable', 'string', 'max:120'],
            'destinos' => ['app.legal.package_name' => null],
        ],
        'quote.from' => [
            'label' => 'Firma del presupuesto comercial',
            'grupo' => 'Presupuesto',
            'tipo' => 'texto',
            'regla' => ['required', 'string', 'max:160'],
            'destinos' => ['install.quote.from' => null],
        ],
    ];

    /**
     * Aplica los ajustes guardados sobre la configuración en memoria. Se llama al arrancar la app.
     */
    public static function aplicar(): void
    {
        foreach (self::cargados() as $campo => $valor) {
            if (! isset(self::CAMPOS[$campo])) {
                continue;
            }

            foreach (self::CAMPOS[$campo]['destinos'] as $ruta => $variableEntorno) {
                if ($variableEntorno !== null && self::fijadoPorEntorno($campo, $variableEntorno)) {
                    continue;
                }
                config()->set($ruta, $valor);
            }
        }
    }

    /**
     * Valores efectivos actuales (lo que la app usa ahora), por campo.
     *
     * @return array<string, mixed>
     */
    public static function efectivos(): array
    {
        $valores = [];
        foreach (self::CAMPOS as $campo => $definicion) {
            $ruta = array_key_first($definicion['destinos']);
            $valores[$campo] = config($ruta);
        }

        return $valores;
    }

    /**
     * Campos fijados por su variable de entorno principal (la del primer destino). Se muestran bloqueados en el panel.
     *
     * @return array<string, string> campo => variable de entorno que lo fija
     */
    public static function bloqueados(): array
    {
        $bloqueados = [];
        foreach (self::CAMPOS as $campo => $definicion) {
            $variable = reset($definicion['destinos']);
            if (is_string($variable) && self::variableDefinida($variable)) {
                $bloqueados[$campo] = $variable;
            }
        }

        return $bloqueados;
    }

    /**
     * Guarda los campos indicados y devuelve los que cambiaron: campo => [anterior, nuevo].
     *
     * @param  array<string, mixed>  $valores
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function guardar(array $valores, ?int $usuarioId): array
    {
        $antes = self::efectivos();
        $ahora = now();

        $filas = [];
        foreach ($valores as $campo => $valor) {
            if (! isset(self::CAMPOS[$campo])) {
                continue;
            }
            $filas[] = [
                'campo' => $campo,
                'valor' => json_encode($valor, JSON_UNESCAPED_UNICODE),
                'updated_by' => $usuarioId,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        if ($filas !== []) {
            DB::table(self::TABLA)->upsert($filas, ['campo'], ['valor', 'updated_by', 'updated_at']);
        }

        Cache::forget(self::CLAVE_CACHE);
        foreach (self::cargados() as $campo => $valor) {
            // Los campos guardados se aplican de nuevo sobre la configuración de esta request.
            foreach (self::CAMPOS[$campo]['destinos'] ?? [] as $ruta => $variableEntorno) {
                if ($variableEntorno === null || ! self::fijadoPorEntorno($campo, $variableEntorno)) {
                    config()->set($ruta, $valor);
                }
            }
        }

        $despues = self::efectivos();
        $cambios = [];
        foreach (array_keys($valores) as $campo) {
            if (isset(self::CAMPOS[$campo]) && $antes[$campo] !== $despues[$campo]) {
                $cambios[$campo] = [$antes[$campo], $despues[$campo]];
            }
        }

        return $cambios;
    }

    /**
     * Ajustes guardados, por campo. Vacío si la tabla todavía no existe.
     *
     * @return array<string, mixed>
     */
    public static function cargados(): array
    {
        try {
            return Cache::rememberForever(self::CLAVE_CACHE, function (): array {
                $filas = DB::table(self::TABLA)->pluck('valor', 'campo')->all();

                return array_map(fn ($valor) => json_decode((string) $valor, true), $filas);
            });
        } catch (Throwable) {
            // Sin base disponible (por ejemplo, antes de migrar): se usa el perfil y el código.
            return [];
        }
    }

    private static function variableDefinida(string $variable): bool
    {
        return getenv($variable) !== false;
    }

    private static function fijadoPorEntorno(string $campo, string $variable): bool
    {
        return isset(self::CAMPOS[$campo]) && self::variableDefinida($variable);
    }
}
