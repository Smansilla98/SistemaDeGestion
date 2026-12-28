<?php

namespace App\Http\Controllers\Product;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\AgrupadorVariantes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Pantalla para juntar productos sueltos («Pizza Muzarella», «Pizza Napolitana») en uno con variantes. */
class AgruparVariantesController extends Controller
{
    public function __construct(private AgrupadorVariantes $agrupador) {}

    public function index(): View
    {
        Gate::authorize('create', Product::class);

        return view('products.agrupar-variantes', [
            'sugerencias' => $this->agrupador->sugerencias((int) auth()->user()->restaurant_id),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Product::class);

        $datos = $request->validate([
            'base' => 'required|string|max:255',
            'ids' => 'required|array|min:2',
            'ids.*' => 'integer',
        ], [
            'ids.min' => 'Elegí al menos dos productos para agrupar.',
            'ids.required' => 'Elegí al menos dos productos para agrupar.',
        ]);

        $base = $this->agrupador->agrupar((int) auth()->user()->restaurant_id, $datos['ids'], $datos['base']);

        return redirect()->route('products.edit', $base)
            ->with('success', "Listo: «{$base->name}» ahora tiene {$base->variants->count()} variantes. Los productos sueltos quedaron inactivos y su historial de ventas se conserva.");
    }
}
