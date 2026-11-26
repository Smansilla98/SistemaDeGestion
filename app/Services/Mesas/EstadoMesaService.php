<?php

namespace App\Services\Mesas;

use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Cambio de estado de una mesa: abrir (con mozo y sesión) o liberar (cierra la sesión).
 */
class EstadoMesaService
{
    /**
     * Cambia el estado de la mesa. Devuelve el mensaje de error para el usuario, o null si salió bien.
     *
     * @param  array{status: string, waiter_id?: mixed}  $validated
     */
    public function cambiarEstado(Table $table, array $validated, int $userId): ?string
    {
        // Si el estado cambia a LIBRE, finalizar sesión y limpiar pedido actual
        if ($validated['status'] === 'LIBRE') {
            $this->liberar($table);

            return null;
        }

        // Si pasa a OCUPADA y no hay sesión activa, crear una
        if ($validated['status'] === 'OCUPADA' && ! $table->current_session_id) {
            // Requerir waiter_id al abrir mesa
            if (empty($validated['waiter_id'])) {
                return 'Debes asignar un mozo al abrir la mesa.';
            }

            $error = $this->abrirSesion($table, $validated, $userId);
            if ($error !== null) {
                return $error;
            }
        }

        $table->update([
            'status' => $validated['status'],
            'current_session_id' => $table->current_session_id,
        ]);

        return null;
    }

    /** Cierra la sesión de la mesa (si tiene) y la deja LIBRE sin pedido actual. */
    public function liberar(Table $table): void
    {
        if ($table->current_session_id) {
            DB::table('table_sessions')
                ->where('id', $table->current_session_id)
                ->update([
                    'ended_at' => now(),
                    'status' => 'CERRADA', // Usar string directo
                    'updated_at' => now(),
                ]);
        }
        $table->update([
            'status' => 'LIBRE',
            'current_order_id' => null,
            'current_session_id' => null,
        ]);
    }

    /**
     * Abre (o reusa) la sesión de la mesa para el mozo elegido. Deja la sesión en
     * $table->current_session_id. Devuelve el mensaje de error o null.
     */
    private function abrirSesion(Table $table, array $validated, int $userId): ?string
    {
        // El mozo debe ser un usuario asignable (sin SUPERADMIN) del mismo restaurante
        $waiter = User::where('id', $validated['waiter_id'])
            ->where('restaurant_id', $table->restaurant_id)
            ->whereIn('role', ['MOZO', 'ENCARGADO', 'ADMIN'])
            ->where('is_active', true)
            ->first();

        if (! $waiter) {
            return 'El mozo seleccionado no es válido o no pertenece a este restaurante.';
        }

        // Fallback defensivo: si en prod aún no corrieron migraciones, evitar fatal
        if (! Schema::hasTable('table_sessions')) {
            return 'Faltan migraciones en la base de datos (table_sessions). Ejecutá migraciones para habilitar sesiones de mesa.';
        }

        try {
            // tables.current_session_id puede quedar desincronizado (ej: la
            // mesa se liberó sin cerrar bien la sesión) mientras
            // table_sessions, la fuente de verdad, todavía tiene una fila
            // ABIERTA huérfana para esta mesa. Reusar esa sesión en vez de
            // crear otra — si no, el índice único
            // table_sessions_one_open_per_table rechaza el insert.
            $session = DB::transaction(function () use ($table, $validated, $userId) {
                $existingOpenSession = TableSession::where('table_id', $table->id)
                    ->where('status', TableSession::STATUS_ABIERTA)
                    ->orderByDesc('started_at')
                    ->lockForUpdate()
                    ->first();

                if ($existingOpenSession) {
                    Log::warning('Mesa desincronizada: reusando sesión ABIERTA huérfana en vez de crear otra', [
                        'table_id' => $table->id,
                        'session_id' => $existingOpenSession->id,
                    ]);

                    return $existingOpenSession;
                }

                return TableSession::create([
                    'restaurant_id' => $table->restaurant_id,
                    'table_id' => $table->id,
                    'waiter_id' => $validated['waiter_id'],
                    'opened_by_user_id' => $userId,
                    'started_at' => now(),
                    'status' => TableSession::STATUS_ABIERTA,
                ]);
            });
            $table->current_session_id = $session->id;
        } catch (\Exception $e) {
            // Nunca mostrarle al usuario el mensaje crudo de la excepción
            // (puede ser SQL con nombres de tabla/constraint) — se loguea
            // completo y se muestra un mensaje genérico.
            Log::error('Error al crear sesión de mesa: '.$e->getMessage(), [
                'exception' => $e::class,
                'table_id' => $table->id,
            ]);

            return 'No se pudo abrir la mesa. Reintentá en un momento o avisá a soporte.';
        }

        return null;
    }
}
