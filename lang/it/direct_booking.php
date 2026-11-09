<?php

// Prenotazioni dirette (M10, ADR-0022): cartoncino A6 con il QR e nomi dei file scaricati.
return [
    'card' => [
        'title' => 'Prenota direttamente: :name',
        'headline' => 'La prossima volta prenota direttamente:',
        'benefits' => 'miglior prezzo, nessuna commissione',
        'scan' => 'Inquadra il codice con la fotocamera del telefono',
    ],
    'files' => [
        'qr' => 'qr-prenota-:property-:locale',
        'card' => 'cartoncino-prenota-:property-:locale',
    ],
];
