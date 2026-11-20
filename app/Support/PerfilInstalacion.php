<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Plantillas de negocio: cada archivo profiles/<nombre>.php es una plantilla (perfil + campos iniciales).
 * Los que empiezan con guion bajo son plantillas base para copiar y no se ofrecen en el alta.
 */
final class PerfilInstalacion
{
    /** @return array<string, array{nombre: string, descripcion: string, tipo: string}> */
    public static function listar(): array
    {
        $plantillas = [];
        foreach (glob(base_path('profiles/*.php')) ?: [] as $archivo) {
            $clave = basename($archivo, '.php');
            if (str_starts_with($clave, '_') || preg_match('/^[a-z0-9][a-z0-9_-]*$/', $clave) !== 1) {
                continue;
            }
            $perfil = self::cargar($clave);
            $plantillas[$clave] = [
                'nombre' => (string) ($perfil['brand']['name'] ?? $clave),
                'descripcion' => (string) ($perfil['descripcion'] ?? ''),
                'tipo' => (string) ($perfil['kind'] ?? ''),
            ];
        }
        ksort($plantillas);

        return $plantillas;
    }

    /** @return array<string, mixed> */
    public static function cargar(string $nombre): array
    {
        if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $nombre) !== 1) {
            throw new RuntimeException("Nombre de plantilla inválido: [{$nombre}].");
        }

        $archivo = base_path("profiles/{$nombre}.php");
        if (! is_file($archivo)) {
            throw new RuntimeException("No existe la plantilla [{$nombre}].");
        }

        return (array) require $archivo;
    }
}
