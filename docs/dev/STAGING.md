# Staging dimostrativo su Railway

Ambiente per **far vedere il prodotto**, con soli dati inventati. Decisione e limiti: [ADR-0021](../adr/0021-staging-dimostrativo-railway.md). Non è la produzione: la produzione segue ADR-0015.

## Cosa aspettarsi durante una demo

- **Primo accesso lento.** Il servizio web si spegne quando nessuno lo usa e si riaccende alla prima richiesta: la prima pagina può impiegare 20–60 secondi o rispondere una volta con un errore 502. Basta ricaricare.
- **Conferme dei pagamenti, email e sincronizzazioni dei calendari possono arrivare con fino a 5 minuti di ritardo.** Nello staging il worker delle code gira a orari, ogni 5 minuti, per contenere i costi. Dopo un pagamento di test la prenotazione resta "in pagamento" finché non passa il worker; la pagina dell'ospite si aggiorna da sola.
- **In produzione il worker sarà sempre acceso**: conferme, email e sincronizzazioni arrivano in pochi secondi.
- Le **email non escono**: si leggono nella casella di anteprima `/dev/mail`, visibile solo al proprietario dopo l'accesso con MFA.
- I **pagamenti sono di prova** (Stripe in modalità test): carta `4242 4242 4242 4242`, una qualsiasi data futura e un CVC qualsiasi. Per il 3D Secure: `4000 0027 6000 3184`. Nessun addebito reale.
- Le **foto** caricate restano fino al deploy successivo, poi vanno ricaricate (disco non persistente): vedi "Foto demo dopo un deploy".

## Indirizzi

| Cosa | Indirizzo |
|---|---|
| Pannello | `https://<dominio>/app` |
| Pagina ospite demo | `https://<dominio>/p/demo-alghero/casa-demo-alghero` (dopo la pubblicazione) |
| Casella email | `https://<dominio>/dev/mail` (solo proprietario, dopo l'accesso) |
| Salute | `https://<dominio>/up` |

`<dominio>` è `web-production-32b0a.up.railway.app`, generato da Railway per il servizio `web` il 09/11/2026.

## Primo accesso del proprietario demo

1. Accedi al pannello con `proprietario.demo@example.test` e la password mostrata una sola volta dal seeder (consegnata da Claude Code fuori dal repository, mai nei rapporti). Se è andata persa, si rigenera con il reset della password del gestore (ADR-0016).
2. Configura la MFA (app di autenticazione) e conserva i codici di recupero.
3. Pagamenti: il seeder lascia la struttura in bozza senza account Stripe (ADR-0021). Due modi:
   - **dal pannello**: pagina **Pagamenti** → collega Stripe. Si apre l'onboarding di Stripe in modalità test, da completare con i dati di prova che Stripe stesso suggerisce;
   - **da riga di comando**, con un account connesso di test già attivo: `railway ssh --service web -- php artisan stripe:demo-account --account=acct_…`.
4. L'account risulta attivo nella pagina Pagamenti (l'aggiornamento da webhook può richiedere fino a 5 minuti, vedi sopra).
5. **Strutture** → Casa Demo Alghero → **Pubblica**. Da qui la pagina ospite è raggiungibile.

## Servizi e impostazioni (progetto Railway `booking-engine`)

Lavorare **solo** in questo progetto. Gli altri progetti dell'account non si toccano.

| Servizio | Origine | Impostazioni |
|---|---|---|
| `web` | `Dockerfile` | `APP_ROLE=web`; dominio pubblico; **Serverless / App sleeping** attivo; pre-deploy `php artisan migrate --database=pgsql_migrator --force --no-interaction`; healthcheck `/up`; regione EU West |
| `cron` | `Dockerfile` | `APP_ROLE=cron`; **Cron schedule** `*/5 * * * *`; restart policy `NEVER`; nessun dominio; regione EU West |
| `postgres` | `docker/postgres/Dockerfile` (`RAILWAY_DOCKERFILE_PATH`) | volume su `/var/lib/postgresql`; nessun dominio pubblico; regione EU West |
| `redis` | immagine `redis:8` | start command `/bin/sh -c 'exec redis-server --requirepass "$REDIS_PASSWORD" --save "" --appendonly no --maxmemory 48mb --maxmemory-policy noeviction'` (la shell serve a espandere la variabile); nessun dominio pubblico |

Il deploy si fa dalla cartella del repository con `railway up --service web`, `railway up --service cron` (stessa immagine, ruolo diverso) e `railway up --service postgres`. Le impostazioni della tabella si applicano con l'API GraphQL di Railway (`serviceInstanceUpdate`: `multiRegionConfig`, `sleepApplication`, `cronSchedule`, `preDeployCommand`, `healthcheckPath`, `restartPolicyType`, `startCommand`): la CLI non le espone e il Config as Code è deprecato (ADR-0021). Dopo aver cambiato lo start command di un servizio da immagine serve un nuovo deploy (`serviceInstanceDeployV2`), non un redeploy.

### Variabili

Solo nomi: i valori stanno nelle variabili di Railway e non si scrivono mai nel repository, nei log o nei rapporti. Le password sono generate casualmente alla creazione.

- **postgres**: `POSTGRES_USER`, `POSTGRES_PASSWORD`, `POSTGRES_DB`, `APP_TEST_DATABASE`, `APP_MIGRATOR_PASSWORD`, `APP_RUNTIME_PASSWORD`, `APP_ADMIN_OPS_PASSWORD`, `APP_RETENTION_PASSWORD`, `APP_RETENTION_SET_ROLE_FOR_TESTS=0`, `PGDATA` lasciata al valore dell'immagine.
- **redis**: `REDIS_PASSWORD`.
- **web** e **cron** (stessi valori, tranne `APP_ROLE`):
  - applicazione: `APP_ENV=staging`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL=https://<dominio>`, `APP_LOCALE=it`, `LOG_CHANNEL=stderr`, `LOG_LEVEL=info`, `TRUSTED_PROXIES=*`;
  - database: `DB_HOST=postgres.railway.internal`, `DB_PORT=5432`, `DB_DATABASE`, `DB_USERNAME=app_runtime`, `DB_PASSWORD`, `DB_MIGRATOR_*`, `DB_ADMIN_OPS_*`, `DB_RETENTION_*`, `DB_SSLMODE=disable` (rete privata);
  - Redis: `REDIS_HOST=redis.railway.internal`, `REDIS_PORT=6379`, `REDIS_PASSWORD`, `SESSION_DRIVER=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`;
  - sessione: `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=<dominio>`, `SANCTUM_STATEFUL_DOMAINS=<dominio>`;
  - pagamenti: `PAYMENT_GATEWAY=stripe`, `STRIPE_KEY` e `STRIPE_SECRET` di **test**, `STRIPE_WEBHOOK_SECRET` dell'endpoint dello staging;
  - email: `MAIL_MAILER=log`, `MAIL_PREVIEW_STAGING=true`, `MAIL_PREVIEW_STORE=redis`, `MAIL_FROM_ADDRESS`;
  - allerte e privacy: `ALERT_EMAILS`, `ALERT_QUEUE_DELAY_MINUTES=15`, `PLATFORM_PRIVACY_NOTICE_URL`, `PLATFORM_SUBPROCESSORS_URL`.

### Webhook Stripe

Endpoint Connect di test su `https://<dominio>/webhooks/stripe` con gli eventi di 05 ("Webhook"), creato con l'API di Stripe (modalità test). Il suo segreto va solo in `STRIPE_WEBHOOK_SECRET` dei servizi `web` e `cron`.

### Dati demo

Una sola volta, dopo il primo deploy riuscito:

```
railway ssh --service web -- php artisan db:seed --class='Database\Seeders\DemoSeeder' --force
```

`railway ssh` richiede una chiave SSH registrata sull'account Railway (`railway ssh keys add`); la prima volta si accetta la chiave dell'host `ssh.railway.com`.

Il seeder mostra la password del proprietario **una sola volta**. Rieseguirlo non duplica nulla.

### Foto demo dopo un deploy

Dopo ogni deploy del servizio `web` i file delle foto spariscono (le righe nel database restano). Per ricaricare le foto dimostrative delle unità demo:

```
railway ssh --service web -- php artisan tinker --execute='require "docker/app/staging-demo-photos.php";'
```

- Lo script (`docker/app/staging-demo-photos.php`, dentro l'immagine) toglie le foto con file mancanti e ricarica tre immagini per unità; le unità con foto integre si saltano, quindi si può rieseguire.
- `railway ssh` entra come `root`, mentre il server web gira come `www-data`: lo script passa da solo file e cartelle al proprietario della cartella del disco. Non serve più correggere i permessi a mano (senza, le foto rispondevano 404).
- Controllo: la pagina ospite demo mostra le foto.

## Costi

Limite dell'account: avviso a 8 $, blocco a 10 $ al mese (tutti i progetti). Stima di questo progetto: 4–6 $ al mese. Il consumo reale si legge con `railway usage` o nella dashboard. Per fermare tutto senza perdere i dati: rimuovere il dominio e il cron schedule; per azzerare i costi: eliminare il progetto `booking-engine` (solo quello).
