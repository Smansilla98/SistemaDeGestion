<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ETag en los GET de la API. La app consulta seguido (salón, cocina, caja): si la respuesta no
 * cambió y manda `If-None-Match`, recibe 304 sin cuerpo. Los clientes que no lo usan no notan nada.
 */
class ApiEtag
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return $response;
        }

        $contenido = (string) $response->getContent();
        if ($contenido === '') {
            return $response;
        }

        // Incluye el formato pedido: la misma URL responde distinto con X-Api-Format: 2.
        $etag = '"'.sha1($contenido.'|'.$request->header('X-Api-Format', '1')).'"';
        $response->headers->set('ETag', $etag);
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->headers->set('Vary', 'Authorization, X-Api-Format', false);

        $recibidos = array_map('trim', explode(',', (string) $request->header('If-None-Match', '')));
        if (in_array($etag, $recibidos, true)) {
            $response->setNotModified();
        }

        return $response;
    }
}
