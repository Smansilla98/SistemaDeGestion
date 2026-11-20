<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AppInstallTest extends TestCase
{
    use RefreshDatabase;

    private function instalar(array $extra = []): int
    {
        return Artisan::call('app:install', $extra + [
            '--admin-usuario' => 'ana',
            '--admin-email' => 'ana@ejemplo.com',
            '--admin-clave' => 'clave-segura-1',
        ]);
    }

    public function test_crea_la_organizacion_y_el_admin_del_perfil_sin_datos_de_demo(): void
    {
        $this->assertSame(0, $this->instalar());

        $restaurante = Restaurant::query()->sole();
        $this->assertSame((string) config('install.kind'), $restaurante->kind);
        $this->assertSame((string) config('install.brand.name'), $restaurante->name);

        $admin = User::query()->sole();
        $this->assertSame('ADMIN', $admin->role);
        $this->assertSame($restaurante->id, (int) $admin->restaurant_id);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('clave-segura-1', $admin->password));
        $this->assertSame(0, Product::query()->count());
    }

    public function test_los_modulos_habilitados_salen_del_perfil(): void
    {
        config()->set('install.modules.enabled', ['tables', 'cash']);

        $this->assertSame(0, $this->instalar());

        $mapa = Restaurant::query()->sole()->settings['licensed_modules'];
        $this->assertTrue($mapa['tables']);
        $this->assertTrue($mapa['cash']);
        $this->assertFalse($mapa['orders']);
        $this->assertFalse($mapa['workshops']);
    }

    public function test_no_instala_sobre_una_base_con_datos(): void
    {
        Restaurant::query()->create(['name' => 'Existente', 'kind' => 'RESTAURANTE', 'is_active' => true]);

        $this->assertSame(1, $this->instalar());
        $this->assertSame(1, Restaurant::query()->count());
    }

    public function test_rechaza_modulos_del_perfil_que_no_existen(): void
    {
        config()->set('install.modules.enabled', ['no-existe']);

        $this->assertSame(1, $this->instalar());
        $this->assertSame(0, Restaurant::query()->count());
    }
}
