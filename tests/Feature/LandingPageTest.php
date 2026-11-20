<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitado_ve_la_portada_con_acceso_al_login(): void
    {
        // Con datos la instalación ya existe: la raíz muestra la portada (sin datos va al alta).
        \App\Models\Restaurant::factory()->create(['is_active' => true]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Todo el servicio en un solo sistema')
            ->assertSee('Gestioná tu espacio, tus talleres y tu comunidad')
            ->assertSee('Repartos 70/30')
            ->assertSee(route('login'), false);
    }

    public function test_usuario_con_sesion_va_al_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }
}
