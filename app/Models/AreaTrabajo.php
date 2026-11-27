<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sector fijo de trabajo de Patuka (sonido, bandas, cocina…). Lo crea el admin; sus responsables cargan las tareas. */
class AreaTrabajo extends Model
{
    use BelongsToRestaurant;

    protected $table = 'areas_trabajo';

    protected $fillable = ['restaurant_id', 'nombre', 'orden', 'activo'];

    protected $casts = ['activo' => 'boolean', 'orden' => 'integer'];

    /** @return BelongsToMany<User, $this> */
    public function responsables(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'area_responsables', 'area_trabajo_id', 'user_id');
    }

    /** @return HasMany<TareaPlantilla, $this> */
    public function plantillas(): HasMany
    {
        return $this->hasMany(TareaPlantilla::class, 'area_trabajo_id')->orderBy('titulo');
    }

    /** @return HasMany<Tarea, $this> */
    public function tareas(): HasMany
    {
        return $this->hasMany(Tarea::class, 'area_trabajo_id');
    }
}
