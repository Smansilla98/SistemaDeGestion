<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Valor de un campo personalizado para un registro concreto (ver CamposService). */
class CampoValor extends Model
{
    protected $table = 'campo_valores';

    protected $fillable = ['restaurant_id', 'entidad', 'registro_id', 'clave', 'valor'];

    protected $casts = [
        'valor' => 'json',
    ];
}
