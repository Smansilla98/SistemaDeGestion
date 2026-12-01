<?php

namespace App\Http\Controllers;

use App\Exports\RespaldoRestauranteExport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class RespaldoExcelController extends Controller
{
    /** Descarga en Excel todos los datos del restaurante del usuario (una hoja por tabla). */
    public function download(Request $request)
    {
        $restaurantId = $request->user()->restaurant_id;
        abort_unless($restaurantId, 403);

        return Excel::download(
            new RespaldoRestauranteExport($restaurantId),
            'respaldo-restaurante-'.$restaurantId.'-'.now()->format('Y-m-d-His').'.xlsx'
        );
    }
}
