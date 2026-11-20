<?php

declare(strict_types=1);

namespace App\Services\Instalacion;

use App\Models\Restaurant;
use App\Models\User;
use App\Services\Campos\CamposService;
use App\Services\ModuleLicenseService;
use App\Support\InstallationSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Alta de una instalación nueva a partir de una plantilla: crea la organización, aplica la marca y los datos
 * legales del perfil (quedan en el panel de ajustes), habilita sus módulos, define sus campos personalizados y
 * crea el administrador. Lo usan el comando app:install y la pantalla de alta.
 */
final class InstalacionService
{
    public function __construct(
        private readonly ModuleLicenseService $licencias,
        private readonly CamposService $campos,
    ) {}

    /** True si todavía no hay organizaciones ni usuarios (instalación sin datos). */
    public static function estaVacia(): bool
    {
        try {
            if (! Schema::hasTable('restaurants') || ! Schema::hasTable('users')) {
                return true;
            }

            return ! Restaurant::query()->exists() && ! User::query()->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $perfil  plantilla cargada (ver PerfilInstalacion)
     * @param  array{usuario: string, email: string, nombre: string, clave: string}  $admin
     */
    public function crear(array $perfil, array $admin): Restaurant
    {
        if (! self::estaVacia()) {
            throw new RuntimeException('La base ya tiene datos. La instalación sólo se crea sobre una base vacía.');
        }

        $kind = (string) ($perfil['kind'] ?? '');
        if (! array_key_exists($kind, Restaurant::KINDS)) {
            throw new RuntimeException("La plantilla tiene un tipo de organización inválido: [{$kind}].");
        }

        $habilitados = array_values(array_unique((array) data_get($perfil, 'modules.enabled', [])));
        $desconocidos = array_diff($habilitados, array_keys($this->licencias->catalog()));
        if ($desconocidos !== []) {
            throw new RuntimeException('La plantilla habilita módulos que no existen: '.implode(', ', $desconocidos));
        }

        return DB::transaction(function () use ($perfil, $kind, $habilitados, $admin) {
            $restaurante = Restaurant::query()->create([
                'name' => (string) data_get($perfil, 'brand.name', config('app.name')),
                'kind' => $kind,
                'is_active' => true,
            ]);

            $this->licencias->save($restaurante, array_fill_keys($habilitados, true));

            User::query()->create([
                'restaurant_id' => $restaurante->id,
                'name' => $admin['nombre'],
                'username' => $admin['usuario'],
                'email' => $admin['email'],
                'password' => Hash::make($admin['clave']),
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
            ]);

            foreach ($this->campos(data_get($perfil, 'campos', [])) as [$entidad, $definicion]) {
                $this->campos->definir($restaurante->id, CamposService::AMBITO_PLANTILLA, $entidad, $definicion);
            }

            // La marca y los datos legales de la plantilla quedan como ajustes de la instalación.
            InstallationSettings::guardar(self::ajustesDelPerfil($perfil, $habilitados), null);

            return $restaurante;
        });
    }

    /**
     * Ajustes del panel que cubre el perfil, con sólo los campos que la plantilla define.
     *
     * @param  array<string, mixed>  $perfil
     * @param  list<string>  $habilitados
     * @return array<string, mixed>
     */
    public static function ajustesDelPerfil(array $perfil, array $habilitados): array
    {
        $ajustes = [
            'brand.name' => data_get($perfil, 'brand.name'),
            'brand.tagline' => data_get($perfil, 'brand.tagline'),
            'brand.modules' => data_get($perfil, 'brand.modules'),
            'brand.palette.primary' => data_get($perfil, 'brand.palette.primary'),
            'brand.palette.secondary' => data_get($perfil, 'brand.palette.secondary'),
            'brand.palette.accent' => data_get($perfil, 'brand.palette.accent'),
            'landing' => (bool) data_get($perfil, 'landing', true),
            'demo_entry' => (bool) data_get($perfil, 'demo_entry', false),
            'modules.enabled' => $habilitados,
            'legal.developer' => data_get($perfil, 'legal.developer'),
            'legal.contact_email' => data_get($perfil, 'legal.contact_email'),
            'legal.package_name' => data_get($perfil, 'legal.package_name'),
            'quote.from' => data_get($perfil, 'quote.from'),
        ];

        return array_filter($ajustes, fn ($valor) => $valor !== null && $valor !== '');
    }

    /**
     * Aplana campos[entidad][] en pares [entidad, definicion].
     *
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function campos(mixed $campos): array
    {
        $pares = [];
        foreach ((array) $campos as $entidad => $lista) {
            foreach ((array) $lista as $definicion) {
                $pares[] = [(string) $entidad, (array) $definicion];
            }
        }

        return $pares;
    }
}
