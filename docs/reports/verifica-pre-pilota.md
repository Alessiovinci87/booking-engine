# Verifica pre-pilota — rapporto

Data: 09/11/2026 · Branch: `verifica-pre-pilota` (da `m9-nuovo-pannello`) · PR: #98 (unita in `main` dopo la verifica di M7, M8 e M9)

Scopo: controllare prima del pilota che invarianti (I1–I22) e criteri di accettazione (AC1–AC19) abbiano test veri, eseguiti in CI, che provano anche i casi non felici. La campagna non aggiunge funzioni. Corregge solo i difetti evidenti, ciascuno con il test che lo dimostra. I difetti che richiedono una scelta, che cambiano un comportamento concordato o che toccano pagamenti e inventario oltre una riga restano aperti: per ciascuno c'è una issue e un test segnato "atteso-fallito".

## In sintesi

| | Prima | Dopo |
|---|---|---|
| Test Pest in CI | 908 (7098 asserzioni) | 979 (7493 asserzioni), tutti verdi |
| Durata della suite Pest in CI | 107 s | 128 s |
| Durata della suite Pest in locale (Windows) | circa 11 min | 13,5 min (810 s, 979 test verdi) |
| Spec E2E | 9 | 10 (`pre-pilot-flows.spec`) |
| Difetti corretti | — | 2 (#92 fusi orari, Idempotency-Key su 9 POST) |
| Difetti aperti con issue e test atteso-fallito | — | 4 (#99, #100, #101, #102), poi decisi e corretti (ADR-0020) |

CI: ogni commit spinto è verde, oppure è stato annullato perché superato dal push successivo (gruppo di concorrenza del workflow). In quel caso il commit successivo, che lo contiene, è verde. Ultimo run sul branch: verde.

## Test aggiunti per area

| Area | Test | Esito |
|---|---|---|
| a. Concorrenza | `Feature/MixedConcurrencyTest`: 20 processi PHP veri sulle stesse notti, mescolando 5 prenotazioni dirette, 5 accettazioni di preventivi diversi, 5 blocchi manuali e 5 prenotazioni manuali | verde: 1 vincitore, 19 `DATES_UNAVAILABLE`, una sola occupazione attiva, preventivi perdenti ancora `SENT` senza tentativi consumati |
| b. Isolamento tra tenant | `Feature/TenantIsolationRouteSweepTest`: ogni rotta del pannello con parametri, con gli ID di un altro tenant completo; elenchi; link firmati; token pubblici; ICS via HTTP; impronta del tenant vittima prima e dopo | verde (5 test) |
| c. Ruoli | `Feature/Auth/RoleScopeTest`: il provisioning crea solo OWNER; non esistono rotte per i membri; `role` in `/admin/me` | verde; atteso-fallito **#100** (STAFF/MANAGER su uscita, export e onboarding Stripe) |
| d. Webhook Stripe | `Feature/Payments/WebhookReplayTest`: limite della tolleranza della firma (280 s sì, 310 s no), payload alterato, segreto diverso, JSON non valido, stesso evento reinviato 5 giorni dopo, evento mai visto arrivato 3 giorni dopo, evento vecchio e falsificato | verde (5 test); si aggiungono ai 12 di `WebhookIdempotencyTest` |
| e. Idempotency-Key | `Feature/Api/IdempotencyRoutesTest`: catalogo delle rotte POST, replay, 422 su corpo diverso, una sola capture sul gateway | verde dopo la correzione (vedi difetti); **#99** per le POST di configurazione |
| f. Macchine a stati | `Feature/StateMachines/StateMachineGuardsTest`: Payment, Refund, Quote e InventoryConflict confrontati con le tabelle di 03 | verde (9 test); atteso-fallito **#101** |
| g. iCal | `Feature/Calendar/IcalRobustnessTest`: primo giro vuoto, 1500 eventi, redirect verso IP interni scritti come letterali (metadata, loopback, privati, IPv6, IPv4 mappato), redirect verso http, evento senza UID | verde (9 test) |
| h. Date e fusi | `Feature/Dates/CancellationRefundBoundaryTest` (limite di FLEXIBLE_7D al secondo: ora solare e legale, cambio dell'ora, fine mese, anno bisestile, New York); `Feature/Dates/QuoteCheckInTimezoneTest` (check-in alle 00:30 italiane); `DemoSeederTest` per #92 | verde |
| i. Privacy | `AnonymizationCoverageTest`: dopo erase, scansione di **ogni** colonna text/varchar/json/jsonb leggibile, non solo `#[PersonalData]`; `tests/Support/scan-logs.php`, nuovo passo di CI dopo la suite (email non mascherate, telefoni, nomi degli ospiti dei test); `Privacy/IdempotencyCachePrivacyTest` | catalogo pulito; log della suite pulito (in CI: 201 righe, 13 nomi controllati); atteso-fallito **#102** |
| j. Conservazione | `Privacy/RetentionBoundaryTest`: B, E, F, G al giorno o al secondo esatto del limite; audit `retention.run` uguale al rapporto e senza dati personali; seconda esecuzione senza righe | verde (3 test) |
| k. Email IT/EN | `Communications/OutboxRenderTest`: i 19 tipi della prenotazione resi davvero dal gestore, in IT e in EN, senza segnaposto né chiavi rimasti e con il saluto nella lingua giusta; controllo statico dei segnaposto per calendari e preventivi | verde |
| Lacune dei criteri | `Feature/AcceptanceGapsTest`: AC2 (stesso UID in tutti e 3 i feed via HTTP, dal checkout alla conferma), AC4 (rifiuto e scadenza: email e date di nuovo prenotabili), AC6 (notti dell'evento fuori dalla prenotazione bloccate), AC7 (UNHEALTHY non libera date), AC14 (23 h 59 occupa ancora, 24 h + 1 s libera), I9 (rimborso e annullo con esito sconosciuto riusano la stessa chiave) | verde (8 test) |
| 9. E2E | `E2E/pre-pilot-flows.spec`: prenotazione immediata dal desktop (anche EN), richiesta approvata dal telefono, cancellazione con rimborso dal telefono ed email, uscita con feed FROZEN e poi RETIRED (410); axe su ogni pagina | verde: 5 test su 5 (con `m2-panel`), 24 controlli axe senza violazioni |

### Flussi E2E richiesti e dove sono coperti

| Flusso | Telefono | Desktop |
|---|---|---|
| Prenotazione immediata | `m3-guest-booking` | `pre-pilot-flows` |
| Richiesta approvata | `pre-pilot-flows` (gestore) | `m6-acceptance` (gestore) |
| Richiesta rifiutata | `m6-acceptance` (ospite) | `m6-acceptance` (gestore) |
| Preventivo inviato e accettato | `m5-quote` (ospite) | `m5-quote` (gestore) |
| Preventivo scaduto | — | — : non riproducibile nel browser senza spostare l'orologio del server; coperto dai test Feature (AC8, I8) e tra le prove con Alessio |
| Cancellazione con rimborso | `pre-pilot-flows` | `m6-acceptance` |
| Conflitto OTA e risoluzione | `pre-pilot-flows` (pagina in sola lettura, axe) | `m6-acceptance` (presa in carico e chiusura) |
| Uscita con feed FROZEN e RETIRED | `pre-pilot-flows` (pagina, axe) | `pre-pilot-flows` |

axe (WCAG 2.2 AA, violazioni serie o critiche bloccanti) gira su ogni `snap()` di tutti gli spec.

## Difetti

### Corretti (commit "fix: …" con il test che li dimostra)

1. **#92 — giorni contati in fusi diversi** (`4d0701a`). Il seeder demo contava i giorni in UTC, gli E2E nell'ora locale di Node: tra mezzanotte e l'una (le due con l'ora legale) le date erano sfasate di un giorno. Ora c'è `DemoSeeder::today()` in Europe/Rome, gli E2E usano `inDays()` nello stesso fuso e il setup globale si ferma se le due date divergono.
2. **Idempotency-Key mancante su 9 POST che cambiano stato** (`842c28d`): conflitti (presa in carico, risoluzione, ignora), eventi esterni (rimozione, "non è un'eco"), rotazione del feed, uscita (avvio, conferma della rimozione), revoca dell'accesso di supporto. 07 la richiede su ogni POST che cambia stato.

### Aperti alla fine della campagna, poi decisi ([ADR-0020](../adr/0020-difetti-verifica-pre-pilota.md))

| Issue | Problema | Decisione e commit |
|---|---|---|
| #99 | Le POST di configurazione (strutture, unità, tariffe, foto…) non chiedono la Idempotency-Key | Chiave obbligatoria su ogni POST che crea una risorsa, non su PUT/PATCH/DELETE (`6567c08`) |
| #100 | Ruoli MANAGER/STAFF senza policy: oggi nessuno li crea, ma se esistessero potrebbero avviare l'uscita, esportare il tenant e aprire l'onboarding Stripe | Negazione predefinita: 403 per ogni ruolo diverso da OWNER su 20 rotte (`c3609d7`) |
| #101 | `RefundStateMachine` accetta FAILED→SUCCEEDED e SUCCEEDED→FAILED fuori da `markOffline` / `markReversedByProvider` | Esiti del fornitore solo da PENDING (`450085d`) |
| #102 | La cache dell'Idempotency-Key conserva per 24 ore risposte con nome, email e telefono dell'ospite, anche dopo l'anonimizzazione | Voci collegate all'ospite e cancellate dall'anonimizzazione (`ab979a7`) |

I quattro test atteso-fallito sono ora verdi.

### Osservazioni minori (decise dopo la verifica: `517f1dc`, `c8ce204`)

- Date leggibili nelle email (IT "10/07/2027", EN "10 July 2027"), scadenza del preventivo e "oggi" lato server nel fuso della struttura, durate di 09 in mesi di calendario (`retention_months`): corretti in `517f1dc`, con test.
- iCal di Airbnb realistico (DESCRIPTION con URL della prenotazione e ultime cifre del telefono): solo date, UID e sommario ridotto in database, nulla nei log e nel pannello (`c8ce204`, `Calendar/AirbnbIcalPrivacyTest`). Nessuna modifica al codice.

Testo originale delle osservazioni:

- **Prestazioni dell'import iCal**: circa 60 ms per evento in locale su Windows (1500 eventi in 91 s, 3000 in 227 s), con la transazione aperta per tutto il giro. Con i feed reali (decine o centinaia di eventi) non è un problema; un feed anomalo di migliaia di eventi terrebbe a lungo i lock. Da misurare su staging.
- **"24 mesi" e 730 giorni**: 09 parla di 24 mesi, `RetentionPolicy` usa giorni (730). Con un 29 febbraio di mezzo la differenza è di un giorno. I valori sono comunque provvisori, in attesa del professionista.
- **Il giorno del limite di conservazione è calcolato in UTC**, non nel fuso della struttura; lo stesso vale per "oggi" in `GuestPrivacyService` (blocco dell'erase), `TenantExportBuilder` (prenotazioni future) e `Public/ReservationController` (scadenza del link a 90 giorni). Differenza massima: un giorno, di notte.
- **Il pannello e la pagina ospite** calcolano "oggi" nel fuso del browser (`resources/js/panel/dates.ts`, `BookingPage.tsx`), non in quello della struttura. Un ospite all'estero vede il calendario dal proprio "oggi"; il server resta l'arbitro.
- **Le email mostrano le date in formato ISO** (`2027-07-10`) sia in italiano sia in inglese, e la scadenza del preventivo in UTC con la scritta "(UTC)". È corretto, ma poco leggibile: da valutare nella lettura dei testi.
- **AC12 / I10 (ripristino del backup)**: `Ops/BackupRestoreCheck` non esiste. Era stato spostato a 6.4 (rapporto M6) perché dipende dall'hosting e dallo storage dei backup. È l'unico criterio senza test automatico; in 10-TRACEABILITY ora è segnato come "non ancora scritto".

## Copertura in 10-TRACEABILITY (versione 1.8)

- Aggiunti i test nuovi alle righe AC2, AC4–AC11, AC14, AC18, I1, I3, I5, I6, I9, I19, I21 e I22.
- Corretti i nomi di spec E2E che non esistevano: `setup-property.spec` (AC1, già coperto da `m2-panel`), `instant-booking.spec` (AC2) e `request-approve.spec` (AC3), sostituiti da `pre-pilot-flows.spec`.
- `Ops/BackupRestoreCheck` (AC12, I10) segnato come non ancora scritto.

Stato: ogni AC e ogni I ha almeno un test in CI, tranne AC12/I10 (blocco esterno, sopra). I test con Stripe vero (`tests/Stripe`, notturni) e gli E2E girano fuori dalla CI per richiesta: i primi nel workflow notturno, i secondi in locale (ADR-0014).

## Prove da fare con Alessio

| # | Prova | Scopo | Passi | Risultato atteso | Durata |
|---|---|---|---|---|---|
| 1 | Pagamento nel browser con le carte di test | Verificare il checkout Stripe vero, con le pagine e i redirect reali | Ambiente locale con `stripe listen`, prenotazione immediata dalla pagina ospite. Carta `4242 4242 4242 4242` → pagata; `4000 0025 0000 3155` → 3D Secure, si completa la verifica; `4000 0000 0000 9995` → rifiutata; poi una richiesta (Trilocale) con `4242` e approvazione dal pannello | 4242: "Prenotazione confermata" entro pochi secondi, email all'ospite. 3155: conferma dopo il 3DS. 9995: messaggio di carta rifiutata, prenotazione non confermata, date di nuovo libere alla scadenza. Richiesta: "Da approvare", poi "Confermata" con incasso visibile nella dashboard Stripe di test | 30 min |
| 2 | Approvare una richiesta dal telefono | Controllare che il gestore riesca a decidere da mobile | Accedere al pannello dal telefono (con MFA), aprire la notifica o "Prenotazioni" → "Da approvare", approvare una richiesta e rifiutarne un'altra | Pulsanti raggiungibili senza zoom; conferma e rifiuto in due tocchi; stato aggiornato; email all'ospite in casella | 15 min |
| 3 | Telefono vero | Verificare ciò che l'emulazione non vede: tastiera, autocompletamento, Apple Pay/Google Pay, rotazione | Su un iPhone e su un Android: pagina della struttura, scelta delle date, modulo, pagamento con carta di test, pagina di ritorno; rotazione dello schermo; rete lenta | Niente scorrimento orizzontale, tastiera giusta per email e telefono, il calendario si usa con il pollice, la pagina di ritorno arriva a "confermata" | 30 min |
| 4 | Lettori di schermo: NVDA (Windows) e VoiceOver (iPhone/Mac) | axe trova solo una parte dei problemi: serve l'ascolto reale | Con NVDA su Chrome e VoiceOver su Safari: navigare la pagina ospite con i titoli, scegliere le date con le frecce, compilare il modulo, ascoltare gli errori; nel pannello, approvare una richiesta | Ogni controllo ha un nome comprensibile; le date annunciano disponibilità e prezzo; gli errori si leggono e portano al campo; nessun punto da cui non si esce | 45 min |
| 5 | Lettura dei testi in inglese | Tono e correttezza per gli ospiti stranieri | Pagina ospite in inglese (tutti i passi), le email EN dalla casella `/dev/mail` (conferma, cancellazione, rimborso, preventivo) e la pagina della prenotazione | Nessun testo italiano rimasto, inglese britannico coerente, date e importi leggibili (vedi osservazione sul formato ISO) | 30 min |
| 6 | Collegare un calendario OTA di prova | Verificare il collegamento iCal con un'OTA reale prima del pilota | Su un account Booking.com o Airbnb di prova: importare il nostro feed nell'OTA, incollare il loro URL nel pannello (procedura guidata in tre passi), creare un blocco sull'OTA e una prenotazione da noi | Il blocco OTA compare da noi entro 10–15 minuti; la nostra prenotazione compare sull'OTA alla loro lettura successiva (anche ore); nessuna eco; nessun dato dell'ospite nel feed | 1 h (più l'attesa dell'OTA) |
| 7 | "Il Giardino di Bruna" nella demo locale | Provare il pannello con i dati della prima struttura pilota | Creare il tenant e la struttura con testi, foto, unità, tariffe, stagioni e politica di cancellazione reali; pubblicare; fare una prenotazione di prova e un preventivo | Pagina ospite corretta in IT/EN; prezzi uguali al listino della struttura; preventivo ricevuto e accettabile; elenco di ciò che manca o confonde | 1 h 30 min |
| 8 | Preventivo scaduto | Il flusso che l'E2E non può riprodurre | Inviare un preventivo con la validità più breve consentita; aprire il link dopo la scadenza | Pagina "preventivo scaduto", nessun pulsante di pagamento; il gestore lo vede scaduto e può inviarne uno nuovo | 10 min (più l'attesa) |

## Tempi

- Suite Pest in CI: 128 s (979 test). Passo nuovo di scansione dei log: meno di 1 s.
- Suite Pest in locale (Windows, Docker Desktop): 810 s (13,5 min), 979 test verdi.
- E2E `m2-panel` + `pre-pilot-flows` in locale: 3,7 min (5 test).
- I test più lenti tra quelli nuovi: import di 1500 eventi (circa 90 s in locale) e concorrenza mista (processi PHP reali).

## Commit della campagna

`4d0701a` fix #92 · `842c28d` fix Idempotency-Key · `c8d3fce` date e fusi · `3b76cc2` ruoli · `f7ca208` isolamento · `2a62575` macchine a stati · `63fbd6a` concorrenza mista · `75750ef` webhook · `46cb323` iCal · `861bf7c` privacy · `558d6fb` conservazione · `a588ae7` email · `fe4412d` lacune dei criteri · più il commit con E2E, matrice e questo rapporto.
