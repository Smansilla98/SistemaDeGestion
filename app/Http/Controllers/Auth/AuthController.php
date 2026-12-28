<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\BranchAccess;
use App\Support\DemoEntry;
use App\Support\DemoLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Mostrar formulario de login
     */
    public function showLoginForm()
    {
        return view('auth.login');
    }

    /**
     * Mostrar formulario de registro
     */
    public function showRegisterForm()
    {
        abort_unless(config('auth.registro_publico'), 404);

        return view('auth.register');
    }

    /**
     * Procesar registro de nuevo usuario
     */
    public function register(RegisterRequest $request)
    {
        abort_unless(config('auth.registro_publico'), 404);
        $validated = $request->validated();

        $restaurant = Restaurant::where('is_active', true)->first();
        if (! $restaurant) {
            return back()->withErrors(['register' => 'No hay restaurantes disponibles para el registro. Contacta al administrador.'])->withInput();
        }

        User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => 'email@email.com',
            'password' => Hash::make($validated['password']),
            'restaurant_id' => $restaurant->id,
            'role' => 'MOZO',
            'is_active' => true,
        ]);

        return redirect()->route('login')->with('success', 'Cuenta creada. Ya podés iniciar sesión.');
    }

    /**
     * Procesar login
     */
    public function login(LoginRequest $request)
    {
        $credentials = $request->validated();

        if (DemoLogin::matches(
            (string) ($credentials['username'] ?? ''),
            (string) ($credentials['password'] ?? '')
        )) {
            return back()
                ->with('success', DemoLogin::message())
                ->onlyInput('username');
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            $user = Auth::user();

            // Actualizar último login
            $user->update(['last_login_at' => now()]);

            // Quien opera más de una sucursal elige explícitamente antes de entrar.
            if (app(BranchAccess::class)->requiresSelection($user)) {
                return redirect()->route('branch.select');
            }

            if (DemoEntry::decides($user)) {
                return redirect()->route('entry.choose');
            }

            return redirect()->route(DemoEntry::homeRoute($user));
        }

        return back()->withErrors([
            'username' => 'Las credenciales no coinciden con nuestros registros.',
        ])->onlyInput('username');
    }

    /**
     * Cerrar sesión
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
