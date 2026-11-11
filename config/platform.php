<?php

/*
 * Area della piattaforma (M11, ADR-0023).
 */
return [
    // Validità del link d'invito del gestore (ADR-0023 punto 4; vincolo max_72_hours nel database).
    'invitation_ttl_hours' => 72,

    // Accettazioni dell'invito per IP all'ora.
    'invitation_accept_per_ip_per_hour' => 10,

    // Copia del link d'invito dalla pagina del cliente: solo dove le email non partono davvero. In
    // produzione è sempre falso, qualunque sia la configurazione.
    'invitation_link_visible' => in_array(env('APP_ENV', 'production'), ['local', 'testing', 'staging'], true),
];
