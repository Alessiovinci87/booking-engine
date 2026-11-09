# ADR-0020 — Difetti aperti della verifica pre-pilota (#99–#102)

- **Stato**: Accettata (merge della verifica pre-pilota, 2026-11-09)
- **Data**: 2026-11-09
- **Autori**: Alessio (decisioni), Claude (implementazione)
- **Documenti di specifica toccati**: 03-BOOKING-STATE-MACHINE, 07-API-CONTRACT, 08-SECURITY-OPERATIONS, 09-PRIVACY-GDPR, 10-TRACEABILITY

## Contesto

La campagna di verifica pre-pilota ([rapporto](../reports/verifica-pre-pilota.md)) ha lasciato quattro difetti aperti. Ognuno ha una issue e un test che falliva come atteso:

- **#99**: alcune `POST` che creano risorse (strutture, unità, foto, stagioni, feed, calendari esterni, export, collegamento di Stripe) non chiedevano `Idempotency-Key`. 07 la prescrive per prenotazioni, checkout, preventivi, rimborsi e cambi di stato, ma non nomina le altre creazioni.
- **#100**: `MANAGER` e `STAFF` esistono in 02 e 08 ma non si assegnano da UI. Se una membership con quei ruoli fosse esistita, avrebbe avuto gli stessi permessi del titolare, comprese uscita dalla piattaforma, export, pagamenti, rimborsi, Stripe e accessi di supporto.
- **#101**: la macchina a stati del rimborso accettava `SUCCEEDED → FAILED` e `FAILED → SUCCEEDED` anche da `markFailed` e `markSucceeded`. 03 le ammette solo su comunicazione di Stripe e, per `FAILED → SUCCEEDED`, solo con l'azione del gestore "Segna come rimborsato fuori piattaforma" (`markOffline`).
- **#102**: la cache dell'`Idempotency-Key` (ADR-0011) conserva per 24 ore il corpo delle risposte. Dopo l'anonimizzazione (I22) un replay restituiva ancora nome, email e telefono dell'ospite.

## Decisione

1. **#99.** Ogni `POST` admin che crea una risorsa richiede `Idempotency-Key`: strutture, unità, tariffe e stagioni, foto (l'impronta della richiesta comprende lo SHA-256 dei file caricati), feed iCal, calendari esterni e "Sincronizza ora", conferma della checklist, export completo, link di collegamento a Stripe. `PUT`, `PATCH` e `DELETE` non la richiedono.
   - Restano escluse le `POST` che non cambiano stato: le anteprime `price-preview` e `modify-preview`.
   - Un test sul catalogo delle rotte verifica che ogni `POST` admin abbia il middleware `idempotent` prima del contesto tenant, e che nessuna rotta `PUT`, `PATCH` o `DELETE` lo abbia.
2. **#100.** Negazione predefinita: ogni ruolo diverso da `OWNER` riceve `403 FORBIDDEN` sulle rotte di:
   - uscita dalla piattaforma;
   - export: completo, dell'ospite, CSV delle prenotazioni, elenco e download;
   - pagamenti e rimborsi: cancellazione, rilascio delle date, pagamenti offline, link di recupero, elenco dei rimborsi, "Riprova", "Segna come rimborsato", contestazioni;
   - Stripe: stato del conto e link di collegamento;
   - accessi di supporto: elenco e revoca.

   Il controllo è il middleware `owner` (`RequireOwnerRole`), dopo `tenant`. Gli operatori di supporto restano governati da `EnforceSupportAccess`, che li limita alla sola lettura. Oggi conservazione e gestione degli utenti non hanno rotte nel pannello: la conservazione passa solo da `artisan retention`, e la gestione dei collaboratori non esiste ancora. Quando arriveranno, avranno lo stesso middleware: il test del catalogo confronta l'elenco esatto delle rotte riservate, quindi una rotta nuova obbliga a decidere. La matrice dei permessi vera si definirà con la gestione dei collaboratori.
3. **#101.** `markSucceeded` e `markFailed` accettano solo un rimborso `PENDING`. Sono i metodi del processore degli eventi Stripe e della riconciliazione. Ogni altro percorso rifiuta le due transizioni con `IllegalTransition`:
   - `SUCCEEDED → FAILED` resta solo in `markReversedByProvider`, cioè un evento sul rimborso riletto via API (ADR-0012 punto 23);
   - `FAILED → SUCCEEDED` resta solo in `markOffline`, l'azione del gestore di 03 e AC19. Cambia il metodo in `OFFLINE`, chiede una nota e la ri-autenticazione: non è un esito di Stripe.
4. **#102.** Quando il middleware salva una risposta, `IdempotencyCacheIndex` la collega:
   - a ogni ospite presente nel corpo (`guest.id`, `guest_id`);
   - a ogni preventivo con dati dell'ospite (oggetto con `id` e `guest_email`).

   L'indice vive nello stesso store e scade con le risposte (24 ore). `GuestPrivacyService::erase` cancella le voci collegate all'ospite e ai preventivi delle sue prenotazioni, e l'audit `guest.erased` registra il conteggio `idempotency_cache`. Anche l'anonimizzazione dei preventivi della conservazione le cancella. Dopo l'anonimizzazione la stessa chiave è una richiesta nuova, non un replay.

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| #99: chiave facoltativa sulle creazioni non economiche | Un doppio clic crea due strutture o due foto; la regola "tutte le `POST` che creano" è più semplice da verificare con il catalogo |
| #100: matrice completa dei permessi subito | Senza la gestione dei collaboratori non si sa cosa debba fare un `MANAGER`; la negazione predefinita è sicura e reversibile |
| #101: togliere anche `markOffline` da `FAILED` | È un'azione prevista da 03 e AC19 (rimborso fatto con bonifico); toglierla lascerebbe il gestore senza uscita |
| #102: non salvare il corpo delle risposte con dati personali | Il replay deve restituire la stessa risposta (07); senza corpo il client che ritenta non avrebbe l'ID della risorsa creata |
| #102: TTL più breve della cache | Riduce la finestra ma non la chiude; l'anonimizzazione deve togliere i dati subito (I22) |

## Conseguenze

- I client del pannello mandano già `Idempotency-Key` su ogni `POST` (`panel/api/client.ts`): nessuna modifica al frontend.
- Un `MANAGER` o uno `STAFF` creato a mano nel database vede le prenotazioni ma non tocca soldi, export e uscita.
- Nessuna migration: l'indice è nella cache. Le voci salvate prima del rilascio non sono indicizzate e scadono da sole entro 24 ore.
- Rischio eliminato: copia dei dati dell'ospite sopravvissuta all'anonimizzazione.

## Impatto sui test

- Test da modificare, da atteso-fallito a verdi: `Feature/Api/IdempotencyRoutesTest` (#99), `Feature/Auth/RoleScopeTest` (#100), `Feature/StateMachines/StateMachineGuardsTest` (#101), `Feature/Privacy/IdempotencyCachePrivacyTest` (#102).
- Test aggiunti: catalogo delle rotte con e senza chiave; 403 per `STAFF` e `MANAGER` su ognuna delle 20 rotte; caso I22 della cache in `Feature/AnonymizationCoverageTest`.
- Invarianti toccati: I9 (idempotenza), I22 (anonimizzazione su tutte le copie).

## Aggiornamento della specifica

- [x] Documenti aggiornati con riferimento a questa ADR: 03 (rimborso), 07 (idempotenza, `403 FORBIDDEN` per ruolo), 08 (ruoli), 09 (copia nella cache), 10-TRACEABILITY
- [x] Versione della specifica incrementata
