<?php

namespace App\Support;

/**
 * Mensaje seguro para mostrar al usuario ante una excepción.
 *
 * QueryException hereda de RuntimeException, así que un chequeo
 * `instanceof \RuntimeException` a secas termina mostrando SQL crudo (tabla,
 * constraint, valores). Sólo las excepciones de negocio (RuntimeException con
 * mensaje pensado para el usuario) llegan tal cual; el resto cae en `$fallback`.
 */
final class MensajeErrorSeguro
{
    public static function de(\Throwable $e, string $fallback): string
    {
        $isSafeToShow = ! ($e instanceof \Illuminate\Database\QueryException) && $e instanceof \RuntimeException;

        return $isSafeToShow ? $e->getMessage() : $fallback;
    }
}
