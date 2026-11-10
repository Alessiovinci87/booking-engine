# ADR-0024 — Milestone M12 "Restyling a card"

- **Stato**: Proposta
- **Data**: 2026-11-10
- **Autori**: Claude Code (stesura) su richiesta di Alessio, da verificare con Claude (chat) per Alessio
- **Documenti di specifica toccati**: 11-MILESTONES (nuova sezione M12, versione 1.9), 10-TRACEABILITY (a fine milestone); modifica l'impostazione del menu decisa in [ADR-0019](0019-milestone-m9-nuovo-pannello.md) (attività 9.1)

## Contesto

- Dopo M9 il pannello ha un menu laterale con voci raggruppate (Operativo, Impostazioni, Report) e, sotto i 1024 px, un menu che si apre con un pulsante. Le pagine usano soprattutto elenchi e tabelle.
- Il 10/11/2026 Alessio ha chiesto un restyling "più card, app, semplice e intuitiva". Sono stati preparati dei mockup di sei schermate, ognuna su computer e su telefono: Oggi, Calendario, Prenotazioni, Dettaglio prenotazione, Strutture, Altro. Dal mockup è stata ricavata la presentazione `restyling-pannello-presentazione.pdf`, e il sorgente HTML è in `docs/design/m12-restyling.html`.
- Lo stesso giorno Alessio ha approvato il restyling: "confermo il nuovo restyling.. procedi".

## Decisione

Si aggiunge la milestone **M12 "Restyling a card"**, da sviluppare dopo la verifica di M11 sul branch `m12-restyling-card`. La milestone porta nel pannello del gestore l'impostazione dei mockup approvati.

**Perimetro: solo il pannello del gestore e solo la presentazione** (come in M9).
- Il backend non cambia: API, codici di errore, stati e dati restano quelli di 01–09. Ogni schermata mostra solo dati che le API esistenti già restituiscono.
- Le azioni nelle card (per esempio "Approva" e "Rifiuta" in "Oggi") chiamano gli stessi endpoint di oggi, con le stesse conferme, la stessa ri-autenticazione e le stesse chiavi di idempotenza.
- Restano esclusi la pagina dell'ospite, la vista incorporabile, la pagina del preventivo e l'area della piattaforma (M11).
- Non si aggiungono librerie: icone SVG inline, componenti di `resources/js/shared/ui.tsx` (ADR-0017), Tailwind come in ADR-0006.
- **Carattere**: resta lo stack di sistema (`--font-sans`). I mockup usano Inter da Google Fonts, ma una richiesta a Google violerebbe la CSP (`font-src 'self'`) e trasmetterebbe l'indirizzo IP del gestore a terzi (09). Una copia locale di Inter si potrà valutare in futuro, con una sua ADR.

Le attività sono le seguenti.
- **12.1 Elementi di base**: token di colore e superficie aggiornati in `theme.css` (sfondo `#f4f6f8`, card bianche con raggio di 16 px e ombra leggera). In `shared/ui.tsx` si aggiungono i componenti Card, card numerica, card di elenco, filtro a pillola e riquadro della data. Gli stati usano sempre colore e parola insieme.
- **12.2 Navigazione**:
  - su computer, menu laterale con cinque voci (Oggi, Calendario, Prenotazioni, Strutture, Altro), con i contatori di oggi;
  - sotto i 1024 px, barra in basso con quattro voci (Oggi, Calendario, Prenotazioni, Altro), che sostituisce il menu a scomparsa;
  - nuova pagina `/app/altro`, con un riquadro per ogni sezione secondaria (Pagamenti, Preventivi, Calendari esterni, Prenotazioni dirette, Statistiche, Conflitti, Dati degli ospiti, Accesso di supporto, Account, e su telefono anche Strutture), ciascuno con lo stato ricavato dalle API esistenti.
  - Gli indirizzi delle pagine non cambiano.
- **12.3 Oggi**: card numeriche (arrivi, partenze, da fare, occupazione) e card "Da fare" con l'azione nella card. Poi gli arrivi e le partenze, e l'occupazione dei prossimi 14 giorni per struttura.
- **12.4 Calendario**: su computer, griglia di 14 giorni con tutte le unità e le prenotazioni come barre colorate per canale e stato; su telefono, mese di una sola unità con l'elenco delle prenotazioni del mese.
- **12.5 Prenotazioni e dettaglio**:
  - l'elenco diventa una serie di card, con filtri a pillola e ricerca;
  - il dettaglio è fatto di card per soggiorno, importi (righe di prezzo, acconto, saldo, pagato), ospite (con le note) e azioni. Su telefono le azioni principali stanno fisse in basso.
  - La cronologia mostra solo le date già disponibili (creazione, scadenze). Una cronologia completa richiederebbe un endpoint nuovo ed è esclusa.
- **12.6 Strutture**: una card per struttura con foto, stato (Pubblicata o Bozza), numero di unità e azioni ("Gestisci", "Link e QR"). Per le bozze, le voci mancanti si mostrano come oggi, dopo il tentativo di pubblicazione (`details.missing`). Un riepilogo di avanzamento senza quel tentativo richiederebbe un campo nuovo nelle API ed è escluso.
- **12.7 Pagine restanti**: Preventivi, Pagamenti, Calendari esterni, Prenotazioni dirette, Statistiche, Conflitti, Dati degli ospiti, Accesso di supporto, Account e le pagine di struttura e unità passano alle card, con l'intestazione comune di M9.

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| Iniziare subito, interrompendo M11 prima di 11.5 | Il piano è vincolante: una milestone alla volta (11-MILESTONES, CLAUDE.md regola 3). Si può fare solo se Alessio decide esplicitamente di sospendere M11 |
| Inter da Google Fonts, come nei mockup | Richiesta esterna bloccata dalla CSP e trasferimento dell'IP del gestore a Google (09) |
| Libreria di componenti (shadcn, Headless UI, ecc.) | Nuova dipendenza per componenti semplici; ADR-0017 la esclude |
| Endpoint nuovi (cronologia, avanzamento della pubblicazione) | Cambierebbero il contratto (07); da proporre a parte se il restyling ne mostra il bisogno |
| Restyling anche della pagina dell'ospite | Non richiesto e già rifatta in M8 e M10; da decidere a parte |

## Conseguenze

- Nessuna migration e nessuna modifica alle API.
- Il menu raggruppato di ADR-0019 (9.1) viene sostituito: cinque voci più "Altro" su computer, barra in basso su telefono.
- Sotto i 1024 px la barra in basso occupa spazio fisso: le pagine aggiungono un margine inferiore e le azioni fisse in basso stanno sopra la barra.
- Gli E2E si aggiornano solo nei selettori e nei percorsi, mai nel comportamento verificato.
- Rischio: il passaggio di molte pagine alle card può introdurre regressioni di accessibilità. Si mitiga con axe su ogni pagina toccata.

## Impatto sui test

- Test da aggiungere: E2E della navigazione (menu laterale, barra in basso a 390 px, pagina "Altro"), delle azioni nelle card di "Oggi", dei filtri delle prenotazioni e del calendario su telefono; axe su ogni pagina toccata, su telefono e computer (zero violazioni serie o critiche).
- Test da modificare: E2E esistenti solo nei selettori e nei percorsi.
- Invarianti toccati (I1–I22): nessuno.

## Aggiornamento della specifica

- [x] 11-MILESTONES: sezione M12, versione 1.9
- [ ] 10-TRACEABILITY: righe di M12 a fine milestone
- [ ] Stato "Accettata" alla verifica di M12
