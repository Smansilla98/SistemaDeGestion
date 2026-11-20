<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Instalacion\InstalacionService;
use App\Support\PerfilInstalacion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Alta limpia de una instalación nueva desde la línea de comandos: crea la organización, la marca, los módulos,
 * los campos de la plantilla y el administrador. No carga datos de demo.
 */
class AppInstall extends Command
{
    protected $signature = 'app:install
        {--perfil= : Plantilla a usar (profiles/<nombre>.php). Por defecto, la de INSTALL_PROFILE}
        {--admin-usuario= : Usuario del administrador}
        {--admin-email= : Correo del administrador}
        {--admin-nombre= : Nombre del administrador (por defecto, "Administrador")}
        {--admin-clave= : Clave del administrador (si no se pasa, se pide sin mostrarla)}';

    protected $description = 'Crea la organización y el administrador de una instalación nueva, según la plantilla. Sin datos de demo.';

    public function handle(InstalacionService $instalacion): int
    {
        try {
            $perfil = $this->option('perfil') ? PerfilInstalacion::cargar((string) $this->option('perfil')) : (array) config('install', []);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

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

        try {
            $restaurante = $instalacion->crear($perfil, $datos);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Instalación creada: '.$restaurante->name.'.');
        $this->line('Administrador: '.$datos['usuario'].' (rol ADMIN).');

        return self::SUCCESS;
    }
}
