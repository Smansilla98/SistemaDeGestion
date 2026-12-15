<?php

declare(strict_types=1);

namespace App\Services\Radio;

use App\Models\RadioOperator;
use App\Models\RadioProgram;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Programas y operadores de Conur TV (planilla, disponibilidad y cuenta de la app).
 * Lo usan la web y la API: mismas reglas, misma normalización y mismos límites sobre las cuentas.
 */
final class RadioCatalogService
{
    /** @return array<string, list<mixed>> */
    public static function programRules(int $org): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'host' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:360'],
            'operators_needed' => ['required', 'integer', 'min:1', 'max:5'],
            'weekday' => ['nullable', 'integer', 'between:1,7'],
            'preferred_start' => ['nullable', 'date_format:H:i'],
            'requires_studio' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'operator_ids' => ['nullable', 'array'],
            'operator_ids.*' => ['integer', Rule::exists('radio_operators', 'id')->where('restaurant_id', $org)],
        ];
    }

    /**
     * Alta o cambio de un programa con los operadores que lo hacen.
     *
     * @param  array<string, mixed>  $data  validado con programRules()
     */
    public function guardarPrograma(int $org, ?RadioProgram $programa, array $data, bool $requiresStudio, bool $isActive): RadioProgram
    {
        $campos = [
            'name' => $data['name'], 'host' => $data['host'] ?? null, 'description' => $data['description'] ?? null,
            'duration_minutes' => (int) $data['duration_minutes'], 'operators_needed' => (int) $data['operators_needed'],
            'weekday' => $data['weekday'] ?? null, 'preferred_start' => $data['preferred_start'] ?? null,
            'requires_studio' => $requiresStudio, 'is_active' => $isActive,
            'color' => $data['color'] ?? null,
        ];

        return DB::transaction(function () use ($org, $programa, $campos, $data) {
            if ($programa === null) {
                $programa = RadioProgram::query()->create($campos + ['restaurant_id' => $org]);
            } else {
                $programa->update($campos);
            }
            $programa->operators()->sync(array_map('intval', (array) ($data['operator_ids'] ?? [])));

            return $programa;
        });
    }

    /** @return array<string, list<mixed>> */
    public static function operatorRules(int $org, ?RadioOperator $operador = null): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            // Cuenta de la app (usuario del mismo local). Una cuenta sólo puede ser de un operador.
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('restaurant_id', $org),
                Rule::unique('radio_operators', 'user_id')->ignore($operador?->id)],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validado con operatorRules()
     * @return array<string, mixed>
     */
    public function operatorFields(array $data, bool $isActive): array
    {
        return ['name' => $data['name'], 'phone' => $data['phone'] ?? null, 'notes' => $data['notes'] ?? null,
            'user_id' => $data['user_id'] ?? null, 'is_active' => $isActive];
    }

    /** @return array<string, list<string>> */
    public static function hourlyRateRules(): array
    {
        return ['hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:9999999']];
    }

    /** @return array<string, list<string>> */
    public static function availabilityRules(): array
    {
        return [
            'weekday' => ['required', 'integer', 'between:1,7'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
        ];
    }

    /** El jefe crea operadores; un administrador también puede crear jefes. @return list<string> */
    public function rolesQuePuedeCrear(User $actor): array
    {
        return $actor->isAdminLevel() ? User::RADIO_ROLES : [User::ROLE_OPERADOR_RADIO];
    }

    /** Sólo cuentas de Conur TV del local (un jefe, sólo si quien actúa es admin), o la propia. */
    public function puedeGestionarCuenta(User $actor, User $cuenta, int $org): bool
    {
        return (int) $cuenta->restaurant_id === $org
            && ($cuenta->role === User::ROLE_OPERADOR_RADIO || ($cuenta->role === User::ROLE_JEFE_OPERADORES && $actor->isAdminLevel())
                || (int) $cuenta->id === (int) $actor->id);
    }

    /** @return array<string, list<mixed>> */
    public function cuentaRules(User $actor): array
    {
        return [
            'username' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in($this->rolesQuePuedeCrear($actor))],
        ];
    }

    /**
     * Crea la cuenta de acceso del operador (rol de radio) y la deja vinculada.
     *
     * @param  array{username: string, password: string, role: string}  $data  validado con cuentaRules()
     */
    public function crearCuenta(RadioOperator $operador, array $data): User
    {
        abort_if($operador->user_id !== null, 422, 'El operador ya tiene una cuenta vinculada.');

        return DB::transaction(function () use ($operador, $data) {
            $user = User::query()->create([
                'name' => $operador->name, 'username' => $data['username'], 'password' => Hash::make($data['password']),
                'role' => $data['role'], 'restaurant_id' => $operador->restaurant_id, 'is_active' => true,
            ]);
            $operador->update(['user_id' => $user->id]);

            return $user;
        });
    }

    /** @return array<string, list<string>> */
    public static function claveRules(): array
    {
        return ['password' => ['required', 'string', 'min:8', 'confirmed']];
    }

    /** Nueva contraseña para la cuenta de radio vinculada (no toca cuentas de otros roles). */
    public function cambiarClave(User $actor, RadioOperator $operador, string $password): User
    {
        $user = $operador->user;
        abort_if($user === null, 404);
        abort_unless($this->puedeGestionarCuenta($actor, $user, (int) $operador->restaurant_id), 403, 'Esa cuenta no es de Conur TV: cambiala desde Usuarios.');
        $user->update(['password' => Hash::make($password)]);

        return $user;
    }
}
