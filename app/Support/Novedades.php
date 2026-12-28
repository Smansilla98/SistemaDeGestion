<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/** Lo nuevo de la última versión, filtrado por rol (config/novedades.php). */
class Novedades
{
    /**
     * @return array{id: string, fecha: string, titulo: string, items: list<array{icono: string, titulo: string, texto: string, url: string|null, accion: string|null}>}|null
     */
    public static function ultima(?User $user): ?array
    {
        $entrada = config('novedades.0');
        if (! $user || ! is_array($entrada)) {
            return null;
        }

        $items = collect($entrada['items'] ?? [])
            ->filter(fn (array $i) => empty($i['roles']) || $user->role === User::ROLE_SUPERADMIN || in_array($user->role, $i['roles'], true))
            ->map(fn (array $i) => [
                'icono' => $i['icono'] ?? 'bi-stars',
                'titulo' => $i['titulo'],
                'texto' => $i['texto'],
                'url' => isset($i['ruta']) && Route::has($i['ruta']) ? route($i['ruta']) : null,
                'accion' => $i['accion'] ?? null,
            ])
            ->values()
            ->all();

        return $items === [] ? null : [
            'id' => (string) $entrada['id'],
            'fecha' => (string) ($entrada['fecha'] ?? ''),
            'titulo' => (string) ($entrada['titulo'] ?? 'Novedades'),
            'items' => $items,
        ];
    }
}
