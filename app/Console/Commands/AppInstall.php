<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Restaurant;
use App\Models\User;
use App\Services\ModuleLicenseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Alta limpia de una instalación nueva: crea la organización y su administrador según el perfil
 * (profiles/<INSTALL_PROFILE>.php). No carga datos de demo ni de ejemplo.
 */
class AppInstall extends Command
{
    protected $signature = 'app:install
        {--admin-usuario= : Usuario del administrador}
        {--admin-email= : Correo del administrador}
        {--admin-nombre= : Nombre del administrador (por defecto, "Administrador")}
        {--admin-clave= : Clave del administrador (si no se pasa, se pide sin mostrarla)}';

    protected $description = 'Crea la organización y el administrador de una instalación nueva, según el perfil. Sin datos de demo.';

    public function handle(ModuleLicenseService $licencias): int
    {
        $perfil = (array) config('install', []);

        $kind = (string) ($perfil['kind'] ?? '');
        if (! array_key_exists($kind, Restaurant::KINDS)) {
            $this->error("El perfil tiene un tipo de organización inválido: [{$kind}].");

            return self::FAILURE;
        }

        $habilitados = array_values(array_unique((array) data_get($perfil, 'modules.enabled', [])));
        $desconocidos = array_diff($habilitados, array_keys($licencias->catalog()));
        if ($desconocidos !== []) {
            $this->error('El perfil habilita módulos que no existen en config/sellable_modules.php: '.implode(', ', $desconocidos));

            return self::FAILURE;
        }

        if (Restaurant::query()->exists() || User::query()->exists()) {
            $this->error('La base ya tiene datos. app:install sólo sirve para una instalación vacía.');

            return self::FAILURE;
        }

        $datos = [
            'usuario' => (string) ($this->option('admin-usuario') ?: $this->ask('Usuario del administrador')),
            'email' => (string) ($this->option('admin-email') ?: $this->ask('Correo del administrador')),
            'nombre' => (string) ($this->option('admin-nombre') ?: 'Administrador'),
            'clave' => (string) ($this->option('admin-clave') ?: $this->secret('Clave del administrador (mínimo 8 caracteres)')),
        ];

        $validador = Validator::make($datos, [
            'usuario' => ['required', 'string', 'max:255', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'nombre' => ['required', 'string', 'max:255'],
            'clave' => ['required', 'string', 'min:8', 'max:255'],
        ]);
        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $mensaje) {
                $this->error($mensaje);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($perfil, $kind, $habilitados, $datos, $licencias): void {
            $restaurante = Restaurant::query()->create([
                'name' => (string) data_get($perfil, 'brand.name', config('app.name')),
                'kind' => $kind,
                'is_active' => true,
            ]);

            $licencias->save($restaurante, array_fill_keys($habilitados, true));

            User::query()->create([
                'restaurant_id' => $restaurante->id,
                'name' => $datos['nombre'],
                'username' => $datos['usuario'],
                'email' => $datos['email'],
                'password' => Hash::make($datos['clave']),
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
            ]);
        });

        $this->info('Instalación creada: '.config('app.brand.name').' ('.Restaurant::KINDS[$kind].').');
        $this->line('Administrador: '.$datos['usuario'].' (rol ADMIN).');
        $this->line('Módulos habilitados: '.(implode(', ', $habilitados) ?: 'ninguno').'.');

        return self::SUCCESS;
    }
}
