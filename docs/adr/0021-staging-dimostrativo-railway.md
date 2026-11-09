# ADR-0021 — Staging dimostrativo su Railway a costo minimo

- **Stato**: Proposta
- **Data**: 2026-11-09
- **Autori**: Claude Code, su indicazione di Alessio
- **Documenti di specifica toccati**: 08-SECURITY-OPERATIONS ("Ambienti"), 11-MILESTONES (6.4); ADR-0015 (servizi per ambiente, solo per lo staging)

## Contesto

Alessio vuole uno staging su Railway solo per **far vedere il prodotto**, con vincoli espliciti:

- progetto Railway nuovo (`booking-engine`), senza toccare gli altri progetti dell'account;
- **limite di spesa di 10 $ al mese per tutto l'account**, compresi gli altri due progetti;
- risorse minime; spegnimento automatico dove possibile; accettabile un primo avvio lento;
- pagamenti con **Stripe in modalità test**;
- email nella **casella di anteprima** (`/dev/mail`), riservata al proprietario;
- worker delle code **a orari** (circa 2,30 $/mese) invece che sempre acceso.

ADR-0015 (Proposta) descrive l'ambiente completo previsto per la produzione: `web`, `worker` con Horizon, `scheduler`, PostgreSQL con volume, Redis con AOF e backup. Con il limite di 10 $ quella struttura non entra: worker e scheduler sempre accesi costano da soli più del budget disponibile.

## Decisione

Per il **solo staging dimostrativo** si usa una versione ridotta di ADR-0015. La produzione resta come in ADR-0015.

### Servizi (progetto `booking-engine`, ambiente `production` di Railway usato come staging, regione EU West)

| Servizio | Origine | Avvio | Note |
|---|---|---|---|
| `web` | `Dockerfile` (FrankenPHP, PHP 8.4), `APP_ROLE=web` | `frankenphp php-server` su `$PORT` | Unico dominio pubblico. **App sleeping** attivo: si spegne senza traffico e si riaccende alla prima richiesta (decine di secondi). Pre-deploy: `php artisan migrate --database=pgsql_migrator --force` |
| `cron` | stessa immagine, `APP_ROLE=cron` | Cron di Railway `*/5 * * * *` | `schedule:run`, poi `queue:work --stop-when-empty --max-time=240`, poi termina. Sostituisce `worker` e `scheduler` |
| `postgres` | `docker/postgres/Dockerfile` (`postgres:18` con gli script di `docker/postgres/init`) | entrypoint ufficiale | Volume su `/var/lib/postgresql`. Ruoli e `btree_gist` come in locale e in CI. `APP_RETENTION_SET_ROLE_FOR_TESTS=0`. Solo rete privata |
| `redis` | immagine `redis:8` | `redis-server` con password, **senza persistenza**, `maxmemory` piccolo, `noeviction` | Code, cache, sessioni, limiti, casella di anteprima. Solo rete privata |

Nessun servizio di backup: lo staging contiene solo dati inventati.

### Ritardi dovuti al worker a orari

Con il cron ogni 5 minuti, conferme dei pagamenti (il webhook risponde subito ma il job gira al passaggio successivo), email e sincronizzazioni dei calendari possono arrivare **fino a 5 minuti dopo** (qualche minuto in più se Railway avvia il cron in ritardo). Le attività pianificate a un minuto preciso (ogni 5 o 15 minuti, orarie, notturne) girano solo se il cron parte in quel minuto: se Railway lo avvia in ritardo, quel giro salta e si recupera al successivo. Per lo staging è accettabile; in produzione worker e scheduler sono sempre accesi (ADR-0015).

L'allerta "coda in ritardo" (08) diventa configurabile con `ALERT_QUEUE_DELAY_MINUTES` (predefinito 5, come prima); nello staging vale 15 per non scattare a ogni giro del cron.

### Casella di anteprima delle email nello staging

- Attiva solo con `APP_ENV=staging` **e** `MAIL_PREVIEW_STAGING=true`; in produzione resta spenta qualunque sia la variabile.
- I messaggi stanno nello store della cache indicato da `MAIL_PREVIEW_STORE` (Redis), condiviso tra `cron`, che invia, e `web`, che mostra la casella. Stessi limiti di prima: ultimi 200 messaggi, al massimo 30 giorni (categoria G di 09).
- `/dev/mail` risponde solo a un utente del pannello con ruolo **OWNER** e MFA verificata nella sessione (`ProtectMailPreview`); a chiunque altro, anche agli operatori della piattaforma, risponde 404. In locale resta aperta come prima.
- Con `MAIL_MAILER=log` nessuna email esce davvero: gli indirizzi degli ospiti demo sono comunque `@example.test`.

### Pagamenti e dati demo

- `PAYMENT_GATEWAY=stripe` con le chiavi di **test** e un endpoint webhook Connect dedicato allo staging (`/webhooks/stripe`, eventi di 05), come chiede la revisione di sicurezza di M6. Il gateway finto resta ammesso solo in `local` e `testing`.
- `DemoSeeder` con un gateway diverso da `fake`: non crea l'account Stripe finto, lascia la struttura in **bozza** e non crea le prenotazioni online né il preventivo pagato (servono il pagamento simulato). Crea tutto il resto: struttura, unità, tariffe, prenotazioni manuali, pagamenti offline, calendari demo, feed e un secondo preventivo inviato. Il proprietario collega un account Stripe di test dalla pagina Pagamenti (onboarding Stripe Connect con dati di test), pubblica, e gli ospiti pagano su Stripe Checkout con le carte di test.

### Altri limiti accettati per lo staging

- Le foto stanno sul disco locale del servizio `web`, che non è persistente: dopo un nuovo deploy le foto caricate spariscono (le righe restano). In produzione: storage a oggetti europeo (ADR-0015).
- Redis senza persistenza: a un riavvio si perdono sessioni (nuovo accesso), cache, casella di anteprima e job non ancora eseguiti. I dispatcher pianificati ricreano i job mancanti dallo stato del database.
- Log di Railway con conservazione fuori dall'UE: ammissibile per lo staging perché contiene solo dati inventati e i log non hanno dati personali (08).

### Costo stimato

Circa 4–6 $ al mese per il progetto (web che dorme quasi sempre, cron ~2,30 $, PostgreSQL e Redis minimi, volume < 1 GB). Il limite rigido dell'account resta 10 $ (avviso a 8 $), impostato da Alessio.

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| Worker e scheduler sempre accesi (ADR-0015) | Fuori budget: con gli altri progetti si supera il limite di 10 $ |
| Worker sempre acceso ma scheduler a orari | Costa quasi come il servizio completo; il guadagno (email immediate) non serve per una demo |
| `QUEUE_CONNECTION=sync` nel servizio web | Le chiamate esterne (Stripe, iCal) finirebbero nelle richieste e nelle transazioni del web: contraddice 05 e 06 |
| Gateway finto anche in staging | Contraddice la configurazione obbligatoria della revisione di sicurezza di M6 (`PAYMENT_GATEWAY=stripe`) |
| Email vere con Resend in modalità test | Serve un dominio verificato; la casella di anteprima basta per mostrare i messaggi |
| Template PostgreSQL di Railway | Non garantisce PostgreSQL 18 né l'esecuzione degli script dei ruoli; l'immagine ufficiale con gli script è identica a locale e CI |
| Config as Code (`railway.json`) | Deprecato da Railway (supporto fino al 01/12/2026). Le impostazioni dei servizi si applicano con la CLI e l'API e sono elencate in `docs/dev/STAGING.md` |

## Conseguenze

- Nuovi file: `Dockerfile`, `.dockerignore`, `docker/app/start.sh`, `docker/app/php.ini`, `docker/postgres/Dockerfile`, `docs/dev/STAGING.md`.
- `MailPreviewBox` può usare uno store della cache; `ProtectMailPreview` protegge `/dev/mail`; `config/mail.php` ha `preview.staging` e `preview.store`.
- `config/alerts.php`: `queue_delay_minutes` da `ALERT_QUEUE_DELAY_MINUTES` (predefinito invariato).
- `DemoSeeder` ha una variante senza pagamenti simulati.
- Nessun cambiamento per locale, CI e produzione.

## Impatto sui test

- Test aggiunti: `tests/Feature/Communications/MailPreviewStagingTest.php` (store della cache, casella spenta senza variabile e in produzione, `/dev/mail` solo per OWNER con MFA); in `tests/Feature/DemoSeederTest.php` la variante con Stripe.
- Test modificati: nessuno.
- Invarianti toccati: nessuno.

## Aggiornamento della specifica

- [ ] 08 "Ambienti": staging dimostrativo come da questa ADR, alla sua accettazione
- [ ] 11: 6.4, staging
- [x] 10-TRACEABILITY: `ProtectMailPreview`, `MailPreviewStagingTest`
