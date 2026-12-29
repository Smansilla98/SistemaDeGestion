<?php

namespace App\Http\Controllers\Stock;

use App\Exceptions\StockInsuficienteException;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Movimientos y mínimo del stock del bar desde el listado unificado de Productos y stock. */
class StockEspacioController extends Controller
{
    public function movement(Request $request, StockService $stock): RedirectResponse
    {
        $restaurantId = Auth::user()->restaurant_id;

        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('restaurant_id', $restaurantId)],
            'type' => ['required', Rule::in(['ENTRADA', 'SALIDA', 'AJUSTE'])],
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        // Misma regla que en Stock y en la app: el mozo mueve productos a la venta y no ajusta.
        if (Auth::user()->role === User::ROLE_MOZO
            && ($data['type'] === 'AJUSTE' || ! Product::findOrFail($data['product_id'])->isProduct())) {
            return back()->withErrors(['type' => 'Sólo podés registrar entradas o salidas de productos a la venta.'])->withInput();
        }

        if ($data['type'] !== 'AJUSTE' && $data['quantity'] < 1) {
            return back()->withErrors(['quantity' => 'La cantidad tiene que ser mayor a cero.'])->withInput();
        }

        try {
            $stock->recordMovement([
                'restaurant_id' => $restaurantId,
                'product_id' => (int) $data['product_id'],
                'user_id' => Auth::id(),
                'type' => $data['type'],
                'quantity' => (int) $data['quantity'],
                'reason' => $data['reason'] ?? null,
            ]);
        } catch (StockInsuficienteException $e) {
            return back()->withErrors(['quantity' => $e->getMessage()])->withInput();
        }

        return back()->with('success', 'Movimiento registrado.');
    }

    public function minimo(Request $request, Product $product): RedirectResponse
    {
        abort_if(Auth::user()->role === User::ROLE_MOZO, 403);
        abort_unless((int) $product->restaurant_id === (int) Auth::user()->restaurant_id, 403);

        $data = $request->validate(['stock_minimum' => ['nullable', 'integer', 'min:0', 'max:1000000']]);
        // La columna no admite null: sin mínimo se guarda 0 (alerta sólo cuando se agota).
        $minimo = $data['stock_minimum'] !== null && $data['stock_minimum'] !== '' ? (int) $data['stock_minimum'] : 0;

        $product->update(['stock_minimum' => $minimo]);
        Stock::query()->where('restaurant_id', $product->restaurant_id)->where('product_id', $product->id)
            ->update(['minimum_stock' => $minimo]);

        return back()->with('success', 'Mínimo de '.$product->name.' actualizado.');
    }
}
