<?php

namespace App\Support;

use Throwable;

/**
 * Texto de error apto para mostrar al usuario. Los mensajes de reglas de negocio pasan tal
 * cual; los de base de datos (SQLSTATE, nombres de tablas) y los errores de PHP se registran
 * en el log y se reemplazan por uno genérico.
 */
final class MensajeError
{
    public const GENERICO = 'No se pudo completar la operación. Intentá de nuevo en un momento.';

    public static function interno(Throwable $e): bool
    {
        return $e instanceof \PDOException || $e instanceof \Error;
    }

    public static function seguro(Throwable $e): string
    {
        if (self::interno($e)) {
            report($e);

            return self::GENERICO;
        }

        return $e->getMessage();
    }
}
