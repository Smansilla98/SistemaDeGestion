<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Services\Stock\ConteoStockService;
use Illuminate\Http\Request;

class ConteoStockController extends Controller
{
    public function __construct(private ConteoStockService $conteo) {}

    public function index(Request $request)
    {
        $filas = $this->conteo->filas((int) $request->user()->restaurant_id);

        return view('stock.conteo', compact('filas'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'contados' => ['nullable', 'array'],
            'contados.*' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'nota' => ['nullable', 'string', 'max:255'],
        ]);

        $ajustados = $this->conteo->aplicar(
            (int) $request->user()->restaurant_id,
            $request->user(),
            $validated['contados'] ?? [],
            $validated['nota'] ?? null,
        );

        return redirect()->route('stock.conteo.index')->with(
            'success',
            $ajustados === 0
                ? 'No hubo diferencias: el stock ya coincide con el conteo.'
                : "Conteo guardado: se ajustaron {$ajustados} producto(s). Los demás no cambiaron."
        );
    }
}
