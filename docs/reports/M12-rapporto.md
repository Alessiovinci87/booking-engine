# Rapporto M12 — Restyling a card

Data: 10/11/2026 · Branch: `m12-restyling-card` (da `main`) · PR #132 verso `main`, verificata e approvata il 10/11/2026; nessun merge. Deploy sullo staging dal branch, chiesto da Alessio prima del merge (sotto)

## Esito
**Completata.** Fatte le attività 12.1–12.10, con un commit per attività che riporta `Closes #N` (issue #122–#131). Motivazione e confini sono in **ADR-0024 (Proposta)**.
- **12.1–12.7**: solo pannello del gestore e solo presentazione. Nessun cambio del backend: nessun file in `app/`, `database/`, `routes/`, `config/` o `lang/` toccato da quei commit. Nessuna libreria nuova (`package.json`, `composer.json` e i lock invariati). Nessuna richiesta a domini esterni: CSP invariata, carattere di sistema.
- **Azioni**: stesse conferme, stessa ri-autenticazione e stesse chiavi di idempotenza di prima.
- **12.8–12.10**: area della piattaforma, aggiunte da Alessio all'apertura della milestone. 12.8 e 12.9 toccano il backend, con migration e test, come previsto dall'aggiornamento di ADR-0024 e di 11-MILESTONES (1.10).

Criteri di uscita di M12 (11):
- **E2E completa con `--workers=1`**: 45 test passati e 6 saltati (22,8 minuti), nessun fallimento. I saltati sono quelli delle milestone precedenti: 3 di m4, perché servono Stripe in modalità test e `stripe listen`; Lighthouse (`LIGHTHOUSE=1`); i 2 di cattura degli screenshot (`M12_SHOTS`). Gli spec esistenti sono modificati solo nei selettori e nei percorsi.
- **axe**: nella serie completa i 148 controlli registrati in `axe.jsonl` hanno 0 violazioni, di qualsiasi gravità. Ogni pagina toccata è controllata sia su computer sia su telefono.
- **Test PHP**: `composer test` 1101 passati, `composer lint` e `composer analyse` (Larastan 8) verdi; typecheck verde.
- **CI**: verde sull'ultimo commit del codice (`6920860`, [run 42890507352](https://github.com/Alessiovinci87/booking-engine/actions/runs/42890507352)); il commit del rapporto cambia solo documenti e lo spec di cattura, il suo esito è nella PR.
- **Screenshot prima e dopo** delle sei schermate dei mockup e dell'area della piattaforma, su computer e telefono: elenco più sotto. Sono fuori dal repository, come per M8 e M9.

## Attività
| # | Stato | Issue | Commit | Note |
|---|---|---|---|---|
| — | Piano | — | `56dd5a4` | ADR-0024 Proposta aggiornata con 12.8–12.10; 11-MILESTONES 1.10; `storage/m12` ignorata da git. |
| 12.1 | Fatta | #122 | `0d93e7d` | Token di superficie e componenti a card. |
| 12.2 | Fatta | #123 | `1820ead` | Menu a cinque voci, barra in basso, pagina "Altro". |
| 12.3 | Fatta | #124 | `d13739c` | "Oggi" a card con Approva e Rifiuta nella card. |
| 12.4 | Fatta | #125 | `5539f84` | Calendario a 14 giorni su computer, mese di un'unità su telefono. |
| 12.5 | Fatta | #126 | `f03b0c4` | Prenotazioni a card con filtri a pillola; dettaglio a card. |
| 12.6 | Fatta | #127 | `fa8731a` | Strutture a card con foto, stato, unità e azioni. |
| 12.7 | Fatta | #128 | `dadf1c9` | Pagine restanti a card. |
| 12.8 | Fatta | #129 | `7e754bc` | Amministratori della piattaforma (backend, migration, test). |
| 12.9 | Fatta | #130 | `24d05d5` | Riepilogo della piattaforma (funzione `SECURITY DEFINER`, test). |
| 12.10 | Fatta | #131 | `47ee0d4` | Area della piattaforma a card. |
| — | Correzioni | — | `4f770dc`, `4d7350c`, `6920860` | Nome di una funzione dei test, limite degli inviti negli E2E, E2E dell'ultimo amministratore (sotto). |
| — | Chiusura | — | commit del rapporto | Rapporto e spec di cattura degli screenshot. |

**12.1 — elementi di base** (`theme.css`, `shared/ui.tsx`)
- Token: sfondo `#f4f6f8`, card bianche con raggio 16 px e ombra leggera, pulsanti e campi a 12 px.
- Colori di portali, attesa e blocchi con contrasti misurati.
- Componenti: Card (anche con tono di avviso), StatCard, ListCard, ListRow, PillFilter (`aria-pressed`), DateTile (data completa per gli screen reader), ProgressBar, IconTile.
- Le etichette di stato hanno sempre colore e parola.
- La pagina dell'ospite non cambia: usa solo Alert, Skeleton e SkipLink.

**12.2 — navigazione** (`PanelLayout.tsx`, `MorePage.tsx`)
- Da 1024 px: menu laterale con Oggi, Calendario, Prenotazioni, Strutture e Altro. I contatori sono quelli di 9.1: le richieste su Prenotazioni; i conflitti e i calendari non sincronizzati su Altro.
- Sotto i 1024 px: barra in basso con quattro voci (Oggi, Calendario, Prenotazioni, Altro) al posto del menu a scomparsa.
- `/app/altro`: un riquadro per sezione, con lo stato preso dalle API esistenti. Sul telefono compaiono anche Strutture, l'area della piattaforma (per gli amministratori), l'account e l'uscita.
- Gli indirizzi delle pagine non cambiano.

**12.3 — Oggi**
- Card numeriche: arrivi, partenze, da fare, occupazione a 14 giorni, fatturato del mese. Sul telefono diventano tre card compatte.
- "Da fare" con Approva e Rifiuta nella card della richiesta: stessi endpoint del dettaglio, stessa conferma con l'avviso sulle OTA, stessa chiave di idempotenza.
- Occupazione dei prossimi 14 giorni per struttura, con lo stesso calcolo di 9.2.

**12.4 — calendario**
- Su computer: griglia di 14 giorni con tutte le unità e barre per canale e stato, con corsie per le sovrapposizioni. Date temporanee con bordo tratteggiato, conflitti con anello rosso.
- Su telefono: mese di un'unità con l'elenco delle prenotazioni del mese.
- Notte libera → nuovo blocco; blocco → dettaglio con rimozione confermata, come prima.

**12.5 — prenotazioni**
- Elenco a card con pillole di stato e conteggi, ricerca per codice, "Periodo e unità" ripiegabile.
- Dettaglio a card:
  - Soggiorno;
  - Importi: totale, incassato, da incassare, barra, caparra, saldo, righe di prezzo;
  - Pagamenti;
  - Modifiche;
  - Ospite con note;
  - Privacy;
  - Cronologia con le sole date già disponibili.
- Sul telefono le azioni stanno fisse sopra la barra in basso.

**12.6 — strutture**
- Card con la copertina della prima unità (endpoint di unità e foto già esistenti), stato Pubblicata o Bozza, numero di unità, "Gestisci" e "Link e QR".
- Per le bozze, le voci mancanti restano quelle mostrate dopo il tentativo di pubblicazione.

**12.7 — pagine restanti**
- Pagine: Preventivi, Pagamenti, Calendari OTA, Prenotazioni dirette, Metriche, Conflitti, Accessi di supporto, Account, Uscita, schede di struttura e unità.
- Tutte con la superficie a card. I numeri delle Metriche sono StatCard.
- Le tabelle stanno in un contenitore scorrevole raggiungibile da tastiera (regola axe `scrollable-region-focusable`), così sul telefono la pagina non scorre in orizzontale.

**12.8 — amministratori della piattaforma**
- **Pagina** `/app/piattaforma/amministratori`:
  - per ogni amministratore: email, verifica in due passaggi, ultimo accesso e stato;
  - "Nuovo amministratore" con invito via email: link monouso di 72 ore, password con PasswordPolicy, poi MFA obbligatoria;
  - reinvio, e copia del link solo fuori dalla produzione;
  - "Togli il permesso" con conferma e ri-autenticazione.
- **Backend**:
  - colonna `users.last_login_at`, aggiornata al completamento della MFA;
  - tabella globale `platform_admin_invitations`: solo l'hash del token più una copia cifrata, vincoli di 72 ore e di un solo esito;
  - `PlatformAdmins` e il job `SendPlatformAdminInvitation`, che porta solo ID e parte dopo il commit;
  - accettazione dalla stessa pagina `/app/invito` e dallo stesso endpoint degli inviti dei gestori.
- **Regole**:
  - nessuna membership: il pannello del tenant risponde 404;
  - `CANNOT_REMOVE_SELF`;
  - `LAST_PLATFORM_ADMIN`, con le righe degli amministratori bloccate contro le revoche incrociate;
  - audit con soli ID;
  - `platform:admin` resta per le emergenze.

**12.9 — riepilogo della piattaforma**
- `GET /admin/platform/summary` e pagina iniziale `/app/piattaforma`.
- Contenuto:
  - clienti per stato (invitato, attivo, sospeso, in uscita);
  - strutture pubblicate;
  - prenotazioni dirette confermate del mese e del precedente: numero e totale, nei mesi di Europe/Rome sulla data di conferma;
  - avvisi per cliente: solo booleani e conteggi.
- I conteggi vengono da `app_platform_activity`: `SECURITY DEFINER` di `app_migrator`, colonne solo numeriche più l'ID del tenant, con politiche `definer_lookup` di sola lettura.
- La risposta non contiene email, singole prenotazioni né dati degli ospiti.
- I Clienti passano a `/app/piattaforma/clienti`.

**12.10 — area della piattaforma a card**
- `PlatformLayout` con lo stesso schema del pannello:
  - da 1024 px menu laterale con Riepilogo, Clienti, Amministratori e "Il mio pannello" (solo per chi ha anche un tenant);
  - sotto i 1024 px testata compatta con l'uscita e barra in basso.
- **Clienti**:
  - la tabella diventa un elenco di card;
  - ogni dato ha un'etichetta visibile: senza le intestazioni di colonna, "Collegato" da solo non diceva che si trattava di Stripe;
  - tutta la card apre la scheda del cliente.
- **Scheda del cliente**: riepilogo a riquadri; invito e accordo sui dati erano già a card.

## Test
- **Invarianti e criteri coperti**: nessun invariante nuovo. Le regole nuove di 12.8–12.9 hanno test Feature e sono nella matrice di `10-TRACEABILITY.md` (righe 12.8, 12.9 e "Pannello e area della piattaforma a card").
- **Risultato CI**: verde sull'ultimo commit del codice (`6920860`, [run 42890507352](https://github.com/Alessiovinci87/booking-engine/actions/runs/42890507352)); il commit del rapporto cambia solo documenti e lo spec di cattura, il suo esito è nella PR.
- **Test aggiunti**:
  - **Feature `Platform/PlatformAdminsTest`**:
    - invito, accettazione, reinvio, link solo fuori dalla produzione, revoca;
    - `CANNOT_REMOVE_SELF` e `LAST_PLATFORM_ADMIN`, comprese le revoche incrociate;
    - isolamento (404 sui dati dei clienti);
    - audit senza email.
  - **Feature `Platform/PlatformSummaryTest`**: totali, confine del mese di Europe/Rome, avvisi, catalogo delle colonne della funzione, nessun dato personale nella risposta, isolamento.
  - **Aggiornati**: `RlsCatalogTest` (nuove politiche `definer_lookup`), `RoleScopeTest`, `TenantIsolationRouteSweepTest`, `SpaRoutesTest`.
  - **E2E `p12-pannello.spec.ts`**:
    - navigazione e "Altro";
    - azioni di "Oggi" dalla card;
    - calendario su computer e telefono;
    - prenotazioni e dettaglio;
    - strutture;
    - le 10 pagine restanti su computer e telefono.
  - **E2E `p12-piattaforma.spec.ts`**:
    - amministratori: invito, primo accesso con MFA, nessun dato dei clienti (404), revoca, divieto di togliere sé stessi e l'ultimo amministratore;
    - riepilogo;
    - area a card su computer e telefono;
    - un gestore non vede l'area.
  - **E2E esistenti**: m3, m5, m6, m9, p10, p11 e pre-pilota modificati solo nei selettori e nei percorsi.
  - **Ogni `snap()`** controlla axe. I controlli "nessuno scorrimento orizzontale" coprono tutte le pagine toccate sul telefono.

## Screenshot prima e dopo
- **Prima**: `storage/m12/prima`, presi da `main` prima di 12.1 con `M12_SHOTS=prima` (`tests/E2E/p12-cattura.spec.ts`). 21 file: 10 pagine per computer e per telefono, più il menu a scomparsa del telefono, che dopo non esiste più.
- **Dopo**: `storage/m12/dopo`, stesso spec con `M12_SHOTS=dopo`; 20 file presi dalla serie finale (m2, p11 e cattura).
- I file hanno lo stesso nome nelle due cartelle:

| Schermata | Computer | Telefono |
|---|---|---|
| Oggi | `oggi-computer.png` | `oggi-telefono.png` |
| Calendario | `calendario-computer.png` | `calendario-telefono.png` |
| Prenotazioni | `prenotazioni-computer.png` | `prenotazioni-telefono.png` |
| Dettaglio prenotazione | `dettaglio-prenotazione-computer.png` | `dettaglio-prenotazione-telefono.png` |
| Strutture | `strutture-computer.png` | `strutture-telefono.png` |
| Altro (prima: menu) | `altro-computer.png` | `altro-telefono.png` (prima anche `menu-telefono.png`) |
| Riepilogo della piattaforma | `piattaforma-riepilogo-computer.png` | `piattaforma-riepilogo-telefono.png` |
| Clienti | `piattaforma-clienti-computer.png` | `piattaforma-clienti-telefono.png` |
| Scheda del cliente | `piattaforma-scheda-cliente-computer.png` | `piattaforma-scheda-cliente-telefono.png` |
| Amministratori | `piattaforma-amministratori-computer.png` | `piattaforma-amministratori-telefono.png` |

- Prima di M12 "Altro", "Riepilogo" e "Amministratori" non esistevano: nella cartella `prima`, `altro-*` e `piattaforma-amministratori-*` mostrano "Pagina non trovata" con il menu di allora, e `piattaforma-riepilogo-*` l'elenco dei clienti, che allora stava su `/app/piattaforma`.
- Gli screenshot degli E2E con i risultati di axe (`axe.jsonl`) sono in `storage/e2e-screenshots`, anche questi non committati.

## Scostamenti dalla specifica
- Nessuno oltre ADR-0024 (Proposta), che descrive la milestone. La specifica è aggiornata con 12.8–12.9:
  - 02 1.7: amministratori;
  - 07 1.9: endpoint `/admin/platform/admins` e `/admin/platform/summary`;
  - 08 1.10: inviti degli amministratori, funzione del riepilogo e politiche;
  - 10 2.3: matrice.

## Scelte minori prese
- **Revoca di un amministratore come `POST …/{userId}/revoke`**, non `DELETE`: il client aggiunge `Idempotency-Key` solo alle `POST`, e la regola della chiave obbligatoria resta uguale per tutte le azioni dell'area.
- **Codici di errore**: per le rotte dell'area un non amministratore riceve 404 e senza MFA si riceve 401, come per i Clienti di M11. I test si allineano a questo comportamento esistente.
- **Inviti degli amministratori**: accettati dallo stesso endpoint degli inviti dei gestori. Prima si prova il token come invito di amministratore, poi come invito di gestore, con un unico esito "invito non valido".
- **Invio dell'invito**: un job in coda con soli ID dopo il commit, non l'outbox, che è per tenant (gli amministratori non hanno tenant).
- **Prenotazioni nel riepilogo**: contate come "dirette" se `DIRECT_WEB` e `CONFIRMED`, sulla data di conferma, come nelle Metriche.
- **Avvisi del riepilogo**: i clienti chiusi non compaiono.
- **Indirizzi dell'area**: la pagina iniziale `/app/piattaforma` diventa il Riepilogo, i Clienti passano a `/app/piattaforma/clienti`. p11 è aggiornato al nuovo indirizzo.
- **Griglie a una colonna**: usano `grid-cols-[minmax(0,1fr)]`. La traccia implicita si allargava al contenuto e sul telefono la pagina scorreva in orizzontale.
- **Contenitori scorrevoli**: sono `relative` e raggiungibili da tastiera (`tabIndex={0}`), per la regola axe `scrollable-region-focusable`.
- **Accordo sui dati firmato**, nella card del cliente: testo semplice e non etichetta, perché le etichette non vanno a capo.

## Correzioni durante la chiusura
- **`4f770dc`**: nel test del riepilogo la funzione di supporto `directReservation` aveva lo stesso nome di una in `DirectSourceTest`. Nella suite completa Pest si fermava con "Cannot redeclare function", e la CI di 12.9 e 12.10 era rossa per questo. Rinominata `summaryDirectReservation`; da qui la CI è verde.
- **`4d7350c`**: l'accettazione degli inviti ha un limite di 10 all'ora per IP. Negli E2E tutto arriva da 127.0.0.1 e p11 e p12 accettano due inviti a esecuzione, quindi esecuzioni ravvicinate lo esaurivano ("Troppi tentativi" in 12.8 nella prima serie completa). Come già per la prenotazione pubblica e "password dimenticata", la preparazione degli E2E azzera solo quel contatore. Nessun cambio dell'applicazione.
- **`6920860`**: E2E del divieto di togliere l'ultimo amministratore. Dall'interfaccia l'ultimo amministratore è per forza sé stessi: nessun pulsante, e l'API chiamata direttamente risponde 409 `CANNOT_REMOVE_SELF`. `LAST_PLATFORM_ADMIN` (revoche incrociate) è coperto dai test Feature.

## Dopo la verifica
- **`5a6d5a2`**: controllo architetturale chiesto alla verifica: `app_platform_clients` e `app_platform_activity` non compaiono in `app/`, `routes/`, `config/` o `database/seeders` fuori da `App\Domain\Tenancy\Platform`. CI verde ([run 42896525569](https://github.com/Alessiovinci87/booking-engine/actions/runs/42896525569)).

## Problemi aperti e rischi per la milestone successiva
- **ADR-0024 resta Proposta** fino alla verifica di M12.
- **Issue #122–#131**: si chiudono con il merge su `main` (i commit riportano `Closes #N`).
- **Staging, deroga chiesta da Alessio**: per vedere M12 online prima del merge, `web` e `cron` sono stati aggiornati dal branch `m12-restyling-card` (10/11/2026), in deroga a "nessun deploy sullo staging prima del merge". Sono partite le migration di M11 (`2027_05_06_000100`, `2027_05_13_000100`, `2027_05_20_000100`) e di M12 (`2027_06_03_000100`, `2027_06_10_000100`). `platform:admin` dato all'utente di Alessio. Costo dell'account nel ciclo che chiude il 13/11: 5,42 $, stima intorno a 6 $ (limite 10 $). Dopo il merge serve un nuovo deploy da `main`.
- **Foto dimostrative sullo staging**: 3 per unità, da Pexels (licenza d'uso gratuito), caricate con `UnitPhotoService`; nessun commit. Il disco dello staging non è permanente: al deploy successivo vanno ricaricate. Caricandole da riga di comando come `root`, le cartelle non erano leggibili dal server web (`www-data`): corretto il proprietario. Dal pannello il problema non si presenta.
- **Test E2E saltati**, come nelle milestone precedenti:
  - i 3 di m4, perché servono Stripe in modalità test e `stripe listen`;
  - Lighthouse, che parte solo con `LIGHTHOUSE=1`;
  - i 2 di cattura degli screenshot, che partono solo con `M12_SHOTS`.
- **Flaky**: in una delle esecuzioni intermedie, sotto carico (suite PHP in parallelo), "Oggi" di M2 è rimasto in caricamento una volta. Non si è ripetuto nelle serie complete.
- **Testi inglesi e screen reader**: valgono i controlli prima del pilota introdotti con M8 (madrelingua, NVDA e VoiceOver).

## Ore impiegate (stima) rispetto al previsto
- Circa 9 ore di lavoro effettivo (10/11/2026), comprese le attività 12.8–12.10 aggiunte all'apertura e la chiusura con le serie E2E complete. 11 non indica una stima per M12; all'aggiunta di 12.8–12.10 avevo stimato 5–7 ore per il lavoro restante.

## Decisioni dopo la verifica (11/11/2026)
- M12 approvata da Alessio, grafica compresa. ADR-0024 **Accettata** (verificata da Claude per Alessio).
- Controllo architetturale chiesto alla verifica: `app_platform_clients` e `app_platform_activity` si chiamano solo da `App\Domain\Tenancy\Platform` (`tests/Arch/PlatformAreaTest.php`).
- Merge su `main` con merge commit; issue #122–#131 chiuse, milestone M12 chiusa. Deploy sullo staging da `main` dopo il merge.
