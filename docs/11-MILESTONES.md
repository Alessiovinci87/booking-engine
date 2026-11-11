# 11 — Piano di sviluppo a milestone

Versione: 1.10 · Data: 10/11/2026 · Modifiche 1.10: M12 comprende anche l'area della piattaforma (12.8–12.10, decisione di Alessio, ADR-0024) · 1.9: milestone M12 "Restyling a card" ([ADR-0024](adr/0024-milestone-m12-restyling-card.md)) · 1.8: milestone M11 "Attivazione clienti e pagina del gestore" ([ADR-0023](adr/0023-milestone-m11-clienti-pagina-gestore.md)) · 1.7: milestone M10 "Fai prenotare dal tuo sito" ([ADR-0022](adr/0022-milestone-m10-prenota-dal-sito.md)) · 1.6: verifica di M7, M8 e M9 e campagna pre-pilota ([ADR-0020](adr/0020-difetti-verifica-pre-pilota.md)); stato delle milestone · 1.5: milestone M9 "Nuovo pannello" ([ADR-0019](adr/0019-milestone-m9-nuovo-pannello.md)) · 1.4: milestone M8 "Qualità del frontend" ([ADR-0017](adr/0017-milestone-m8-qualita-frontend.md)) · 1.2: criterio di uscita della demo di M2, attività 3.2 e 3.7 dopo la verifica di M2 (ADR-0010) · 1.3: gate pilota sull'attivazione dei piloti (ADR-0007 aggiornata), attività 6.10 e 7.5 (ADR-0014), attività 6.11 (ADR-0016) · Scelte tecniche: [ADR-0006](adr/0006-scelte-di-implementazione.md) · Calendario: [ADR-0007](adr/0007-sviluppo-anticipato.md) (sviluppo anticipato)

Questo documento è **vincolante**: lo sviluppo procede una milestone alla volta, nell'ordine indicato, e si passa alla successiva solo quando i criteri di uscita sono soddisfatti. Le decisioni tecniche sono già prese (specifica 01–10 e ADR-0006). Durante lo sviluppo non si discutono scelte, salvo i casi elencati in "Quando ci si ferma".

**Sviluppo e Fase 0 (ADR-0007).** Lo sviluppo non aspetta la decisione della Fase 0. Interviste, piloti e verifica dei calendari proseguono in parallelo: il loro esito positivo è la condizione per attivare i piloti (procedura di 6.8), non per sviluppare, M6 compresa. Restano due condizioni:
- accordo preliminare tra i soci (riservatezza e titolarità del codice) entro il **27/11/2026**;
- risultati della verifica dei calendari reali **prima di M5**. Se mancano, M5 procede con la specifica e la verifica passa in M6.

## Panoramica

| M | Nome | Periodo | Contiene | Dipende da | Demo a Giuseppe |
|---|---|---|---|---|---|
| M0 | Fondazioni tecniche | completata il 6 nov 2026 | ambiente, progetto vuoto, sicurezza di base, CI | — | no |
| M1 | Modello dati, accesso e audit | 9 – 20 nov 2026 | tutte le tabelle, RLS, login con MFA | M0 | accesso al pannello |
| M2 | Strutture, tariffe e prezzi | 23 nov – 4 dic 2026 | configurazione struttura, calcolo prezzi | M1 | struttura pilota con prezzi veri |
| M3 | Inventario, prenotazioni e pagina ospite | 7 – 18 dic 2026 | anti-overbooking, macchina a stati, prenotazioni manuali, pagina ospite senza pagamento | M2 | un ospite sceglie le date e vede il prezzo |
| M4 | Pagamenti Stripe | 21 dic 2026 – 15 gen 2027 (comprese le festività) | checkout, pre-autorizzazione, approvazione, rimborsi | M3 | prenotazione pagata in modalità test |
| M5 | Calendari iCal e preventivi | 18 – 29 gen 2027 | import, export per destinazione, conflitti, preventivi | M4 | data presa su Airbnb che si blocca da noi |
| M6 | Comunicazioni, privacy e rilascio | 1 – 19 feb 2027 | email, metriche, privacy, staging e produzione, collaudo | M5 | collaudo completo |
| — | **Gate pilota: esito Fase 0 positivo** | prima dell'attivazione dei piloti | la procedura di attivazione (6.8) si esegue solo con la Fase 0 positiva; lo sviluppo di M6 non la aspetta (ADR-0007) | | |
| — | **Gate: pilota online** | aprile 2027 (invariato) | margine tra la fine di M6 e il pilota per Fase 0, collaudo e correzioni | | |
| M7 | Completamento durante il pilota | apr – 31 mag 2027 | uscita del cliente, conservazione automatica, correzioni | M6 | — |
| M8 | Qualità del frontend | dopo M7 (sviluppo anticipato, ADR-0017) | aspetto coerente, accessibilità, telefono, velocità, messaggi e testi; nessuna funzione nuova | M7 (senza 7.3) | pagina ospite e pannello per le demo ai gestori |
| M9 | Nuovo pannello | dopo M8 (sviluppo anticipato, ADR-0019) | menu laterale, pagina "Oggi", prenotazioni con schede, calendari OTA guidati, pagine uniformi; nessun cambio del backend | M8 | pannello per le demo ai gestori |
| M10 | Fai prenotare dal tuo sito | dopo M9 (sviluppo anticipato, ADR-0022) | pagina "Prenotazioni dirette": link con provenienza, pulsante HTML, calendario incorporabile ovunque, istruzioni, QR e cartoncino | M9 | il gestore porta gli ospiti alla sua pagina di prenotazione |
| M11 | Attivazione clienti e pagina del gestore | dopo M10 (sviluppo anticipato, ADR-0023) | area della piattaforma separata dal pannello: clienti, invito del gestore, DPA; pagina del gestore con tutte le strutture | M10 | Alessio attiva un cliente dal browser; il gestore ha una pagina con tutte le sue strutture |
| M12 | Restyling a card | dopo M11 (sviluppo anticipato, ADR-0024) | pannello a card in stile app: menu con cinque voci più "Altro", barra in basso sul telefono, Oggi, Calendario, Prenotazioni, Strutture e pagine restanti a card (nessun cambio del backend); area della piattaforma con amministratori, riepilogo e card | M11 | pannello rinnovato per le demo ai gestori |

**Stato al 09/11/2026** (tutto unito in `main`):

- M0–M5: completate e chiuse.
- M6: aperta con 6.4 (staging e produzione), 6.6 (E2E su staging), 6.8 (attivazione dei piloti) e 6.9 (calendari reali di Booking e Airbnb).
- M7: verificata (ADR-0018 accettata); aperta solo con 7.3 (correzioni dal pilota).
- M8 e M9: verificate e chiuse (ADR-0017 e ADR-0019 accettate).
- M10: verificata e chiusa (ADR-0022 accettata).
- M11: verificata e chiusa (ADR-0023 accettata), con un'eccezione accettata: difetto preesistente della sessione dopo il cambio password (6.11), da correggere nel branch `fix-sessione-cambio-password`.
- M12: verificata e chiusa l'11/11/2026 ([rapporto](reports/M12-rapporto.md); ADR-0024 accettata, grafica approvata da Alessio; restyling approvato da Alessio il 10/11/2026, area della piattaforma aggiunta da Alessio lo stesso giorno), aperta dopo la verifica di M11.
- Campagna di verifica pre-pilota: unita; difetti #99–#102 decisi in ADR-0020 ([rapporto](reports/verifica-pre-pilota.md)).

Le milestone dopo il pilota (abbonamenti, channel manager, adempimenti) si pianificano a giugno 2027 con lo stesso formato.

Ogni milestone è una **fetta verticale**: backend, test e la parte di interfaccia necessaria alla demo. Così ogni due settimane c'è qualcosa di provabile.

---

## Regole del piano

### Come si lavora su una milestone
1. Si apre il branch `mN-nome` da `main`.
2. Su GitHub esiste una issue per ogni attività della milestone (codice `N.x` nel titolo).
3. Claude Code esegue le attività nell'ordine elencato; ogni commit indica la issue che chiude.
4. Ogni attività termina con i suoi test verdi. Non si inizia l'attività successiva con test rossi.
5. A fine milestone: pull request verso `main`, CI verde, checklist "Definition of Done" compilata nella descrizione della PR, aggiornamento di `docs/10-TRACEABILITY.md`.
6. Claude Code scrive il **rapporto di fine milestone** (modello in fondo) e Alessio lo porta a Claude (chat) per la verifica. Solo dopo si fa il merge e si apre la milestone successiva.

### Definition of Done (vale per ogni milestone)
- [ ] Tutte le issue della milestone chiuse
- [ ] `composer test`, `composer lint`, `composer analyse` verdi in locale e in CI
- [ ] Test per ogni invariante e criterio di accettazione indicati nella milestone, con il nome previsto in `10-TRACEABILITY.md`
- [ ] Nessuna violazione dei controlli architetturali (scritture inventario, stati, URL esterni, RLS, FK composite)
- [ ] Nessun testo utente scritto direttamente nel codice (solo chiavi di traduzione)
- [ ] `10-TRACEABILITY.md` aggiornato con servizi, tabelle, endpoint e test reali
- [ ] Eventuali scostamenti dalla specifica registrati come ADR
- [ ] Demo preparata con dati di prova (seeder)

### Quando ci si ferma
Claude Code si ferma e segnala, senza procedere con una soluzione propria, solo se:
1. la specifica è contraddittoria o non copre un caso necessario;
2. un servizio esterno (Stripe, OTA, provider) si comporta diversamente da quanto scritto;
3. un invariante non si riesce a garantire come descritto;
4. serve una scelta con effetti su sicurezza, privacy, soldi degli ospiti o costi ricorrenti;
5. una milestone supera la stima di oltre il 50%;
6. servono credenziali, account o pagamenti.

In tutti gli altri casi si procede con la specifica e con ADR-0006. Una scelta minore non prevista (nome di una classe, struttura di un componente) si prende e si annota nel rapporto di fine milestone.

### Avvio di una milestone
Per ogni milestone Claude (chat) prepara un prompt di avvio per Claude Code. Il modello è:

```
Avvia la milestone MN "<nome>" secondo docs/11-MILESTONES.md.
Prima leggi: CLAUDE.md, docs/11-MILESTONES.md (sezione MN) e i documenti indicati nella sezione.
Crea il branch mN-<nome>. Esegui le attività N.1 … N.x nell'ordine, una per volta, chiudendo la issue corrispondente.
Rispetta la Definition of Done e la regola "Quando ci si ferma".
Alla fine apri la pull request e scrivi il rapporto di fine milestone.
```

---

## M0 — Fondazioni tecniche

**Periodo:** previsto 16 novembre – 18 dicembre 2026, completata il 6 novembre 2026, in parallelo alla Fase 0. **Nessuna logica di business.**
**Documenti:** ADR-0006, 08, 10 (controlli statici).
**Obiettivo:** un progetto Laravel vuoto ma con l'ambiente, la sicurezza di base e la CI che impediranno errori strutturali nelle milestone successive.

| # | Attività |
|---|---|
| 0.1 | Ambiente locale secondo ADR-0006: Laravel Herd (PHP 8.4, Composer, Node LTS), Docker Desktop, `docker-compose.yml` con PostgreSQL ed estensione `btree_gist`, Redis. Guida passo passo in `docs/dev/SETUP-WINDOWS.md`, con percorsi e comandi PowerShell esatti |
| 0.2 | Bootstrap Laravel 13 nella root senza toccare `docs/`; `.env.example` completo; `APP_TIMEZONE=UTC`, lingua `it` |
| 0.3 | Qualità: Pest, Larastan livello 6, Pint; script Composer `test`, `lint`, `analyse` |
| 0.4 | Frontend: Vite, React, TypeScript, Tailwind, React Router, TanStack Query, react-i18next; due applicazioni (`/app` pannello, `/p/...` ospite) con una pagina di prova ciascuna |
| 0.5 | Ruoli PostgreSQL `app_migrator`, `app_runtime`, `app_admin_ops` e due connessioni Laravel (migration e runtime) |
| 0.6 | `TenantContext` con `SET LOCAL app.tenant_id`, funzione `app_current_tenant()`, middleware che apre la transazione, gestione nei job in coda |
| 0.7 | Test di catalogo: tabelle con `tenant_id` senza RLS forzata e FK tra tabelle tenant-scoped senza `tenant_id` fanno fallire i test. Verificati con una tabella di prova, poi rimossa |
| 0.8 | Controlli architetturali con Pest `arch()`: nessuna scrittura di `inventory_occupancies` fuori da `InventoryService`, nessun `update` diretto degli stati, nessun client HTTP verso URL utente fuori da `SafeHttpFetcher` (classi vuote segnaposto) |
| 0.9 | CI GitHub Actions su Linux con PostgreSQL e Redis: lint, analisi, test, build frontend |
| 0.10 | Struttura `app/Domain/...` come da ADR-0006 e aggiornamento dei comandi in `CLAUDE.md` |

**Criteri di uscita**
- `composer test` verde in locale (Windows) e in CI (Linux).
- Una tabella di prova senza RLS fa fallire la CI: provato e documentato nel rapporto.
- Un nuovo sviluppatore riesce a far partire il progetto seguendo solo `SETUP-WINDOWS.md`.

**Requisiti coperti:** base per I5, I17, controlli statici di 10.

---

## M1 — Modello dati, accesso e audit

**Periodo:** 9 – 20 novembre 2026 (sprint 1, scadenza 2026-11-20). **Documenti:** 02, 08, 09 (campi personali).
**Obiettivo:** tutte le tabelle della specifica, protette, e l'accesso sicuro al pannello.

| # | Attività |
|---|---|
| 1.1 | Migration di tutte le entità di 02, con `UNIQUE (tenant_id, id)`, FK composite, vincolo GiST su `inventory_occupancies`, vincoli `CHECK`, indici |
| 1.2 | Policy RLS forzate su tutte le tabelle tenant-scoped; permessi dei ruoli (`audit_log` senza `UPDATE`/`DELETE` per `app_runtime`) |
| 1.3 | Modelli Eloquent, enum PHP per tutti gli stati di 03, attributo `#[PersonalData]` sui campi personali |
| 1.4 | Autenticazione Sanctum SPA, MFA TOTP obbligatoria, codici di recupero, ri-autenticazione per azioni sensibili, limiti ai tentativi |
| 1.5 | Comando interno `tenant:create` per creare tenant e proprietario (nessuna registrazione pubblica) |
| 1.6 | `AuditLogger` senza valori personali; `OutboxMessage` con dispatcher e retry |
| 1.7 | Pannello: login, configurazione MFA, layout base in italiano |
| 1.8 | Seeder demo: un tenant con una struttura finta di Alghero e due unità |

**Criteri di uscita:** test I5, I17, `RlsCatalogTest`, `CompositeFkCatalogTest`, `AuditLogNoPersonalDataTest` verdi; login con MFA funzionante in demo.
**Requisiti coperti:** I5, I17, parte di AC11 e I22.

---

## M2 — Strutture, tariffe e prezzi

**Periodo:** 23 novembre – 4 dicembre 2026 (sprint 2, scadenza 2026-12-04). **Documenti:** 01, 04, 07.
**Obiettivo:** il gestore configura la struttura e il sistema calcola i prezzi esatti.

| # | Attività |
|---|---|
| 2.1 | API admin strutture, unità e traduzioni IT/EN |
| 2.2 | Upload foto con URL firmati (disco locale in sviluppo) |
| 2.3 | API tariffe e stagioni, con avviso di sovrapposizione a parità di priorità |
| 2.4 | `PriceCalculator` puro: test golden di 04 (1.585,00 €) e tutti i casi limite elencati |
| 2.5 | `UnitService`: modalità di prenotazione con vincolo I12 (applicazione + trigger), sospensione vendite. Gli stati di tenant, struttura e unità (non sono macchine a stati di 03) si cambiano solo tramite i rispettivi servizi (`UnitService`, `PropertySetupService`, servizio del tenant); `Arch/StateTransitionsTest` ammette quelle classi come eccezione esplicita (ADR-0009) |
| 2.6 | Pubblicazione della struttura con le guardie di 07, compresa la politica di cancellazione predefinita (`422 CANCELLATION_POLICY_MISSING`, ADR-0009); lo stato della struttura cambia solo tramite `PropertySetupService` |
| 2.7 | API pubblica: `GET` struttura e `POST quote-price` |
| 2.8 | Pannello: struttura, unità, foto, tariffe, stagioni, anteprima prezzo |

**Criteri di uscita:** test golden verde; I12 e I14 (parte prezzi) verdi; demo con la struttura di un pilota configurata con i suoi prezzi veri. *Alla verifica di M2 la demo del pilota è sostituita dalla demo con i dati del test golden (`tests/E2E/m2-panel.spec.ts`), perché nessun pilota è ancora disponibile; i prezzi reali si inseriranno dal pannello quando la Fase 0 porterà il primo gestore.*
**Requisiti coperti:** AC1 (parte pannello), I12, I14.

---

## M3 — Inventario, prenotazioni e pagina ospite

**Periodo:** 7 – 18 dicembre 2026 (sprint 3, scadenza 2026-12-18). **Documenti:** 02, 03, 07.
**Obiettivo:** il cuore anti-overbooking e la macchina a stati, ancora con un gateway di pagamento finto.

| # | Attività |
|---|---|
| 3.1 | `InventoryService`: `acquire`, `promoteToFirm`, `setTemporaryReason`, `move`, `release`, con lock sull'unità |
| 3.2 | `AvailabilityService` sulle tre fonti e `GET availability`. `quote-price` e `availability` su un'unità con vendite sospese o non attiva: `409 UNIT_NOT_BOOKABLE` (ADR-0010) |
| 3.3 | Interfaccia `PaymentGateway` e `FakePaymentGateway` |
| 3.4 | `ReservationStateMachine` con tutte le transizioni T1–T18 di 03, test per riga e test property-based sulle transizioni vietate |
| 3.5 | Prenotazioni manuali (T2, `UNPAID`), pagamenti offline, blocchi manuali, modifica (T18), cancellazione (T17) con rimborso sul gateway finto |
| 3.6 | Job di rilascio delle occupazioni (con gateway finto) |
| 3.7 | Pagina ospite IT/EN per telefono: struttura, foto, calendario, prezzo, dati dell'ospite; si ferma prima del pagamento. CSP di base per pannello e pagina ospite (08, "Header e frontend"): `default-src 'self'`, `frame-ancestors 'none'` per il pannello e solo i domini registrati dal gestore per la vista embed (ADR-0009). API pubblica senza cookie di sessione: niente CSRF sulle rotte `public/*`; protezione con rate limit, `Idempotency-Key` sulle `POST` e controllo dell'header `Origin` rispetto agli `embed_allowed_origins` del tenant per le chiamate dalla vista incorporata. Struttura pubblicata senza unità attive: la pagina ospite mostra "Nessuna disponibilità al momento" (chiave IT/EN) e il pannello avvisa quando si disattiva l'ultima unità attiva, senza impedirlo (ADR-0010) |
| 3.8 | Pannello: calendario, elenco e dettaglio prenotazioni, prenotazione manuale, blocchi |

**Criteri di uscita:** I1, I7, I11, I15 verdi; 20 acquisizioni parallele → una sola occupazione; AC5 e AC17 verdi.
**Requisiti coperti:** AC5, AC17, I1, I7, I11, I15.

---

## M4 — Pagamenti Stripe

**Periodo:** 21 dicembre 2026 – 15 gennaio 2027 (sprint 4 con le festività, scadenza 2027-01-15). **Documenti:** 03, 05.
**Prerequisiti esterni:** account Stripe piattaforma in modalità test con Connect attivo; Stripe CLI installata (Claude Code si ferma e chiede se mancano).
**Obiettivo:** soldi veri, in modalità test, con tutte le garanzie di 05.

| # | Attività |
|---|---|
| 4.1 | Onboarding Stripe Connect del gestore e gestione `account.updated` |
| 4.2 | `StripePaymentGateway` e `CheckoutService` con la sequenza in tre passi e il recupero tramite idempotency key |
| 4.3 | `StripeWebhookHandler` con `WebhookEvent`, verifica tenant, rilettura via API |
| 4.4 | Flusso A (immediata) e Flusso B (pre-autorizzazione, approvazione, rifiuto, scadenza, capture) |
| 4.5 | `OccupancyReleaseJob` con `checkout.sessions.expire` e gestione della sessione già completata (T6) e del pagamento tardivo (T7) |
| 4.6 | Flusso R: `CAPTURE_FAILED`, link di recupero, rilascio a 24 h |
| 4.7 | `RefundService`: macchina del rimborso, retry, segna offline |
| 4.8 | `PaymentReconciler` |
| 4.9 | Pagina ospite: checkout top-level, pagina di ritorno con attesa della conferma |
| 4.10 | Pannello: collegamento Stripe, richieste da approvare, recupero, rimborsi |
| 4.11 | Suite `Stripe/*` in modalità test, eseguita in CI notturna |

**Criteri di uscita:** AC2 (senza feed), AC3, AC4, AC9, AC10, AC14, AC15, AC19 verdi; I2, I3, I4, I9, I16, I20 verdi.

---

## M5 — Calendari iCal e preventivi

**Periodo:** 18 – 29 gennaio 2027 (sprint 5, scadenza 2027-01-29). **Documenti:** 03, 06.
**Prerequisito (ADR-0007):** risultati della verifica di Fase 0 sui feed reali di Booking e Airbnb, attesi prima dell'avvio di M5. Se non disponibili, si procede con la specifica e si aggiunge un'attività di verifica in M6.
**Obiettivo:** il calendario allineato con le OTA in topologia a stella, e i preventivi.

| # | Attività |
|---|---|
| 5.1 | `SafeHttpFetcher` con tutti i controlli anti-SSRF e relativi test |
| 5.2 | `IcalImportService`: polling con jitter, richieste condizionali, backoff, rimozione in due passi, salvaguardia anti-svuotamento |
| 5.3 | `EchoClassifier` e `ConflictDetector`; `ConflictService` |
| 5.4 | `IcsFeedBuilder` per destinazione: matrice dei flussi, UID stabili, `SEQUENCE`, accorpamento |
| 5.5 | `IcsFeedLifecycle`: stati, rotazione del token, registrazione delle letture |
| 5.6 | Salute della sincronizzazione e checklist di collegamento nel pannello |
| 5.7 | `QuoteService`, API, pannello preventivi con link WhatsApp, pagina ospite del preventivo |
| 5.8 | Pannello: conflitti, calendari importati, feed esportati |

**Criteri di uscita:** AC6, AC7, AC8, AC13, AC16 verdi; I6, I8, I13, I18, I19, I21 verdi.

---

## M6 — Comunicazioni, privacy e rilascio del pilota

**Periodo:** 1 – 19 febbraio 2027 (sprint 6, scadenza 2027-02-19).
**Gate pilota (ADR-0007, aggiornata il 07/11/2026):** l'esito positivo della Fase 0 serve per attivare i piloti (6.8), non per svolgere M6.
**Documenti:** 01, 08, 09.
**Prerequisiti esterni:** account Resend, Sentry, hosting e dominio (Claude Code si ferma e chiede).
**Obiettivo:** il sistema online, sicuro e collaudato, pronto per i gestori pilota.

| # | Attività |
|---|---|
| 6.1 | Email transazionali IT/EN tramite outbox: conferme, richieste, rimborsi avviati e completati, promemoria al gestore |
| 6.2 | `MetricsService` e schermata metriche; export CSV |
| 6.3 | Privacy: export e anonimizzazione dell'ospite su tutte le copie (I22), campi DPA del tenant, link alle informative nel checkout |
| 6.4 | Staging e produzione con Forge in UE, Horizon, backup cifrati, Sentry, monitoraggio di disponibilità. Controlli: compressione (gzip o brotli) attiva in staging e produzione per HTML, JavaScript e CSS; Lighthouse mobile della pagina ospite ≥ 90 in prestazioni, misurato su staging (mediana di 5 esecuzioni, rapporto M8) |
| 6.5 | Allerte operative di 08 |
| 6.6 | Test Playwright E2E per AC1–AC17 e AC19 su staging, compresi `/app/calendari` e `/app/conflitti` (calendari importati, feed, checklist, presa in carico e chiusura di un conflitto) con un server iCal finto in https (verifica di M5) |
| 6.7 | Revisione di sicurezza con la checklist di 08; test di ripristino del backup (AC12, I10) |
| 6.8 | Procedura di attivazione dei piloti e guida rapida per i gestori, insieme a Giuseppe |
| 6.10 | Strumenti di piattaforma per il pilota: `tenant:embed-origins` (domini della vista embed, con audit) e `user:reset-mfa` (azzeramento della MFA con chiusura delle sessioni e audit), procedura in `docs/guide/` (ADR-0014 punto 30) |
| 6.11 | Gestione password del gestore: cambio password nel pannello (password attuale e MFA verificata, chiusura delle altre sessioni) e "password dimenticata" (risposta identica, link monouso di 60 minuti salvato come hash, limiti per email e IP, la MFA resta obbligatoria), audit ed email di avviso (ADR-0016) |
| 6.9 | Verifica dei calendari reali di Booking e Airbnb con i risultati della Fase 0 (ADR-0007): formati, etichette di `SUMMARY`, eventi con orario, frequenza di lettura del nostro feed, risposta a `503`; adeguamento di `EchoClassifier`, `IcsParser` e dei file di prova (verifica di M5, ADR-0013). Da fare appena arrivano i risultati, prima di 6.6 |

**Criteri di uscita:** tutti i criteri di accettazione tranne AC18 verdi su staging; backup ripristinato; prima struttura pilota configurata in produzione.
**Gate:** pilota online ad aprile 2027 (invariato); tra la fine di M6 e il pilota c'è un margine di circa sei settimane.

---

## M7 — Completamento durante il pilota

**Periodo:** aprile – maggio 2027 (scadenza 2027-05-31).
**Perché dopo il pilota:** nessun cliente esce nei primi due mesi, e le prime scadenze di conservazione arrivano dopo 90 giorni. Restano comunque nel perimetro della 1.0.

| # | Attività |
|---|---|
| 7.1 | `OffboardingService` e procedura di uscita completa (06, 09) |
| 7.2 | `RetentionPolicy` configurabile e job di conservazione, con le durate validate dal professionista. Ruolo PostgreSQL dedicato `app_retention`, con `DELETE` solo sulle tabelle soggette a conservazione (compresi `audit_log` e `payment_events`, append-only per `app_runtime`), usato solo dal job di conservazione (ADR-0009). Cancella anche i link di reimpostazione della password usati o scaduti (categoria H, 30 giorni; ADR-0016) |
| 7.3 | Correzioni e miglioramenti emersi dal pilota, in ordine di gravità |
| 7.4 | Larastan a livello 8 |
| 7.5 | Accesso di supporto al tenant in sola lettura (08): motivazione obbligatoria, durata massima 2 ore, audit visibile al gestore nel pannello (ADR-0014 punto 31) |

**Criteri di uscita:** AC18 verde; job di conservazione attivo con durate validate; nessun problema grave aperto dal pilota.

---

## M8 — Qualità del frontend

**Periodo:** dopo M7 (senza 7.3), in sviluppo anticipato.
**Perché:** prepara la pagina ospite, la vista incorporata, la pagina del preventivo e il pannello per le demo ai gestori e per il pilota ([ADR-0017](adr/0017-milestone-m8-qualita-frontend.md)). **Nessuna funzione nuova e nessun cambio di comportamento del backend.**

| # | Attività |
|---|---|
| 8.1 | Fondamenta grafiche: token di design nel tema Tailwind (colori con contrasto AA, tipografia, spaziature, raggi, ombre) e componenti interni coerenti (pulsanti, campi, select, card, badge di stato, dialoghi, toast, tabelle, skeleton); pagine esistenti rifattorizzate per usarli |
| 8.2 | Accessibilità WCAG 2.2 AA: test automatici con `@axe-core/playwright` su tutte le pagine, navigazione da tastiera, focus visibile, etichette, annunci per errori e caricamenti, calendario utilizzabile da tastiera e da screen reader |
| 8.3 | Telefono: pagina ospite per 360–430 px, nessuno scorrimento orizzontale, aree toccabili di almeno 44 px, riepilogo del prezzo fisso in basso, galleria foto con ingrandimento, screenshot E2E su iPhone SE, iPhone 15 e Pixel 7 |
| 8.4 | Velocità: JavaScript iniziale della pagina ospite al massimo 200 KB compressi, Lighthouse mobile prestazioni ≥ 90 e accessibilità ≥ 95, codice diviso tra pannello e pagina ospite, immagini con dimensioni e caricamento lazy; valori prima e dopo |
| 8.5 | Stati e messaggi: caricamento, vuoto ed errore curati in ogni pagina; ogni codice di errore di 07 con un messaggio chiaro (IT/EN per l'ospite, IT per il gestore); conferme prima delle azioni irreversibili |
| 8.6 | Testi: revisione IT/EN per un gestore non tecnico e per ospiti stranieri; glossario in `docs/guide/glossario.md` |
| 8.7 | Fiducia nella pagina ospite: riepilogo della politica di cancellazione prima del pagamento, nota sul pagamento sicuro con Stripe, contatti della struttura, informativa ben visibile (solo dati già esistenti) |

**Criteri di uscita:** E2E esistenti verdi; zero violazioni axe serie o critiche; budget della pagina ospite rispettato; rapporto con screenshot e valori di Lighthouse e axe prima e dopo.

---

## M9 — Nuovo pannello

**Periodo:** dopo M8, in sviluppo anticipato.
**Perché:** porta nel pannello l'impostazione del prototipo approvato da Alessio l'08/11/2026 ([ADR-0019](adr/0019-milestone-m9-nuovo-pannello.md)). **Solo il pannello e solo la presentazione: nessun cambio del backend, nessuna libreria nuova.**

| # | Attività |
|---|---|
| 9.1 | Menu laterale: logo, struttura corrente, voci raggruppate (Operativo, Impostazioni, Report) con icone, contatori di richieste da approvare e conflitti aperti, segnale dei calendari non sincronizzati, account ed "Esci" in fondo; sotto i 1024 px menu che si apre con un pulsante |
| 9.2 | Pagina "Oggi" come pagina iniziale (`/app`) con le sole API esistenti: da fare (richieste con scadenza, conflitti, calendari non sincronizzati), numeri principali, arrivi e partenze di oggi e domani, occupazione dei prossimi 14 giorni; elenco delle strutture spostato a `/app/strutture` |
| 9.3 | Prenotazioni: schede per stato con contatori, ricerca, dettaglio laterale con le azioni principali |
| 9.4 | Calendari OTA: una scheda per OTA con lo stato nei due versi e procedura guidata in tre passi per collegarne una nuova |
| 9.5 | Pagine uniformi: intestazione comune (titolo, descrizione, azioni) e tutta la larghezza nelle altre pagine del pannello |

**Criteri di uscita:** E2E esistenti verdi; zero violazioni axe serie o critiche anche sulle pagine nuove; rapporto con screenshot prima e dopo del pannello.

---

## M10 — Fai prenotare dal tuo sito

**Periodo:** dopo M9, in sviluppo anticipato.
**Perché:** il gestore deve poter portare gli ospiti alla sua pagina di prenotazione da dove si trova il suo pubblico (sito, Google, social, WhatsApp, email, materiale in casa) senza competenze tecniche ([ADR-0022](adr/0022-milestone-m10-prenota-dal-sito.md)). Tutto in una pagina del pannello, **"Prenotazioni dirette"**, una per struttura: ogni voce ha un pulsante "Copia" e istruzioni passo passo in italiano semplice.
**Documenti:** 01 (metriche), 02 (prenotazione), 07 (API pubblica e admin), 08 ("Header e frontend", modificato da ADR-0022), 09 (nessun dato personale nei link).

| # | Attività |
|---|---|
| 10.1 | Link diretto della struttura in italiano e in inglese (`?lang=it\|en`) con parametro di provenienza facoltativo `?da=sito\|google\|instagram\|facebook\|whatsapp\|qr\|email`. La provenienza si salva solo sulla prenotazione (`reservations.direct_source`): nessun cookie, nessun dato personale, nessun analytics. Compare nel dettaglio della prenotazione e nelle Metriche ("prenotazioni dirette per provenienza") |
| 10.2 | Pulsante "Prenota" in HTML puro (un link con stile inline, nessun JavaScript), con anteprima e tre colori a scelta (colore della pagina di prenotazione, scuro, colore personalizzato); funziona incollato in qualsiasi sito |
| 10.3 | Calendario incorporato: codice iframe della vista `/e/…` con un piccolo script nostro (`/embed.js`) che adatta l'altezza. CSP: solo le rotte `/e/` sono incorporabili da qualsiasi sito (`frame-ancestors *`); pannello e resto mai. Il pagamento non gira mai nell'iframe: si apre nella finestra principale o in una nuova scheda e il ritorno porta alla pagina di conferma. E2E con una pagina di prova su un'origine diversa che incorpora il calendario e completa una prenotazione con il gateway finto |
| 10.4 | Istruzioni dedicate con lo schema dei passi: WordPress (blocco "HTML personalizzato" per pulsante e calendario, blocco "Pulsante" con il link); Wix, Squarespace e Jimdo in breve; Profilo dell'attività su Google (passaggi verificati sulla guida ufficiale e citati); Instagram e Facebook (bio e post); WhatsApp (messaggio pronto); firma email; avviso su Booking.com e Airbnb (vietato invitare a prenotare fuori piattaforma nei loro messaggi) |
| 10.5 | QR code (bacon-qr-code, già presente) verso il link con `?da=qr`: download in PNG e SVG e cartoncino stampabile in PDF A6, in italiano e in inglese ("La prossima volta prenota direttamente: miglior prezzo, nessuna commissione"), con il nome della struttura. Test che il QR decodificato corrisponda al link |

**Criteri di uscita:** test per ogni attività (provenienza salvata e mostrata, CSP per superficie, QR decodificato uguale al link, PDF A6); E2E della prenotazione dalla vista incorporata in un sito di prova con il gateway finto; zero violazioni axe serie o critiche sulle pagine nuove, su telefono e computer; testi solo da chiavi di traduzione; nessun dato dell'ospite nei link; rapporto con screenshot (pagina del pannello, pulsante, calendario incorporato nel sito di prova, cartoncino QR); CI verde; PR verso `main` senza merge, nessun deploy sullo staging prima della verifica.

---

## M11 — Attivazione clienti e pagina del gestore

**Periodo:** dopo M10, in sviluppo anticipato.
**Perché:** oggi un cliente si attiva solo da riga di comando, con una password provvisoria da consegnare a mano. Per i piloti serve un'area della piattaforma da cui creare un cliente, invitare il gestore (che sceglie password e MFA da solo) e registrare il DPA, senza che chi attiva i clienti veda i loro dati. Il gestore con più strutture ha bisogno di una pagina sua che le mostri tutte ([ADR-0023](adr/0023-milestone-m11-clienti-pagina-gestore.md)).
**Documenti:** 01 ("Tenant", "Embed"), 02 (`users`, `tenant_invitations`), 07 (API della piattaforma e API pubblica del gestore), 08 ("Autenticazione e accesso", "Multi-tenancy"), 09 (requisito 1), ADR-0016 (link monouso), ADR-0018 (operatori di supporto), ADR-0022 (vista incorporabile e provenienza).

| # | Attività |
|---|---|
| 11.1 | Area della piattaforma `/app/piattaforma`, separata dal pannello dei gestori, visibile solo con il nuovo permesso `users.is_platform_admin` (distinto da `is_platform_operator`: chi attiva clienti non ottiene l'accesso ai loro dati). MFA verificata obbligatoria e password confermata (`reauth`) per ogni azione. Comando `platform:admin {email} [--remove]` |
| 11.2 | Pagina "Clienti": elenco con stato (invitato, attivo, Stripe collegato, struttura pubblicata, DPA con data e versione) letto da una funzione `SECURITY DEFINER` con un elenco chiuso di campi; "Nuovo cliente" (nome dell'attività, email del gestore, slug con controllo di formato e unicità). Nessun dato degli ospiti nell'area; ogni azione nell'audit, senza dati personali |
| 11.3 | Invito via email: link monouso di 72 ore (token nel frammento dell'indirizzo) per scegliere la password con `PasswordPolicy`, poi configurazione della MFA al primo accesso. Reinvio e annullamento. Fuori dalla produzione (staging, dove le email non partono) l'amministratore copia il link dalla pagina del cliente |
| 11.4 | Registrazione del DPA (data e versione) dalla pagina del cliente. In produzione una struttura non si pubblica senza DPA; nello staging sì, con un avviso |
| 11.5 | Pagina del gestore `/p/{cliente}` e vista incorporabile `/e/{cliente}` (come ADR-0022): strutture pubblicate con foto, località e "prezzo da", in italiano e inglese; con una sola struttura porta direttamente a quella. In "Prenotazioni dirette" il gestore con più strutture sceglie link, pulsante, calendario e QR della singola struttura o della pagina del gestore (anche con `?da=`) |

**Criteri di uscita:** test per ogni attività; RLS e isolamento tra clienti testati anche per la nuova area (404 senza permesso, nessun dato degli ospiti nelle risposte della piattaforma); testi solo da chiavi di traduzione; zero violazioni axe sulle pagine nuove, su telefono e computer; rapporto M11 con screenshot; serie E2E completa con `--workers=1`; CI verde; PR verso `main` senza merge; nessun deploy sullo staging prima della verifica.

---

## M12 — Restyling a card

**Periodo:** dopo M11, in sviluppo anticipato.
**Perché:** Alessio ha chiesto un pannello "più card, app, semplice e intuitiva" e il 10/11/2026 ha approvato i mockup di sei schermate su computer e telefono (sorgente in `docs/design/m12-restyling.html`, [ADR-0024](adr/0024-milestone-m12-restyling-card.md)). **12.1–12.7: solo il pannello del gestore e solo la presentazione: nessun cambio del backend, nessuna libreria nuova, carattere di sistema.** Sostituisce il menu raggruppato di 9.1 (ADR-0019). **12.8–12.10** (aggiunte da Alessio il 10/11/2026): area della piattaforma con amministratori, riepilogo e stile a card; possono toccare il backend, con migration e test. Nessuna libreria nuova neanche qui.
**Documenti:** ADR-0017 (componenti e accessibilità), ADR-0019 (impostazione di M9), ADR-0023 (area della piattaforma e inviti), 07 (API esistenti per 12.1–12.7; endpoint nuovi `/admin/platform/admins` e `/admin/platform/summary` per 12.8–12.9), 08 ("Header e frontend": CSP invariata; autenticazione), 09 (dati personali).

| # | Attività |
|---|---|
| 12.1 | Elementi di base: token di superficie in `theme.css` (sfondo `#f4f6f8`, card bianche, raggio 16 px, ombra leggera) e componenti in `shared/ui.tsx`: Card, card numerica, card di elenco, filtro a pillola, riquadro della data; stati sempre con colore e parola |
| 12.2 | Navigazione: su computer menu laterale con Oggi, Calendario, Prenotazioni, Strutture, Altro (contatori invariati); sotto i 1024 px barra in basso con Oggi, Calendario, Prenotazioni, Altro al posto del menu a scomparsa; pagina `/app/altro` con un riquadro per sezione e lo stato ricavato dalle API esistenti; indirizzi delle pagine invariati |
| 12.3 | Oggi a card: card numeriche (arrivi, partenze, da fare, occupazione), "Da fare" con l'azione nella card (stessi endpoint, conferme e ri-autenticazione), arrivi e partenze, occupazione dei 14 giorni per struttura |
| 12.4 | Calendario: su computer griglia di 14 giorni con tutte le unità e barre per canale e stato; su telefono mese di un'unità con le prenotazioni del mese |
| 12.5 | Prenotazioni: elenco a card con filtri a pillola e ricerca; dettaglio a card (soggiorno, importi con righe di prezzo, acconto e saldo, ospite con note, azioni fisse in basso su telefono); cronologia solo con le date già disponibili |
| 12.6 | Strutture: card con foto, stato, unità e azioni ("Gestisci", "Link e QR"); voci mancanti delle bozze come oggi (`details.missing` dopo il tentativo di pubblicazione) |
| 12.7 | Pagine restanti a card con l'intestazione comune: Preventivi, Pagamenti, Calendari esterni, Prenotazioni dirette, Statistiche, Conflitti, Dati degli ospiti, Accesso di supporto, Account, pagine di struttura e unità |
| 12.8 | Amministratori della piattaforma: pagina "Amministratori" (email, MFA attiva, ultimo accesso); "Nuovo amministratore" con invito via email come in 11.3 (link monouso di 72 ore, password con PasswordPolicy, MFA obbligatoria, link copiabile solo fuori dalla produzione); revoca del permesso con conferma della password; vietato togliere l'ultimo amministratore o il proprio permesso; nessuna membership né accesso ai dati dei clienti; audit senza dati personali; `platform:admin` resta per le emergenze |
| 12.9 | Riepilogo, pagina iniziale dell'area della piattaforma: clienti per stato (invitato, attivo, sospeso, in uscita), strutture pubblicate, prenotazioni dirette del mese e del mese precedente (numero e valore), avvisi per cliente (Stripe non collegato, DPA mancante, invito in scadenza, calendari non sincronizzati, conflitti aperti: solo conteggi). Dati da una funzione `SECURITY DEFINER` con un elenco chiuso di campi aggregati; test che nessuna risposta contenga dati personali |
| 12.10 | Area della piattaforma a card (Riepilogo, Clienti, scheda del cliente, Amministratori), su computer e telefono |

**Criteri di uscita:** E2E esistenti verdi (modificati solo nei selettori e nei percorsi) più quelli nuovi di navigazione, "Altro", azioni di "Oggi", filtri e calendario su telefono, amministratori (compreso il divieto di togliere l'ultimo), riepilogo e isolamento (un gestore non vede l'area, un amministratore non vede i dati dei clienti); test Feature e migration di 12.8–12.9; zero violazioni axe serie o critiche su ogni pagina toccata, su telefono e computer; testi solo da chiavi di traduzione; nessuna richiesta a domini esterni (CSP invariata); rapporto M12 con screenshot prima e dopo; CI verde; PR verso `main` senza merge; nessun deploy sullo staging prima della verifica.

---

## Modello del rapporto di fine milestone

```
# Rapporto M<N> — <nome>

## Esito
Completata / completata con eccezioni / non completata

## Attività
| # | Stato | Issue | Note |

## Test
- Invarianti e criteri coperti: …
- Risultato CI: link
- Test aggiunti: elenco

## Scostamenti dalla specifica
- (nessuno) oppure: descrizione + ADR

## Scelte minori prese
- …

## Problemi aperti e rischi per la milestone successiva
- …

## Ore impiegate (stima) rispetto al previsto
```
