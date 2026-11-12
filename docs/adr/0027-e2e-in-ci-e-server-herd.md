# ADR-0027 — E2E nella CI di GitHub divisi in parti, server Herd in locale, regola di merge per le modifiche del frontend

- **Stato**: Accettata (verifica della PR #137, 2026-11-12: verificata da Claude per Alessio)
- **Data**: 2026-11-11
- **Autori**: Claude Code, su richiesta di Alessio (11/11/2026: velocizzare il lavoro)
- **Documenti di specifica toccati**: ADR-0006 (riga "Test"), 11-MILESTONES (6.6 resta: E2E su staging), `docs/dev/SETUP-WINDOWS.md` (8.1), `CLAUDE.md`

## Contesto

- La serie E2E completa (16 spec, 55 test) gira solo in locale, uno spec alla volta, e dura circa 36 minuti. Ha già esaurito una volta la memoria del computer.
- Il server E2E locale è `php -S`, che su Windows serve **una richiesta alla volta**: `PHP_CLI_SERVER_WORKERS` non è supportato su Windows. Quando il pannello fa più richieste insieme, una pagina può restare su "Caricamento…" oltre i 10 secondi dei test. È successo l'11/11/2026 ("Oggi" e la verifica MFA in p11, p12-pannello e p12-piattaforma).
- Ogni modifica, anche solo grafica, aspettava la verifica in chat prima del merge.

## Decisione

1. **E2E nella CI di GitHub** (`.github/workflows/e2e.yml`): stessi servizi della CI (PostgreSQL 18, Redis 8), Chromium di Playwright, server `php -S` come prima. Su Linux il server gira in un runner dedicato.
   - **Su ogni pull request** gira la serie **veloce**: m2-panel, m3-guest-booking e m9-panel, cioè accesso e MFA, prenotazione dell'ospite e pannello. Non gira sulle PR in bozza né sulle PR che toccano solo `docs/` o file `.md`.
   - La **serie completa**, divisa in **4 parti parallele**, gira solo:
     - sulle pull request con l'etichetta **`e2e-completa`**, che si mette quando la PR è pronta per il merge (ogni push successivo riesegue la serie completa);
     - a richiesta (workflow_dispatch).
   - **Nessuna serie notturna**: con il repository privato i minuti di Actions sono limitati (vedi "Minuti di Actions").
   - A richiesta si possono eseguire **solo alcuni spec** (campo "spec" del workflow_dispatch), per esempio quelli delle pagine toccate.
   - Le parti sono in `tests/E2E/parti.mjs`. Ogni parte gira su un database nuovo e quindi comincia da m2-panel, che configura la MFA. Gli spec che dipendono l'uno dall'altro restano insieme: p11 prima di p12-*, pre-pilot-flows per ultimo nella sua parte. `parti.mjs --check`, eseguito nella CI, fallisce se uno spec nuovo non sta in nessuna parte.
   - **Artefatti** per 14 giorni: screenshot, `axe.jsonl` (axe resta bloccante), report HTML e tracce dei test falliti.
2. **In locale su Windows gli E2E usano il server di Herd**, cioè nginx e i processi php-cgi di PHP 8.4, che servono più richieste insieme (`tests/E2E/support/herd.ts`).
   - Il global setup scrive un blocco `server` dedicato in `~/.config/herd/config/valet/Nginx/`, che nginx.conf di Herd include, e ricarica nginx. Il global teardown lo toglie.
   - Per i test non cambia niente: stessa porta 8001, stesso indirizzo 127.0.0.1, stesse variabili `E2E_ENV`. Arrivano a PHP come parametri FastCGI e Laravel le legge da `$_SERVER` prima di `.env`.
   - Se la porta è già occupata da un altro server, il global setup si ferma, come faceva `reuseExistingServer: false`.
   - Con `E2E_SERVER=php`, fuori da Windows o senza Herd si usa `php -S` come prima.
3. **CI (`ci.yml`)**: sui branch di lavoro gira solo tramite la pull request, non anche a ogni push (prima girava due volte sui branch `m*`). Su main resta il controllo dopo il merge. Gira anche sulle PR di sola documentazione, perché alcuni test leggono `docs/`.
4. **Regola di merge in `CLAUDE.md`**:
   - le modifiche di **soli testi o grafica del frontend** vanno unite e pubblicate sullo staging con la CI verde e gli spec delle pagine toccate, senza aspettare la verifica in chat;
   - tutto ciò che tocca **backend, database, pagamenti, accessi o privacy** resta con la verifica di Claude come oggi, con la serie completa prima del merge.

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| `--shard` di Playwright | Divide i file senza conoscere le dipendenze: una parte senza m2-panel salterebbe tutti i test che usano la MFA, e p12-* finirebbe senza p11. |
| Serie completa su ogni pull request | Circa 48 minuti di Actions per ogni push di ogni PR, anche per un testo cambiato. |
| `php artisan serve` in locale | Passa al server PHP solo un elenco chiuso di variabili, quindi ignorerebbe l'ambiente E2E (già scartato in `support/environment.ts`). Inoltre resta a una richiesta alla volta. |
| Sito Herd con un nome `.test` (`herd link`) | Cambierebbero l'indirizzo dei test, i cookie e il dominio di Sanctum. Servirebbe anche un `.env` separato, perché Herd non passa variabili diverse per sito. |
| Serie completa ogni notte su main | Circa 48 minuti per notte con commit nuovi, oltre 1.000 minuti al mese: da soli metà della quota del repository privato. La serie completa prima dei merge del backend copre lo stesso rischio. |
| Coda di merge di GitHub (`merge_group`) | Richiede la protezione del branch e un'impostazione del repository. L'etichetta `e2e-completa` ottiene lo stesso controllo senza cambiare le impostazioni; si può aggiungere più avanti. |

## Conseguenze

- Nessun cambiamento di comportamento dell'applicazione né del database.
- I test E2E non cambiano. Cambiano solo il modo di avviare il server in locale e il luogo in cui gira la serie.
- Rischi:
  - Herd condivide i processi php-cgi con gli altri siti locali. Le variabili `E2E_ENV` arrivano con ogni richiesta e precedono `.env`, quindi una richiesta E2E non usa mai il database di sviluppo.
  - Se una versione futura di Herd smette di includere `valet/Nginx/*.conf`, `useHerd()` torna a `php -S`.
- 6.11 (sessione dopo il cambio password, m6-password) è corretto da ADR-0025 (#120): se m6-password fallisce è una regressione, non un difetto noto.

## Minuti di Actions

Repository privato, piano gratuito: circa 2.000 minuti al mese su Linux. Ogni job si paga a minuti interi.

Durate misurate (novembre 2026): CI 4 minuti; serie veloce 5 minuti; serie completa circa 4 × 12 = 48 minuti (8–9 minuti di test per parte più circa 3 di preparazione); Stripe notturna 1 minuto.

Stima mensile con 25 PR al mese, 4 push per PR, 10 PR di backend con in media 1,5 serie complete:

| Voce | Calcolo | Minuti |
|---|---|---|
| CI sulle PR | 25 × 4 × 4 | 400 |
| CI su main dopo il merge | 25 × 4 | 100 |
| Serie veloce | 25 × 4 × 5 | 500 |
| Serie completa | 10 × 1,5 × 48 | 720 |
| Stripe notturna | 30 × 1 | 30 |
| **Totale** | | **circa 1.750** |

Con la configurazione precedente (CI anche sui push dei branch `m*`, serie notturna, serie completa a ogni push delle PR etichettate) la stima superava i 3.000 minuti. Se il totale si avvicina alla quota: meno push per PR (verifiche in locale prima del push), etichetta `e2e-completa` solo all'ultimo push, spec scelti invece della serie completa per le PR piccole.

## Impatto sui test

- Test da aggiungere: `node tests/E2E/parti.mjs --check` nella CI (ogni spec sta in una parte).
- Test da modificare: nessuno.
- Invarianti toccati (I1–I22): nessuno.

## Aggiornamento della specifica

- [x] ADR-0006 (Playwright in CI) e `docs/dev/SETUP-WINDOWS.md` 8.1 aggiornati con riferimento a questa ADR
- [x] `CLAUDE.md`: comandi e regola di merge
