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
        abort_unless(InstalacionService::estaVacia(), 404);

        return view('alta.index', ['plantillas' => PerfilInstalacion::listar()]);
    }

    public function store(Request $request, InstalacionService $instalacion): RedirectResponse
    {
        abort_unless(InstalacionService::estaVacia(), 404);

        $datos = $request->validate([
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
