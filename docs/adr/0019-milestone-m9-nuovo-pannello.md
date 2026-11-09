# ADR-0019 — Milestone M9 "Nuovo pannello"

- **Stato**: Accettata (verifica di M9, 2026-11-09)
- **Data**: 2026-11-08
- **Autori**: Claude Code (stesura) su richiesta di Alessio, verificata da Claude (chat) per Alessio
- **Documenti di specifica toccati**: 11-MILESTONES (nuova sezione M9, versione 1.5), 10-TRACEABILITY

## Contesto

- M8 ha reso coerenti colori, componenti, accessibilità e telefono, ma ha lasciato l'impostazione del pannello com'era: un'intestazione con otto voci in riga, che su uno schermo di 1400 px va a capo (nome del tenant su quattro righe, "Esci" su una riga sua), pagine in una colonna stretta e nessuna pagina iniziale.
- Guardando il pannello in locale, Alessio ha giudicato l'aspetto non adatto a un prodotto da vendere ai gestori (08/11/2026).
- Un prototipo cliccabile con dati finti (menu laterale, pagina "Oggi", prenotazioni con schede e dettaglio, calendari OTA con procedura guidata) è stato approvato da Alessio lo stesso giorno: "così è molto meglio, crealo così".

## Decisione

Si aggiunge la milestone **M9 "Nuovo pannello"**, sviluppata sul branch `m9-nuovo-pannello` (da `m8-qualita-frontend`), che porta nel pannello l'impostazione del prototipo.

**Perimetro: solo il pannello e solo la presentazione.**
- Nessun cambio del backend: API, codici di errore, stati e dati restano quelli di 01–09. La pagina "Oggi" usa soltanto le API esistenti (prenotazioni, conflitti, calendari importati ed esportati, metriche).
- Pagina ospite, vista incorporata e pagina del preventivo non cambiano.
- Nessuna libreria nuova: icone SVG inline nel progetto, componenti di `resources/js/shared/ui.tsx` (ADR-0017).

Attività:
- **9.1 Menu laterale**: logo, struttura corrente, voci raggruppate (Operativo, Impostazioni, Report) con icone, contatori per richieste da approvare e conflitti aperti, segnale per i calendari non sincronizzati, account con email ed "Esci" in fondo. Sotto i 1024 px diventa un menu che si apre con un pulsante.
- **9.2 Pagina "Oggi"** come pagina iniziale (`/app`): "Da fare" (richieste da approvare con la scadenza, conflitti aperti, calendari non sincronizzati), numeri principali, arrivi e partenze di oggi e domani, occupazione dei prossimi 14 giorni per alloggio. L'elenco delle strutture passa a `/app/strutture`.
- **9.3 Prenotazioni**: schede per stato con contatori, ricerca, dettaglio laterale della prenotazione selezionata con le azioni principali; la pagina di dettaglio resta per le operazioni complete.
- **9.4 Calendari OTA**: una scheda per OTA collegata con lo stato nei due versi (riceviamo le loro prenotazioni / loro ricevono le nostre) e una procedura guidata in tre passi per collegarne una nuova (scegli l'OTA, incolla il loro indirizzo, copia il nostro).
- **9.5 Pagine uniformi**: intestazione comune (titolo, descrizione, azioni a destra) e tutta la larghezza disponibile nelle altre pagine del pannello.

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| Ritocchi all'intestazione attuale | Non risolve la mancanza di una pagina iniziale né il menu che non scala con le voci. |
| Libreria di componenti o di icone | Un'altra dipendenza per poche icone e componenti già presenti; ADR-0017 la esclude. |
| Endpoint nuovo per la pagina "Oggi" | Cambierebbe il contratto delle API (07) senza necessità: i dati si ricavano da quelle esistenti. Da rivalutare se le chiamate diventano troppe. |
| Rinviare dopo il pilota | Il pannello è la prima cosa che il gestore vede nelle demo e al primo accesso. |

## Conseguenze

- Nessuna migration e nessuna modifica alle API.
- La pagina iniziale del pannello diventa "Oggi"; l'elenco delle strutture si sposta da `/app` a `/app/strutture` (le pagine `/app/strutture/{id}` restano).
- Gli E2E che usano il vecchio menu o l'elenco delle strutture su `/app` si aggiornano nei selettori e nei percorsi, mai nel comportamento verificato.
- La pagina "Oggi" fa più richieste in parallelo all'apertura; si misura nel rapporto.

## Impatto sui test

- Test da aggiungere: E2E del menu laterale (voci, contatori, menu da telefono), della pagina "Oggi" (richiesta da approvare, conflitto, arrivi), delle schede delle prenotazioni e della procedura guidata dei calendari; axe su ogni nuova pagina (zero violazioni serie o critiche, come da M8).
- Test da modificare: E2E esistenti solo nei selettori e nei percorsi.
- Invarianti toccati: nessuno.

## Aggiornamento della specifica

- [x] 11-MILESTONES: sezione M9, versione 1.5
- [x] 10-TRACEABILITY: righe di M9 a fine milestone
- [x] Versione della specifica incrementata alla verifica di M9 (specifica 1.2, 11-MILESTONES 1.6)
