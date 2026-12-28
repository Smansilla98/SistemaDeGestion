<?php

namespace App\Support;

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\Sector;
use App\Models\Table;
use App\Models\User;

/**
 * «Configurá tu local en 5 pasos»: lo mínimo para tomar el primer pedido real.
 * Cada paso se marca hecho solo, mirando los datos de la sucursal.
 */
class GuiaInicial
{
    /**
     * Pasos para el administrador; null si el usuario no configura el local.
     *
     * @return list<array{clave: string, titulo: string, detalle: string, hecho: bool, url: string, accion: string}>|null
     */
    public static function pasos(?User $user): ?array
    {
        if (! $user || ! $user->restaurant_id || ! in_array($user->role, [User::ROLE_ADMIN, User::ROLE_SUPERADMIN], true)) {
            return null;
        }

        $id = (int) $user->restaurant_id;

        return [
            [
                'clave' => 'sectores', 'titulo' => 'Creá los sectores', 'detalle' => 'Salón, vereda, barra: dónde están las mesas.',
                'hecho' => Sector::where('restaurant_id', $id)->exists(), 'url' => route('sectors.create'), 'accion' => 'Crear sector',
            ],
            [
                'clave' => 'mesas', 'titulo' => 'Ubicá las mesas', 'detalle' => 'Armá el plano de cada sector.',
                'hecho' => Table::where('restaurant_id', $id)->exists(), 'url' => route('tables.layout'), 'accion' => 'Armar plano',
            ],
            [
                'clave' => 'carta', 'titulo' => 'Cargá la carta', 'detalle' => 'Productos con precio y categoría.',
                'hecho' => Product::where('restaurant_id', $id)->exists(), 'url' => route('products.create'), 'accion' => 'Cargar producto',
            ],
            [
                'clave' => 'caja', 'titulo' => 'Configurá la caja', 'detalle' => 'Para abrir turno y cobrar.',
                'hecho' => CashRegister::where('restaurant_id', $id)->exists(), 'url' => route('cash-register.create'), 'accion' => 'Crear caja',
            ],
            [
                'clave' => 'equipo', 'titulo' => 'Sumá a tu equipo', 'detalle' => 'Mozos, cajeros y cocina con su propio usuario.',
                'hecho' => User::where('restaurant_id', $id)->whereKeyNot($user->id)->exists(), 'url' => route('users.create'), 'accion' => 'Crear usuario',
            ],
        ];
    }
}
