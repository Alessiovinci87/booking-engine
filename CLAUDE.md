# Istruzioni per Claude Code

Questo repository implementa la specifica in `docs/`. La specifica è la fonte di verità.

## Regole

1. Prima di implementare una funzionalità, leggi i documenti di `docs/` che la riguardano. Se il codice e la specifica divergono, vince la specifica.
2. Non cambiare un comportamento concordato senza una ADR in `docs/adr/` (usa `0000-template.md`). Se una richiesta contraddice la specifica, fermati e segnalalo. Le ADR scritte durante una milestone hanno stato **"Proposta"** finché la verifica della milestone non le accetta.
3. Si lavora **una milestone alla volta** secondo `docs/11-MILESTONES.md`: attività nell'ordine indicato, Definition of Done, regola "Quando ci si ferma", rapporto di fine milestone. Le scelte tecniche sono in `docs/adr/0006-scelte-di-implementazione.md`: non introdurre librerie o strutture diverse senza una nuova ADR.
4. Ogni invariante I1–I22 (02) e ogni criterio di accettazione (01) deve avere almeno un test automatico. La matrice in `docs/10-TRACEABILITY.md` indica quale; aggiornala quando aggiungi servizi, tabelle o endpoint.
5. Stati: solo tramite i metodi di servizio delle macchine a stati. Mai `update(['status' => ...])` diretti.
6. Denaro in centesimi interi, date di soggiorno `[check_in, check_out)`, timestamp UTC.
7. Mai accettare `tenant_id` dal client. Ogni transazione imposta `SET LOCAL app.tenant_id` tramite `TenantContext`.
8. Ogni nuova tabella con `tenant_id` deve avere RLS abilitata e forzata: c'è un test che fallisce altrimenti.
9. Chiamate Stripe con idempotency key; conferme solo da webhook verificato o lettura API.
10. URL forniti dagli utenti solo tramite `SafeHttpFetcher`.
11. Nessun dato personale dell'ospite in log, URL, ICS esportati o metadata Stripe.
12. Testi utente tramite chiavi di traduzione (ospite `it`/`en`, pannello `it`).
13. Le occupazioni si scrivono **solo** tramite `InventoryService`. Mai insert/update diretti su `inventory_occupancies`.
14. Ogni relazione tra tabelle tenant-scoped è una FK composita `(tenant_id, parent_id)`.
15. Prima di chiamare Stripe si persiste lo stato intermedio; un'occupazione con sessione di pagamento si rilascia solo dopo aver chiuso o verificato la sessione.
16. I feed iCal sono per destinazione e non servono mai un calendario vuoto per "spegnersi".
17. Nessun valore personale nell'audit log; durate di conservazione solo da `RetentionPolicy`.
18. Merge e deploy (ADR-0027):
    - **Modifiche di soli testi o grafica del frontend** (componenti, stili, chiavi di traduzione, nessun cambio di API o dati): bastano la CI verde (con la serie E2E veloce) e gli spec delle pagine toccate. Si eseguono in locale o con il workflow E2E e il campo "spec". Poi merge e deploy sullo staging, senza attendere la verifica di Claude in chat.
    - **Tutto ciò che tocca backend, database, pagamenti, accessi o privacy** resta con la verifica di Claude come oggi. Prima del merge serve la serie E2E completa: etichetta `e2e-completa` sulla PR e tutte le parti verdi.
    - Nel dubbio vale la seconda regola.

## Comandi

Guida completa dell'ambiente: `docs/dev/SETUP-WINDOWS.md`. Tutti i comandi si eseguono in `C:\dev\booking-engine`.

- Servizi locali: `docker compose up -d --wait` (PostgreSQL 18 su `127.0.0.1:5434`, Redis 8 su `127.0.0.1:6380`; porte da `DB_HOST_PORT`/`REDIS_HOST_PORT` in `.env`)
- Migration: `php artisan migrate --database=pgsql_migrator` (sempre con `app_migrator`; con la connessione predefinita `app_runtime` le migration falliscono per scelta)
- Test: `composer test` (Pest: suite `Unit`, `Feature` su PostgreSQL reale come `app_runtime`, `Arch`) / `npx playwright test --workers=1` (in locale con il server di Herd se presente; una parte: `npx playwright test $(node tests/E2E/parti.mjs parte-2) --workers=1`)
- Stile: `composer lint` (Pint `--test`); correzione automatica: `vendor/bin/pint`
- Analisi statica: `composer analyse` (Larastan livello 8, senza baseline; da M7, ADR-0018)
- Frontend: `npm run dev`, `npm run build`, `npm run typecheck`
- Server di sviluppo: `php artisan serve` (pannello `/app`, ospite `/p/{tenantSlug}/{propertySlug}`)
- Code: `php artisan queue:work` in locale su Windows; Horizon solo in staging e produzione
- CI: `.github/workflows/ci.yml` (stessi script di `docker/postgres/init` per ruoli ed estensioni); E2E: `.github/workflows/e2e.yml`:
  - serie veloce su ogni PR (non sulle bozze né sulle PR di sola documentazione);
  - serie completa in 4 parti solo a richiesta e con l'etichetta `e2e-completa`, da mettere all'ultimo push (nessuna serie notturna: minuti di Actions limitati);
  - spec scelti: `gh workflow run e2e.yml --ref <branch> -f spec="m9-panel p12-pannello"`;
  - artefatti: screenshot, axe, report.

## Dove stanno le cose

- Dominio: `app/Domain/<Area>/` (Inventory, Reservations, Pricing, Payments, Calendar, Quotes, Privacy, Tenancy)
- Controller API: `app/Http/Controllers/Api/V1/{Admin,Public}`
- Contesto tenant: `App\Domain\Tenancy\TenantContext`, middleware `tenant`, job con `TenantAwareJob` + `InteractsWithTenant`
- Test di catalogo RLS e FK composite: `tests/Feature/Architecture/`; controlli architetturali: `tests/Arch/`
