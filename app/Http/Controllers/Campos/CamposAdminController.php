<?php

declare(strict_types=1);

namespace App\Http\Controllers\Campos;

use App\Http\Controllers\Controller;
use App\Models\CampoDefinicion;
use App\Services\Campos\CamposService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pantalla para que el admin de la organización defina y desactive sus campos personalizados. */
class CamposAdminController extends Controller
{
    /** Entidades que tienen formulario y aceptan campos personalizados. */
    public const ENTIDADES = [
        'producto' => 'Productos',
        'taller' => 'Talleres',
        'cliente' => 'Clientes',
        'proveedor' => 'Proveedores',
    ];

    public function __construct(private readonly CamposService $campos) {}

    public function index(): View
    {
        $restauranteId = (int) auth()->user()->restaurant_id;

        $definiciones = CampoDefinicion::query()
            ->where('restaurant_id', $restauranteId)
            ->whereIn('entidad', array_keys(self::ENTIDADES))
            ->orderBy('entidad')->orderBy('orden')->orderBy('id')
            ->get()
            ->groupBy('entidad');

        return view('campos.index', [
            'entidades' => self::ENTIDADES,
            'definiciones' => $definiciones,
            'tipos' => CamposService::TIPOS,
            'contextos' => CamposService::VISIBLE_EN,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $restauranteId = (int) auth()->user()->restaurant_id;

        $datos = $request->validate([
            'entidad' => ['required', 'in:'.implode(',', array_keys(self::ENTIDADES))],
            'clave' => ['required', 'regex:'.CamposService::PATRON_CLAVE],
            'etiqueta' => ['required', 'string', 'max:120'],
            'tipo' => ['required', 'in:'.implode(',', CamposService::TIPOS)],
            'opciones' => ['nullable', 'string', 'max:2000'],
            'requerido' => ['nullable', 'boolean'],
            'maximo' => ['nullable', 'numeric'],
            'minimo' => ['nullable', 'numeric'],
            'visible_en' => ['nullable', 'array'],
            'visible_en.*' => ['in:'.implode(',', CamposService::VISIBLE_EN)],
        ]);

        $opciones = collect(preg_split('/\r\n|\r|\n/', (string) ($datos['opciones'] ?? '')))
            ->map(fn ($linea) => trim((string) $linea))->filter()->values()->all();

        $reglas = array_filter([
            'requerido' => $request->boolean('requerido'),
            'min' => $datos['minimo'] ?? null,
            'max' => $datos['maximo'] ?? null,
        ], fn ($v) => $v !== null && $v !== false);

        $this->campos->definir($restauranteId, CamposService::AMBITO_INSTALACION, $datos['entidad'], [
            'clave' => $datos['clave'],
            'etiqueta' => $datos['etiqueta'],
            'tipo' => $datos['tipo'],
            'opciones' => $opciones ?: null,
            'reglas' => $reglas,
            'visible_en' => $datos['visible_en'] ?? ['formulario', 'listado'],
        ]);

        return back()->with('success', 'Campo guardado. Aparece en el formulario de '.self::ENTIDADES[$datos['entidad']].'.');
    }

    public function desactivar(CampoDefinicion $definicion): RedirectResponse
    {
        abort_unless((int) $definicion->restaurant_id === (int) auth()->user()->restaurant_id, 404);
        $this->campos->desactivar((int) $definicion->restaurant_id, $definicion->id);

        return back()->with('success', 'Campo desactivado. Los valores guardados se conservan.');
    }
}
