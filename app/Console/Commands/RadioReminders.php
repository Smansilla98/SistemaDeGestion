<?php

namespace App\Console\Commands;

use App\Services\Radio\RadioNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Recordatorios de Conur TV a operadores (24 h y 1 h antes). Idempotente: la bandeja deduplica,
 * así que correrlo cada pocos minutos no repite avisos.
 */
class RadioReminders extends Command
{
    protected $signature = 'radio:recordatorios';

    protected $description = 'Avisa a los operadores de Conur TV 24 h y 1 h antes de su emisión';

    public function handle(RadioNotifier $avisos): int
    {
        $creados = $avisos->recordatorios(CarbonImmutable::now());
        $this->info("Avisos de radio creados: {$creados}");

        return self::SUCCESS;
    }
}
