<?php

/*
| Planilla de agenda del espacio (Excel «Agenda Conurbania»): columnas y listas desplegables.
| Las listas son sugerencias: en el sistema se puede escribir otro valor.
*/
return [
    'columnas' => ['DÍA', 'FECHA', 'DISPONIBILIDAD', 'HS', 'EVENTO', 'TIPO DE EVENTO', 'HORARIO', 'RESPONSABLE', 'SONIDISTA',
        'SALÓN / ESCENARIO', 'ENTRADA', 'FLYER', 'CONVOCATORIA APROX', 'REDES / CONTACTO', 'DETALLES'],

    'disponibilidad' => ['LIBRE', 'COMPLETO', 'A CONFIRMAR'],

    'tipos' => ['Banda/s', 'Acustico/s', 'Tango / milonga', 'Stand up', 'Fiesta', 'Jam', 'Teatro', 'Charla / Presentación',
        'Feria / Expo', 'Muestra', 'Folklore', 'Cine', 'DJ / Música', 'Karaoke', 'Festival', 'Conur TV'],

    'franjas' => ['DÍA / TARDE', 'NOCHE', 'TRASNOCHE'],

    'sonidistas' => ['Taro', 'Ale', 'Valen', 'Sin sonidista'],

    'salones' => ['Normal', 'Afuera', 'Sin Mesas', 'Ampliado'],

    'meses' => [1 => 'ENERO', 2 => 'FEBRERO', 3 => 'MARZO', 4 => 'ABRIL', 5 => 'MAYO', 6 => 'JUNIO', 7 => 'JULIO',
        8 => 'AGOSTO', 9 => 'SEPTIEMBRE', 10 => 'OCTUBRE', 11 => 'NOVIEMBRE', 12 => 'DICIEMBRE'],

    'dias' => [1 => 'LUNES', 2 => 'MARTES', 3 => 'MIÉRCOLES', 4 => 'JUEVES', 5 => 'VIERNES', 6 => 'SÁBADO', 7 => 'DOMINGO'],
];
