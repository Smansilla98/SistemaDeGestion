<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\NotificationSamples;
use Illuminate\Console\Command;

/**
 * Genera un aviso de ejemplo de cada tipo (o de los pedidos con --solo) para una persona.
 * Ej.: php artisan notificaciones:probar admin --forzar
 */
class NotificacionesProbar extends Command
{
    protected $signature = 'notificaciones:probar
        {usuario : id, usuario o email de la persona}
        {--solo=* : claves a enviar (ej. inscripciones, op:low_stock); por defecto, todas}
        {--forzar : mandar aunque la persona tenga los avisos apagados}
        {--mail : también por correo}';

    protected $description = 'Genera todas las notificaciones configurables (y las de pedidos y stock) para probarlas';

    public function handle(NotificationSamples $samples): int
    {
        $ident = (string) $this->argument('usuario');
        $user = User::query()->where('username', $ident)->orWhere('email', $ident)
            ->when(ctype_digit($ident), fn ($q) => $q->orWhere('id', (int) $ident))->first();
        if (! $user) {
            $this->error("No existe la cuenta «{$ident}».");

            return self::FAILURE;
        }
        $org = $user->homeRestaurantId();
        if ($org === null) {
            $this->error('La cuenta no tiene organización.');

            return self::FAILURE;
        }

        $keys = $this->option('solo') ?: $samples->allKeys();
        $results = $samples->send($user, $org, array_values($keys), (bool) $this->option('forzar'), (bool) $this->option('mail'));
        if ($results === []) {
            $this->error('Ninguna clave válida. Disponibles: '.implode(', ', $samples->allKeys()));

            return self::FAILURE;
        }

        $this->table(['Aviso', 'Campana', 'Correo', 'Push', 'Nota'], array_map(fn ($r) => [
            $r['label'], $r['in_app'] ? 'sí' : '—', $r['email'] ? 'sí' : '—', $r['push'] ?: '—', (string) $r['skipped'],
        ], $results));
        $this->info('Enviados: '.collect($results)->whereNull('skipped')->count().' de '.count($results).", para {$user->name}.");

        return self::SUCCESS;
    }
}
