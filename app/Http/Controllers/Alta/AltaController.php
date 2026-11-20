<?php

declare(strict_types=1);

namespace App\Http\Controllers\Alta;

use App\Http\Controllers\Controller;
use App\Services\Instalacion\InstalacionService;
use App\Support\PerfilInstalacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Pantalla de alta: en una base vacía pregunta el tipo de negocio, elige la plantilla y crea la instalación con
 * su administrador. Cuando ya hay datos, no está disponible.
 */
class AltaController extends Controller
{
    public function index(): View
    {
        abort_unless(self::disponible(), 404);

        return view('alta.index', ['plantillas' => PerfilInstalacion::listar()]);
    }

    /** Disponible sólo con la base vacía. En producción además exige INSTALL_TOKEN configurado. */
    public static function disponible(): bool
    {
        if (! InstalacionService::estaVacia()) {
            return false;
        }

        return config('app.env') !== 'production' || (string) config('app.install_token') !== '';
    }

    public function store(Request $request, InstalacionService $instalacion): RedirectResponse
    {
        abort_unless(self::disponible(), 404);

        $token = (string) config('app.install_token');
        $datos = $request->validate([
            'token' => [$token !== '' ? 'required' : 'nullable', 'string', 'max:255'],
            'plantilla' => ['required', 'string', 'in:'.implode(',', array_keys(PerfilInstalacion::listar()))],
            'nombre' => ['required', 'string', 'max:255'],
            'usuario' => ['required', 'string', 'max:255', 'alpha_dash'],
            'email' => ['required', 'email', 'max:255'],
            'clave' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ], [
            'plantilla.in' => 'Elegí un tipo de negocio de la lista.',
            'clave.confirmed' => 'Las dos claves no coinciden.',
            'clave.min' => 'La clave tiene que tener al menos 8 caracteres.',
        ]);

        if ($token !== '' && ! hash_equals($token, (string) $datos['token'])) {
            return back()->withInput()->withErrors(['token' => 'El token de instalación no es válido.']);
        }

        try {
            $instalacion->crear(PerfilInstalacion::cargar($datos['plantilla']), [
                'usuario' => $datos['usuario'],
                'email' => $datos['email'],
                'nombre' => $datos['nombre'],
                'clave' => $datos['clave'],
            ]);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['plantilla' => $e->getMessage()]);
        }

        return redirect()->route('login')->with('success', 'Listo: la instalación está creada. Entrá con tu usuario y clave.');
    }
}
