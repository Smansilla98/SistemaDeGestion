<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** Guarda el modo día/noche del usuario: lo ve igual en cualquier dispositivo donde entre. */
class ThemeController extends Controller
{
    public const THEMES = ['dia', 'noche'];

    public function __invoke(Request $request)
    {
        $data = $request->validate(['theme' => 'required|in:'.implode(',', self::THEMES)]);

        $user = $request->user();
        $user->forceFill(['theme' => $data['theme']])->save();

        if ($request->expectsJson()) {
            return response()->json(['theme' => $user->theme]);
        }

        return back();
    }
}
