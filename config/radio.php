<?php

return [
    // Franja en la que el generador busca horarios cuando el preferido está ocupado.
    'ventana' => ['desde' => '08:00', 'hasta' => '23:30'],
    'paso_minutos' => 30,

    // Banco de horas: tarifa por hora por defecto (cada local la ajusta en Conur TV › Banco de horas).
    'tarifa_hora' => (float) env('RADIO_TARIFA_HORA', 5000),

    // Cuánto ocupa en el espacio una etapa de evento (no tiene fin cargado) y un evento sin hora.
    'duracion_etapa_minutos' => 60,
    'duracion_evento_minutos' => 180,

    /*
    |--------------------------------------------------------------------------
    | Avisos a operadores (Conur TV)
    |--------------------------------------------------------------------------
    | Disparador => canales por defecto. Canales: app (push + bandeja) y whatsapp (enlace de WhatsApp).
    | El operador general del local ajusta estos valores; cada emisión los copia al crearse.
    */
    'disparadores' => [
        'ASIGNACION' => ['etiqueta' => 'Asignación a una emisión', 'canales' => ['app', 'whatsapp']],
        'CAMBIO_OPERADOR' => ['etiqueta' => 'Cambio de operador (avisa a saliente y entrante)', 'canales' => ['app', 'whatsapp']],
        'CAMBIO_HORARIO' => ['etiqueta' => 'Cambio de fecha u horario', 'canales' => ['app', 'whatsapp']],
        'CANCELACION' => ['etiqueta' => 'Emisión cancelada', 'canales' => ['app', 'whatsapp']],
        'RECORDATORIO_24H' => ['etiqueta' => 'Recordatorio 24 h antes', 'canales' => ['app', 'whatsapp']],
        'RECORDATORIO_1H' => ['etiqueta' => 'Recordatorio 1 h antes', 'canales' => ['app']],
    ],

    /** Canales disponibles. */
    'canales' => ['app' => 'App (push y bandeja)', 'whatsapp' => 'WhatsApp (enlace)'],

    /** Código de país para normalizar teléfonos argentinos sin prefijo. */
    'pais' => '54',
];
