<?php

// Email della piattaforma (03, 6.1). Parole e stile da docs/guide/glossario.md: verso l'ospite la
// colonna "Pagina ospite (it)", verso il gestore la colonna "Pannello (it)". Apostrofi diritti.
return [
    'greeting' => 'Gentile ospite,',
    'signature' => 'Lo staff di :property',
    'confirmed' => [
        'subject' => 'Prenotazione confermata :code',
        'lines' => ['La prenotazione :code per :unit dal :check_in al :check_out è confermata.', 'Totale del soggiorno: :amount.'],
    ],
    'ops_alert' => [
        'subject' => '[Allerta] :signal',
        'intro' => 'Allerta operativa: :signal (livello :level). Dettagli tecnici, solo identificativi:',
        'signature' => 'Monitoraggio della piattaforma',
    ],
    'confirmed_manager' => [
        'subject' => 'Nuova prenotazione confermata :code',
        'lines' => ['La prenotazione :code di :guest per :unit dal :check_in al :check_out è confermata e pagata online.', 'Totale del soggiorno: :amount. Le date risultano occupate anche sulle OTA alla prossima lettura dei calendari esportati.'],
    ],
    'awaiting_approval' => [
        'subject' => 'Richiesta ricevuta :code',
        'lines' => ['Abbiamo ricevuto la richiesta :code per :unit dal :check_in al :check_out.', 'L\'importo è solo autorizzato sulla carta: verrà addebitato se la struttura approva la richiesta.'],
    ],
    'approval_requested' => [
        'subject' => 'Nuova richiesta da approvare :code',
        'lines' => ['Nuova richiesta :code per :unit dal :check_in al :check_out.', 'Prima di approvare, controlla i calendari di Booking.com e Airbnb.'],
    ],
    'expired' => [
        'subject' => 'Prenotazione non completata :code',
        'lines' => ['Il pagamento della prenotazione :code non è stato completato in tempo e le date sono state liberate.'],
    ],
    'payment_failed' => [
        'subject' => 'Pagamento non riuscito :code',
        'lines' => ['Il pagamento della prenotazione :code non è riuscito e le date sono state liberate.'],
    ],
    'late_payment' => [
        'subject' => 'Pagamento arrivato in ritardo :code',
        'lines' => ['Il pagamento della prenotazione :code è arrivato dopo la scadenza e le date non erano più riservate.', 'Ci scusiamo: l\'importo ti verrà rimborsato automaticamente.'],
    ],
    'rejected' => [
        'subject' => 'Richiesta non approvata :code',
        'lines' => ['La struttura non ha potuto approvare la richiesta :code. Nessun importo è stato addebitato.'],
    ],
    'approval_expired' => [
        'subject' => 'Richiesta scaduta :code',
        'lines' => ['La richiesta :code è scaduta senza risposta della struttura. Nessun importo è stato addebitato.'],
    ],
    'approval_expired_manager' => [
        'subject' => 'Richiesta scaduta senza risposta :code',
        'lines' => ['La richiesta :code per :unit dal :check_in al :check_out è scaduta e le date sono state liberate.'],
    ],
    'capture_failed' => [
        'subject' => 'URGENTE: incasso non riuscito :code',
        'lines' => ['L\'incasso della prenotazione :code non è riuscito. Le date restano occupate per 24 ore.', 'Dal pannello invia un link di pagamento all\'ospite oppure libera le date.'],
    ],
    'recovery_link' => [
        'subject' => 'Completa il pagamento :code',
        'lines' => ['Il pagamento della prenotazione :code non è riuscito. Puoi completarlo dalla pagina della prenotazione, al link qui sotto.'],
    ],
    'dates_released' => [
        'subject' => 'Prenotazione non completata :code',
        'lines' => ['Il pagamento della prenotazione :code non è stato completato e le date sono state liberate.'],
    ],
    'cancelled' => [
        'subject' => 'Prenotazione cancellata :code',
        'lines' => ['La prenotazione :code è stata cancellata.', 'Rimborso avviato: :amount. Ti scriveremo quando sarà completato.'],
    ],
    'refund_completed' => [
        'subject' => 'Rimborso completato :code',
        'lines' => ['Il rimborso di :amount per la prenotazione :code è stato completato.'],
    ],
    'dispute_opened' => [
        'subject' => 'URGENTE: contestazione di un pagamento :code',
        'lines' => ['L\'ospite ha contestato con la banca il pagamento della prenotazione :code.', 'Rispondi alla contestazione dalla tua dashboard Stripe entro la scadenza indicata da Stripe. La prenotazione non cambia stato.'],
    ],
    'refund_failed' => [
        'subject' => 'Rimborso non riuscito :code',
        'lines' => ['Il rimborso di :amount per la prenotazione :code non è riuscito dopo tre tentativi automatici.', 'Dal pannello puoi riprovare oppure segnarlo come rimborsato fuori piattaforma (per esempio con un bonifico).'],
    ],
    'refund_reversed' => [
        'subject' => 'URGENTE: rimborso non riuscito :code',
        'lines' => ['Il rimborso a :guest di :amount per la prenotazione :code non è riuscito: Stripe lo ha segnalato dopo averlo dato per completato. Contatta l\'ospite.', 'L\'ospite non ha ricevuto nessun avviso automatico. Dal pannello puoi riprovare il rimborso oppure segnarlo come rimborsato fuori piattaforma (per esempio con un bonifico).'],
    ],
    'capture_failed_reminder' => [
        'subject' => 'Promemoria: incasso non riuscito :code',
        'lines' => ['L\'incasso della prenotazione :code non è ancora risolto. Tra 12 ore le date verranno liberate.', 'Dal pannello invia un link di pagamento all\'ospite oppure libera le date.'],
    ],
    'calendar_conflict_opened' => [
        'subject' => 'Conflitto di calendario: :unit dal :check_in al :check_out',
        'lines' => ['Le date dal :check_in al :check_out di :unit (:property) risultano occupate da due fonti diverse.', 'Le date restano bloccate e nessuna prenotazione viene cancellata in automatico. Scegli nel pannello quale prenotazione tenere.'],
    ],
    'calendar_conflict_auto_resolved' => [
        'subject' => 'Conflitto di calendario risolto: :unit dal :check_in al :check_out',
        'lines' => ['La prenotazione esterna che causava il conflitto su :unit (:property) dal :check_in al :check_out è stata tolta dal calendario dell\'OTA.', 'Il conflitto è stato chiuso automaticamente. Le altre prenotazioni sulle stesse date restano invariate.'],
    ],
    'calendar_sync_unhealthy' => [
        'subject' => 'Calendario importato non sincronizzato: :source, :unit',
        'lines' => ['Da oltre 3 ore non riusciamo a leggere il calendario importato da :source per :unit (:property).', 'Le date già importate restano bloccate, ma le nuove prenotazioni dell\'OTA potrebbero non comparire. Controlla l\'indirizzo del calendario nel pannello.'],
    ],
    'quote_sent' => [
        'subject' => 'Il tuo preventivo per :property',
        'lines' => ['Ecco il preventivo per :unit dal :check_in al :check_out: totale :amount.', 'Il preventivo è valido fino al :expires_at (ora della struttura, :timezone). Puoi accettarlo e pagare dal link qui sotto.'],
    ],
    // Account del gestore (6.11): testi del pannello, solo in italiano.
    'account' => [
        'greeting' => 'Buongiorno,',
        'signature' => 'Il team di :app',
    ],
    'account_password_reset' => [
        'subject' => 'Reimposta la password del pannello',
        'lines' => ['Abbiamo ricevuto una richiesta di reimpostazione della password del tuo account.', 'Il link qui sotto vale 60 minuti e si può usare una sola volta. Dopo la nuova password ti verrà chiesto comunque il codice della verifica in due passaggi.', 'Se non hai chiesto tu la reimpostazione, ignora questa email: la password attuale resta valida.'],
    ],
    'platform_admin_invitation' => [
        'subject' => 'Il tuo accesso all\'area della piattaforma di :app',
        'lines' => ['Ti abbiamo nominato amministratore della piattaforma :app: dall\'area della piattaforma attivi i clienti e segui il loro stato, senza vedere i dati degli ospiti.', 'Dal link qui sotto scegli la tua password. Il link vale :hours ore e si può usare una sola volta.', 'Al primo accesso ti chiederemo di configurare la verifica in due passaggi con un\'app di autenticazione sul telefono: senza, l\'area non si apre.', 'Se non aspettavi questo invito, ignora questa email.'],
    ],
    'account_invitation' => [
        'subject' => 'Il tuo accesso al pannello di :tenant',
        'lines' => ['Ti abbiamo creato l\'accesso al pannello di :tenant: da lì gestisci strutture, calendari e prenotazioni dirette.', 'Dal link qui sotto scegli la tua password. Il link vale :hours ore e si può usare una sola volta.', 'Al primo accesso ti chiederemo di configurare la verifica in due passaggi con un\'app di autenticazione sul telefono.', 'Se non aspettavi questo invito, ignora questa email.'],
    ],
    'account_password_changed' => [
        'subject' => 'La tua password è stata cambiata',
        'lines' => ['La password del tuo account del pannello è stata cambiata il :changed_at (UTC). Tutte le altre sessioni aperte sono state chiuse.', 'Se non hai cambiato tu la password, reimpostala subito dal link qui sotto e contatta l\'assistenza.'],
    ],
    'tenant_export_ready' => [
        'subject' => 'L\'esportazione dei tuoi dati è pronta',
        'lines' => ['L\'esportazione completa dei dati della tua struttura è pronta: la trovi nella pagina "Uscita dalla piattaforma" del pannello, dove ti chiederemo la password.', 'Si può scaricare fino al :expires_at; dopo questa data il file viene cancellato.'],
    ],
    'offboarding_feed_still_read' => [
        'subject' => 'Il calendario esportato di :unit è ancora letto da :destination',
        'lines' => [':destination ha letto il calendario esportato di :unit l\'ultima volta il :last_fetched_at: il collegamento è ancora attivo, quindi non lo disattiviamo per non lasciare date libere per errore.', 'Togli il calendario dalle impostazioni di :destination e conferma nella pagina "Uscita dalla piattaforma" del pannello.'],
    ],
];
