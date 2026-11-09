<?php

// Preventivi (5.7): testo del messaggio WhatsApp nella lingua dell'ospite, senza dati personali.
return [
    'whatsapp_text' => 'Ecco il preventivo per il tuo soggiorno presso :property dal :check_in al :check_out: :link',
    // Scadenza scelta dal gestore, nel fuso della struttura.
    'validation' => [
        'expires_at_range' => 'La scadenza deve essere nel futuro ed entro 90 giorni.',
    ],
];
