<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

class CheckSessionTimeout
{
    /**
     * Handle an incoming request.
     * Verifica si la sesión ha expirado por inactividad
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            // Una cuenta dada de baja deja de operar en el acto, aunque tuviera la sesión abierta.
            if (! Auth::user()->is_active) {
                Auth::logout();
                Session::invalidate();
                Session::regenerateToken();

                return $request->expectsJson()
                    ? response()->json(['message' => 'Tu cuenta está desactivada.', 'session_expired' => true], 401)
                    : redirect()->route('login')->with('error', 'Tu cuenta está desactivada.');
            }

            $lastActivity = Session::get('last_activity');
            $timeout = config('session.lifetime', 120) * 60; // Convertir minutos a segundos

            if ($lastActivity && (time() - $lastActivity > $timeout)) {
                // Sesión expirada por inactividad
                Auth::logout();
                Session::invalidate();
                Session::regenerateToken();

                if ($request->expectsJson() || $request->wantsJson()) {
                    return response()->json([
                        'message' => 'Tu sesión ha expirado por inactividad. Por favor, inicia sesión nuevamente.',
                        'session_expired' => true,
                    ], 401);
                }

                return redirect()->route('login')
                    ->with('error', 'Tu sesión ha expirado por inactividad. Por favor, inicia sesión nuevamente.');
            }

            // Actualizar última actividad
            Session::put('last_activity', time());
        }

        return $next($request);
    }
}
