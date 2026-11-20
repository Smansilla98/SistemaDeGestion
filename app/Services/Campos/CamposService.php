<?php

declare(strict_types=1);

namespace App\Services\Campos;

use App\Models\CampoDefinicion;
use App\Models\CampoValor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Motor de campos personalizados.
 *
 * Cada organización define qué campos tiene cada entidad (producto, cliente, proveedor, ...). Los campos
 * vienen de dos ámbitos: PLANTILLA (del tipo de negocio elegido en el alta) e INSTALACION (agregados o
 * ajustados por el cliente). Si una clave existe en los dos, gana INSTALACION.
 *
 * Los valores se guardan por registro en campo_valores, así el núcleo no cambia de forma para cada cliente.
 */
final class CamposService
{
    public const AMBITO_PLANTILLA = 'PLANTILLA';

    public const AMBITO_INSTALACION = 'INSTALACION';

    public const TIPOS = ['texto', 'numero', 'fecha', 'booleano', 'lista'];

    public const VISIBLE_EN = ['formulario', 'listado', 'ticket', 'exportacion'];

    /** Clave de campo: minúsculas, números y guion bajo. Es la que se usa en formularios y en la base. */
    public const PATRON_CLAVE = '/^[a-z][a-z0-9_]{0,63}$/';

    /**
     * Campos activos de la entidad para el restaurante, ordenados. INSTALACION pisa a PLANTILLA por clave.
     *
     * @return Collection<int, CampoDefinicion>
     */
    public function definiciones(string $entidad, int $restaurantId): Collection
    {
        $porClave = [];
        $campos = CampoDefinicion::query()
            ->where('restaurant_id', $restaurantId)
            ->where('entidad', $entidad)
            ->where('activo', true)
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        // Primero PLANTILLA y después INSTALACION: la última escritura por clave gana.
        foreach ($campos->sortBy(fn (CampoDefinicion $c) => $c->ambito === self::AMBITO_INSTALACION ? 1 : 0) as $campo) {
            $porClave[$campo->clave] = $campo;
        }

        return collect($porClave)->sortBy(fn (CampoDefinicion $c) => [$c->orden, $c->id])->values();
    }

    /**
     * Crea o reemplaza la definición de un campo para la organización. Valida el nombre y el tipo.
     *
     * @param  array<string, mixed>  $datos  clave, etiqueta, tipo, reglas?, opciones?, visible_en?, orden?
     */
    public function definir(int $restaurantId, string $ambito, string $entidad, array $datos): CampoDefinicion
    {
        $validados = Validator::make(
            $datos + ['entidad' => $entidad],
            [
                'entidad' => ['required', 'string', 'max:40'],
                'clave' => ['required', 'regex:'.self::PATRON_CLAVE],
                'etiqueta' => ['required', 'string', 'max:120'],
                'tipo' => ['required', 'in:'.implode(',', self::TIPOS)],
                'opciones' => ['nullable', 'array'],
                'opciones.*' => ['string', 'max:120'],
                'visible_en' => ['nullable', 'array'],
                'visible_en.*' => ['in:'.implode(',', self::VISIBLE_EN)],
                'orden' => ['nullable', 'integer', 'min:0'],
            ],
        )->validate();

        if ($validados['tipo'] === 'lista' && empty($validados['opciones'])) {
            throw ValidationException::withMessages(['opciones' => 'Un campo de lista necesita opciones.']);
        }

        return CampoDefinicion::query()->updateOrCreate(
            ['restaurant_id' => $restaurantId, 'entidad' => $entidad, 'clave' => $validados['clave']],
            [
                'ambito' => $ambito,
                'etiqueta' => $validados['etiqueta'],
                'tipo' => $validados['tipo'],
                'reglas' => $datos['reglas'] ?? [],
                'opciones' => $validados['opciones'] ?? null,
                'visible_en' => $validados['visible_en'] ?? ['formulario', 'listado'],
                'orden' => (int) ($validados['orden'] ?? 0),
                'activo' => true,
            ],
        );
    }

    /** Desactiva un campo de la organización (deja de aparecer, pero sus valores guardados se conservan). */
    public function desactivar(int $restaurantId, int $definicionId): void
    {
        CampoDefinicion::query()->where('restaurant_id', $restaurantId)->whereKey($definicionId)->update(['activo' => false]);
    }

    /**
     * Valida la entrada de un formulario contra las definiciones de la entidad. Devuelve sólo los campos
     * definidos, ya convertidos a su tipo. Lanza ValidationException si algo no cumple.
     *
     * @param  array<string, mixed>  $entrada
     * @return array<string, mixed>
     */
    public function validar(string $entidad, int $restaurantId, array $entrada): array
    {
        $definiciones = $this->definiciones($entidad, $restaurantId);
        $reglas = [];
        $etiquetas = [];

        foreach ($definiciones as $campo) {
            $reglas[$campo->clave] = $this->reglasDe($campo);
            $etiquetas[$campo->clave] = $campo->etiqueta;
        }

        // Booleanos ausentes del formulario significan "no" (un checkbox sin marcar no se envía).
        foreach ($definiciones->where('tipo', 'booleano') as $campo) {
            if (! array_key_exists($campo->clave, $entrada)) {
                $entrada[$campo->clave] = false;
            }
        }

        $datos = array_intersect_key($entrada, $reglas);

        $validados = Validator::make($datos, $reglas, [], $etiquetas)->validate();

        return collect($validados)
            ->map(fn ($valor, string $clave) => $this->normalizar($definiciones->firstWhere('clave', $clave), $valor))
            ->all();
    }

    /**
     * Guarda los valores de un registro. Sólo toca las claves que llegaron en la entrada.
     *
     * @param  array<string, mixed>  $entrada
     */
    public function guardar(string $entidad, int $restaurantId, int $registroId, array $entrada): void
    {
        $valores = $this->validar($entidad, $restaurantId, $entrada);
        $presentes = array_intersect_key($valores, array_flip(array_keys($entrada)));
        // Los booleanos ausentes se guardan como false aunque no hayan llegado.
        $presentes += array_intersect_key($valores, array_flip($this->clavesBooleanas($entidad, $restaurantId)));

        DB::transaction(function () use ($entidad, $restaurantId, $registroId, $presentes) {
            foreach ($presentes as $clave => $valor) {
                CampoValor::query()->updateOrCreate(
                    ['restaurant_id' => $restaurantId, 'entidad' => $entidad, 'registro_id' => $registroId, 'clave' => $clave],
                    ['valor' => $valor],
                );
            }
        });
    }

    /**
     * Valores de un registro, por clave, con todos los campos de la entidad (null si no tienen valor).
     *
     * @return array<string, mixed>
     */
    public function valores(string $entidad, int $restaurantId, int $registroId): array
    {
        $guardados = CampoValor::query()
            ->where('restaurant_id', $restaurantId)
            ->where('entidad', $entidad)
            ->where('registro_id', $registroId)
            ->pluck('valor', 'clave')
            ->all();

        $resultado = [];
        foreach ($this->definiciones($entidad, $restaurantId) as $campo) {
            $resultado[$campo->clave] = $guardados[$campo->clave] ?? null;
        }

        return $resultado;
    }

    /**
     * Campos que se muestran en un contexto (formulario, listado, ticket, exportacion).
     *
     * @return Collection<int, CampoDefinicion>
     */
    public function visibles(string $entidad, int $restaurantId, string $contexto): Collection
    {
        return $this->definiciones($entidad, $restaurantId)
            ->filter(fn (CampoDefinicion $c) => in_array($contexto, $c->visible_en ?? [], true))
            ->values();
    }

    /**
     * Reglas de Laravel para un campo, según su tipo y sus reglas propias.
     *
     * @return list<string>
     */
    private function reglasDe(CampoDefinicion $campo): array
    {
        $reglas = [$campo->reglas['requerido'] ?? false ? 'required' : 'nullable'];
        $min = $campo->reglas['min'] ?? null;
        $max = $campo->reglas['max'] ?? null;

        switch ($campo->tipo) {
            case 'texto':
                $reglas[] = 'string';
                $reglas[] = 'max:'.(int) ($max ?? 255);
                break;
            case 'numero':
                $reglas[] = 'numeric';
                if ($min !== null) {
                    $reglas[] = 'min:'.(float) $min;
                }
                if ($max !== null) {
                    $reglas[] = 'max:'.(float) $max;
                }
                break;
            case 'fecha':
                $reglas[] = 'date';
                break;
            case 'booleano':
                $reglas[] = 'boolean';
                break;
            case 'lista':
                // Rule::in con array: las opciones pueden llevar comas.
                $reglas[] = Rule::in(array_map('strval', $campo->opciones ?? []));
                break;
        }

        return $reglas;
    }

    /** Convierte el valor validado al tipo que se guarda (número, bool, fecha ISO o texto). */
    private function normalizar(?CampoDefinicion $campo, mixed $valor): mixed
    {
        if ($valor === null || $campo === null) {
            return $valor;
        }

        return match ($campo->tipo) {
            'numero' => $valor === '' ? null : (float) $valor,
            'booleano' => filter_var($valor, FILTER_VALIDATE_BOOLEAN),
            'fecha' => $valor === '' ? null : date('Y-m-d', strtotime((string) $valor)),
            default => $valor === '' ? null : (string) $valor,
        };
    }

    /** @return list<string> */
    private function clavesBooleanas(string $entidad, int $restaurantId): array
    {
        return $this->definiciones($entidad, $restaurantId)->where('tipo', 'booleano')->pluck('clave')->all();
    }
}
