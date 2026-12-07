<?php

return [
    // Franja en la que el generador busca horarios cuando el preferido está ocupado.
    'ventana' => ['desde' => '08:00', 'hasta' => '23:30'],
    'paso_minutos' => 30,

    // Cuánto ocupa en el espacio una etapa de evento (no tiene fin cargado) y un evento sin hora.
    'duracion_etapa_minutos' => 60,
    'duracion_evento_minutos' => 180,
];
