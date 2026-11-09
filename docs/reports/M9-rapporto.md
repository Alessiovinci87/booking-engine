# Rapporto M9 — Nuovo pannello

Data: 08/11/2026 · Branch: `m9-nuovo-pannello` (da `m8-qualita-frontend`) · PR #91, unita in `main` dopo la verifica del 09/11/2026

## Esito
**Completata.** Fatte le attività 9.1–9.5, con un commit per attività che riporta `Closes #N` (issue #86–#90). Motivazione e confini sono in **ADR-0019 (Proposta)**: il pannello riprende l'impostazione del prototipo approvato l'08/11/2026. Cambia solo la presentazione del pannello: nessun cambio del backend, nessuna API nuova, nessuna libreria nuova.

Criteri di uscita di M9 (11):
- **E2E esistenti verdi**: serie completa `m2-panel m3-guest m5-quote m6-acceptance m6-password m8-quality m9-panel` con `--workers=1`: 23 test passati e 1 saltato (Lighthouse, che parte solo con `LIGHTHOUSE=1`).
- **Zero violazioni axe serie o critiche, anche sulle pagine nuove**: nella serie di chiusura le 75 pagine registrate in `axe.jsonl` hanno 0 violazioni, di qualsiasi gravità. Le pagine nuove sono 6: `m9-menu-laterale`, `m9-oggi`, `m9-prenotazioni`, `m9-calendari`, `m9-calendari-procedura`, `m9-menu-telefono`.
- **Rapporto con screenshot prima e dopo del pannello**: elenco più sotto. Le cartelle `storage/m9-prima` e `storage/m9-dopo` non sono committate.

## Attività
| # | Stato | Issue | Commit | Note |
|---|---|---|---|---|
| — | Piano | — | `194e765` | 11 versione 1.5 con la sezione M9; ADR-0019 Proposta. |
| 9.1 | Fatta | #86 | `2a7518d` | Menu laterale. |
| 9.2 | Fatta | #87 | `277c282` | Pagina "Oggi" come pagina iniziale; strutture in `/app/strutture`. |
| 9.3 | Fatta | #88 | `8a79ce9` | Prenotazioni con schede per stato e dettaglio laterale. |
| 9.4 | Fatta | #89 | `d1d77d4` | Calendari OTA: una scheda per OTA e procedura guidata. |
| 9.5 | Fatta | #90 | `7e8fd32` | Intestazione comune e tutta la larghezza; griglia di "Oggi" raggiungibile da tastiera. |
| — | Chiusura | — | commit del rapporto | Rapporto, tracciabilità, screenshot fuori dal repository. |

**9.1 — menu laterale** (`PanelLayout.tsx`, `panelAlerts.ts`, `icons.tsx`)
- Logo, nome del gestore e riquadro della struttura: con una sola struttura porta alla struttura, con più strutture a "Vedi tutte (N)".
- Voci in tre gruppi (Operativo, Impostazioni, Report), ognuna con la sua icona.
- Contatori delle richieste da approvare o con incasso non riuscito e dei conflitti aperti, più un punto arancione sui calendari OTA non sincronizzati. Il nome di ogni voce resta lo stesso: il contatore arriva agli screen reader come descrizione (`aria-describedby`).
- Account con l'email ed "Esci" in fondo al menu.
- Sotto i 1024 px il menu si apre con il pulsante "Menu" e si chiude con Esc, con il pulsante "Chiudi" o cambiando pagina.

**9.2 — pagina "Oggi"** (`TodayPage.tsx`)
- Da fare: richieste con la scadenza, conflitti aperti, calendari non sincronizzati.
- Numeri principali: arrivi e partenze di oggi, occupazione dei prossimi 14 giorni, fatturato diretto del mese.
- **Definizione dell'occupazione dei prossimi 14 giorni**: notti vendute diviso notti disponibili, per tutte le unità, da oggi compreso per 14 notti. Arrotondata all'intero.
  - **Vendute**: notti con una prenotazione confermata o con un evento attivo importato da un'OTA. Le eco delle nostre prenotazioni confermate restano escluse.
  - **Disponibili**: tutte le notti del periodo tranne quelle con un blocco manuale.
  - **In attesa**: notti tenute da una richiesta da approvare o da una prenotazione in attesa di pagamento o di incasso. Si mostrano a parte ("N in attesa") e non entrano nelle vendute. Restano nelle disponibili, perché possono ancora non diventare vendute.
  - Se una notte ha più stati vale questo ordine: blocco manuale, confermata, OTA, in attesa.
  - Correzione prima della verifica: la prima versione contava come vendute anche le notti in attesa.
- Arrivi e partenze di oggi e domani.
- Griglia dei prossimi 14 giorni, una riga per unità.
- Usa solo API esistenti: elenco prenotazioni, conflitti, calendari, metriche e calendario dell'unità.

**9.3 — prenotazioni** (`ReservationsPage.tsx`)
- Schede Tutte, Da gestire, In attesa di pagamento, Confermate e Chiuse, ognuna con il suo contatore (con "+" oltre i 50 della prima pagina).
- Filtri compatti per codice, periodo e unità.
- Stato della scheda, filtri e riga selezionata restano nell'URL.
- Dettaglio laterale della riga selezionata: ospite, unità, canale, date, ospiti, totale, incassato, stato del pagamento, scadenza. Ha un pulsante per aprire la prenotazione oppure, per le richieste, "Approva o rifiuta".

**9.4 — calendari OTA** (`CalendarsPage.tsx`)
- Una scheda per ogni OTA collegata, con i due versi: "Riceviamo le prenotazioni di X" (calendario importato) e "X riceve le nostre" (calendario esportato dedicato).
- Ogni scheda ha uno stato complessivo: collegata nei due versi, in un solo verso, da controllare. Per il verso mancante c'è l'azione che lo completa.
- Procedura guidata in tre passi: scegli l'OTA, incolla il loro indirizzo (passo facoltativo), copia il nostro.
- Stessi controlli di prima: l'indirizzo passa da `SafeHttpFetcher`, l'unità passa a "su richiesta" se serve, un calendario esportato per destinazione. La checklist di collegamento non cambia.

**9.5 — pagine uniformi** (`PageHeader.tsx`)
- `PageHeader` (titolo, descrizione, azioni a destra) e `pageClass` (larghezza fino a 80rem, margini uniformi) in tutte le pagine del pannello.
- Restano strette solo la pagina stampabile dei dati dell'ospite e la 404.

## Screenshot prima e dopo
- **Prima**: `storage/m9-prima`, 17 screenshot del pannello presi dalla chiusura di M8 (`storage/m8-dopo`, prefisso `m8-pannello-`).
- **Dopo**: `storage/m9-dopo`, 74 screenshot della serie completa di chiusura più `axe.jsonl` e `m8-findings.json`. Il pannello si confronta con gli stessi nomi (`m8-pannello-*`), più `m8-pannello-oggi` e le 6 pagine `m9-*`.

| Pagina | Prima (`m9-prima`) | Dopo (`m9-dopo`) |
|---|---|---|
| Pagina iniziale | `46-m8-pannello-strutture` (elenco strutture) | `46-m8-pannello-oggi`, `70-m9-oggi` |
| Strutture | `46-m8-pannello-strutture` | `47-m8-pannello-strutture` |
| Prenotazioni | `48-m8-pannello-prenotazioni` | `49-m8-pannello-prenotazioni`, `71-m9-prenotazioni` |
| Calendari OTA | `53-m8-pannello-calendari` | `54-m8-pannello-calendari`, `72-m9-calendari`, `73-m9-calendari-procedura` |
| Menu | barra in alto in ogni screenshot | `69-m9-menu-laterale`, `74-m9-menu-telefono` |
| Altre pagine | `47`–`61` `m8-pannello-*` | `48`–`62` `m8-pannello-*`, stesso nome |

## Test
- **Invarianti e criteri**: nessuna invariante o criterio di accettazione cambia. La matrice 10 ha due righe nuove per M9.
- **Test aggiunti**: `tests/E2E/m9-panel.spec.ts`, con axe su ogni screenshot:
  - 9.1 menu da desktop, con i contatori confrontati con l'API;
  - 9.1 menu da telefono;
  - 9.2 "Oggi", con da fare e griglia confrontati con l'API. Le notti delle richieste da approvare e di quelle in attesa di pagamento risultano "in attesa" e quelle delle confermate "vendute"; percentuale e conteggi corrispondono alla griglia;
  - 9.3 schede, contatori, selezione, dettaglio e ricerca per codice;
  - 9.4 schede OTA e procedura guidata completa.
- **Spec aggiornati**: dopo l'accesso m3, m5, m6 e m8 aspettano il titolo "Oggi"; m2 passa dalla voce "Strutture"; m8 fotografa anche `/app/strutture`.
- **Pest completo**: 901 test passati.
- **CI**: verde su ogni commit del branch.

### Esecuzione
- `npm run typecheck` e `npm run build` puliti; `tests/Feature/Frontend` verde (testi solo da chiavi di traduzione).
- Serie E2E completa: 23 test passati, 1 saltato, 0 violazioni axe.
- Pest completo (`composer test`): 901 test passati (7088 asserzioni).

## Scostamenti dalla specifica
- Nessuno sul comportamento.

## Scelte minori prese
- **Dettaglio laterale senza operazioni proprie** (9.3): il riquadro porta alla pagina di dettaglio con l'azione principale ("Approva o rifiuta", "Apri la prenotazione"). Approvare, rifiutare, rimborsare e cancellare restano in un solo punto, con i loro dialoghi di conferma, invece di duplicare la logica.
- **Ricerca per codice esatto** (9.3): l'API cerca solo per codice prenotazione. Per cercare per nome dell'ospite servirebbe una modifica del backend, fuori dal perimetro di M9.
- **Schede come gruppo di pulsanti** (`aria-pressed`) e non con il ruolo `tab`: filtrano lo stesso elenco e non hanno pannelli separati né navigazione con le frecce.
- **Griglia di "Oggi" focalizzabile**: su schermi stretti scorre in orizzontale; ora è una regione con etichetta raggiungibile da tastiera. axe l'aveva segnalata (`scrollable-region-focusable`) nel test pagina per pagina di m8-quality.
- **Screenshot fuori dal repository**: `storage/m9-prima` era entrata per errore nel commit di 9.1. Ora è tolta dall'indice (i file restano su disco) ed è in `.gitignore` insieme a `storage/m9-dopo`, come per M8.

## Problemi aperti e rischi
- **AC6 in m6-acceptance tra le 00:00 e le 01:00 (ora italiana)**: il seeder calcola "oggi" in UTC, il test in ora locale. In quell'ora le date dell'evento Booking differiscono di un giorno e il passo AC2/AC13 fallisce. Succede solo se il seed parte in quella fascia: la serie di chiusura è partita dopo le 01:00 ed è verde. Problema del solo test, preesistente a M9. Va allineato il calcolo delle date (seeder e test nello stesso fuso): issue #92, da risolvere dopo i merge.
- **Testi inglesi e screen reader**: valgono i controlli prima del pilota già introdotti con M8 (madrelingua, NVDA e VoiceOver).
- **Merge rinviati**: M4–M8 restano in attesa come da istruzioni. Questa PR punta a `m8-qualita-frontend`.

## Ore impiegate (stima) rispetto al previsto
Circa una giornata e mezza di lavoro equivalente, in linea con una milestone di sola presentazione.

## Decisioni dopo la verifica (09/11/2026)

- M9 approvata. ADR-0019 **Accettata** (verificata da Claude per Alessio).
- Branch riallineato su `main` dopo i merge di M7 e M8; PR #91 unita in `main` con merge commit; milestone M9 chiusa.
