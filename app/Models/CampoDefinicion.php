<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Definición de un campo personalizado para una entidad de una organización (ver CamposService). */
class CampoDefinicion extends Model
{
    protected $table = 'campo_definiciones';

    protected $fillable = [
        'restaurant_id',
        'ambito',
        'entidad',
        'clave',
        'etiqueta',
        'tipo',
        'reglas',
        'opciones',
        'visible_en',
        'orden',
        'activo',
    ];

    protected $casts = [
        'reglas' => 'array',
        'opciones' => 'array',
        'visible_en' => 'array',
        'activo' => 'boolean',
        'orden' => 'integer',
    ];
}
