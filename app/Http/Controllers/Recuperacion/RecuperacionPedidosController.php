<?php

namespace App\Http\Controllers\Recuperacion;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Services\Recuperacion\RecuperacionPedidosService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Recuperación de pedidos a un momento exacto. Sólo superadmin. */
class RecuperacionPedidosController extends Controller
{
    public function __construct(private RecuperacionPedidosService $service)
    {
        $this->middleware('role:SUPERADMIN');
    }

    public function index(Request $request)
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $restaurantes = Restaurant::query()->orderBy('id')->get();
        $restaurantId = (int) $request->input('restaurant_id', $request->user()->restaurant_id);
        $at = $request->filled('at') ? Carbon::parse($request->input('at')) : null;

        $filas = $at ? $this->service->recuperables($restaurantId, $at) : collect();
        $lineaTiempo = $at ? $this->service->cambiosDesde($restaurantId, $at) : collect();

        return view('recuperacion.index', compact('restaurantes', 'restaurantId', 'at', 'filas', 'lineaTiempo'));
    }

    public function restore(Request $request)
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'restaurant_id' => ['required', 'integer', 'exists:restaurants,id'],
            'at' => ['required', 'date'],
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['integer'],
        ]);

        $at = Carbon::parse($data['at']);
        $r = $this->service->restaurar((int) $data['restaurant_id'], $data['order_ids'], $at, $request->user());

        $mensaje = count($r['restaurados']).' pedido(s) recuperado(s).';
        if ($r['omitidos'] !== []) {
            $mensaje .= ' Omitidos: '.collect($r['omitidos'])->map(fn ($o) => "#{$o['id']} ({$o['motivo']})")->implode(' · ');
        }

        return redirect()
            ->route('recuperacion.index', ['restaurant_id' => $data['restaurant_id'], 'at' => $at->format('Y-m-d\TH:i')])
            ->with('success', $mensaje);
    }
}
