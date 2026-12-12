<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitado_ve_la_web_de_patuka_en_papel_y_tinta_con_acceso_al_equipo(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('brand/patuka-logo-negro.png', false)
            ->assertSee('Talleres')
            ->assertSee('Próximas fechas')
            ->assertSee(route('login'), false);
    }

    public function test_usuario_con_sesion_va_al_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }
}
