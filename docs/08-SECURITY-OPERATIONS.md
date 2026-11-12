# 08 — Sicurezza e operatività

Versione: 1.12 · Data: 12/11/2026 · Modifiche: ADR-0005, [CHANGELOG-v1.1](CHANGELOG-v1.1.md); 1.2: ADR-0008, ADR-0009; 1.3: ADR-0012 (webhook, ri-autenticazione dei rimborsi, allerte della riconciliazione); 1.4: ADR-0013 (SSRF: solo porta 443, nomi riservati, tutti gli indirizzi risolti pubblici, reti bloccate aggiuntive, `CURLOPT_RESOLVE`; token dei feed e dei preventivi cercati per hash con funzioni SECURITY DEFINER); 1.5: ADR-0016 (gestione password del gestore); 1.6: [ADR-0020](adr/0020-difetti-verifica-pre-pilota.md) (negazione predefinita per i ruoli diversi da `OWNER`); 1.7: [ADR-0022](adr/0022-milestone-m10-prenota-dal-sito.md) (vista embed incorporabile da qualsiasi sito) · 1.8: area della piattaforma, invito del gestore, eccezione dello slug per le rotte della piattaforma ([ADR-0023](adr/0023-milestone-m11-clienti-pagina-gestore.md)) · 1.9: risposte senza cookie alle sessioni revocate ([ADR-0025](adr/0025-sessione-dopo-cambio-password.md)) · 1.10: amministratori della piattaforma dall'area ([ADR-0024](adr/0024-milestone-m12-restyling-card.md)), riepilogo (12.9) · 1.11: dispositivo ricordato per la MFA ([ADR-0026](adr/0026-dispositivo-ricordato-mfa.md)) · 1.12: segno sotto il vecchio ID di sessione dopo il cambio password e limite di connessione del controllo delle password compromesse ([ADR-0028](adr/0028-segno-della-sessione-dopo-cambio-password.md))

> Le precisazioni di sicurezza di [ADR-0013](adr/0013-precisazioni-m5-calendari-preventivi.md) (punti 1–6, 24, 36) valgono come parte di questo documento.

## Multi-tenancy: due livelli

### Livello applicativo
- Ogni tabella tenant-scoped ha `tenant_id NOT NULL` e indice che lo include.
- Il tenant si ricava **solo** da: membership dell'utente autenticato, slug/token pubblico, account Stripe del webhook, record padre già verificato nei job. Mai dal body o dalla query del client. Unica eccezione: le rotte dell'area della piattaforma (`platform.admin`) identificano il cliente con lo slug nel percorso, risolto con `app_tenant_by_slug`, e scrivono solo invito, membri, DPA, outbox e audit dentro `TenantContext::run` ([ADR-0023](adr/0023-milestone-m11-clienti-pagina-gestore.md) punto 3).
- Policy Laravel su ogni modello; global scope Eloquent per `tenant_id` come difesa aggiuntiva, non come unica barriera.
- Risorsa di altro tenant → `404`, mai `403`.

### Livello database (RLS)
- Ruoli PostgreSQL separati:
  - `app_migrator`: proprietario delle tabelle, usato solo dalle migration
  - `app_runtime`: usato dall'applicazione, **non** proprietario, **senza** `BYPASSRLS`
  - `app_admin_ops`: per operazioni globali (job di sistema cross-tenant, supporto), con accesso auditato
- Su ogni tabella tenant-scoped: `ENABLE ROW LEVEL SECURITY` e `FORCE ROW LEVEL SECURITY`.
- Policy fail-closed:

```sql
CREATE FUNCTION app_current_tenant() RETURNS uuid
LANGUAGE sql STABLE AS $$
  SELECT NULLIF(current_setting('app.tenant_id', true), '')::uuid
$$;

CREATE POLICY tenant_isolation ON reservations
  USING (tenant_id = app_current_tenant())
  WITH CHECK (tenant_id = app_current_tenant());
```

  Se `app.tenant_id` non è impostato, `app_current_tenant()` è `NULL` e nessuna riga è visibile o scrivibile. Un valore non UUID solleva errore e la transazione fallisce.

- Il tenant si imposta con `SET LOCAL app.tenant_id = …` **all'inizio di ogni transazione**, tramite un unico servizio (`TenantContext::run($tenantId, fn)`). Vietato `SET` di sessione: con connection pooling resterebbe su connessioni riutilizzate.
- Middleware HTTP: apre la transazione con il contesto tenant per ogni richiesta admin e pubblica. Job in coda: ogni job serializza `tenant_id` verificato e lo imposta all'avvio.
- Job cross-tenant (polling iCal, riconciliazione, scadenze): un dispatcher con `app_admin_ops` seleziona gli ID da elaborare, poi ogni elemento viene elaborato in un job separato con `app_runtime` e contesto tenant.

### Integrità tra tenant nel database (ADR-0005)
RLS filtra le righe lette e scritte, ma i controlli delle chiavi esterne in PostgreSQL **ignorano RLS**: una FK semplice accetterebbe un riferimento a una riga di un altro tenant. Per questo tutte le relazioni tra tabelle tenant-scoped usano FK composite `(tenant_id, parent_id) → parent(tenant_id, id)`, con `UNIQUE (tenant_id, id)` su ogni genitore (02). Così il database rifiuta qualsiasi legame trasversale anche se il codice sbaglia (I17).

### Scritture di inventario
Solo `InventoryService` scrive `inventory_occupancies` (02). Un controllo statico in CI fallisce se altre classi eseguono insert o update su quel modello o tabella.

### Test di isolamento (CI obbligatoria)
- Per ogni endpoint admin: richiesta con utente del tenant A su risorsa del tenant B → `404`.
- Per ogni tabella tenant-scoped: query diretta con `app_runtime` senza contesto → 0 righe; con contesto A → solo righe di A; insert con `tenant_id` di B sotto contesto A → errore.
- Test che fallisce se una nuova tabella con `tenant_id` non ha RLS abilitata e forzata (controllo su `pg_class.relrowsecurity` e `relforcerowsecurity`).
- Test che fallisce se una FK tra due tabelle con `tenant_id` non include `tenant_id` (controllo su `pg_constraint`).
- Test che tenta di inserire, sotto il contesto del tenant A, una prenotazione con `unit_id` del tenant B → errore di FK.

## Autenticazione e accesso

- Pannello: Laravel Sanctum con cookie SPA, `SameSite=Lax`, `Secure`, `HttpOnly`; CSRF attivo (token mancante o scaduto → `419 CSRF_TOKEN_EXPIRED`, ADR-0008). Rotte di accesso sotto `/api/v1/admin/auth/*` (07).
- Password: minimo 12 caratteri, controllo contro liste di password compromesse (Have I Been Pwned, solo il prefisso di 5 caratteri dello SHA-1; fail-open con avviso nel log a ogni mancata risposta, senza password né email; ADR-0009; limite di connessione di 4 secondi, ADR-0028), hash Argon2id.
- **MFA obbligatoria** (TOTP) per ogni utente del pannello, con 10 codici di recupero monouso salvati come hash (`user_recovery_codes`, ADR-0008). Un codice TOTP già usato non vale una seconda volta. Nessuna operazione admin senza MFA verificata nella sessione; la configurazione è possibile solo finché la MFA non è attiva.
- Dispositivo ricordato ([ADR-0026](adr/0026-dispositivo-ricordato-mfa.md)): dopo un codice valido il gestore può far ricordare il browser per 30 giorni (`security.mfa.trusted_device_days`, scadenza fissa non prorogata dall'uso). Token di 32 byte in un cookie `HttpOnly`, `SameSite=Strict`, `Secure`, con percorso `/api/v1/admin/auth`; nel database solo l'hash SHA-256 (`trusted_devices`). Al login da quel browser la password resta obbligatoria e la MFA della sessione risulta verificata. Non vale se creato prima di `users.sessions_revoked_at` (ogni chiusura delle sessioni lo invalida) né per amministratori della piattaforma e operatori di supporto, anche se il permesso arriva a sessione aperta. Revoca dall'Account senza password; pulizia notturna di scaduti e invalidati (`auth:prune-trusted-devices`); audit con soli ID.
- Password del gestore ([ADR-0016](adr/0016-gestione-password-gestore.md)): cambio dal pannello con la password attuale e la MFA verificata; "password dimenticata" con risposta sempre identica, link monouso di 60 minuti salvato come hash (token nel frammento dell'indirizzo), 3 richieste/ora per email e 10 per IP; la reimpostazione non apre la sessione e la MFA resta obbligatoria. Cambio e reimpostazione chiudono le altre sessioni (`users.sessions_revoked_at`, confronto al microsecondo) e inviano un'email di avviso.
- Sessione: scadenza per inattività 2 h, assoluta 12 h; ri-autenticazione per azioni sensibili (rimborsi: cancellazione con rimborso > 0, "Riprova", "Segna come rimborsato", ADR-0012 punto 24; cambio account Stripe, export completo (anche l'export CSV delle prenotazioni e l'export dei dati di un ospite, ADR-0014 punto 25), cambio email, anonimizzazione dell'ospite ADR-0014), valida 15 minuti.
- Risposta a una sessione chiusa per revoca (hash della password cambiato, `sessions_revoked_at`): `401 UNAUTHENTICATED` **senza** cookie di sessione né `XSRF-TOKEN`, così una richiesta partita prima del cambio password e arrivata dopo non sostituisce nel browser la sessione rigenerata ([ADR-0025](adr/0025-sessione-dopo-cambio-password.md)). Vale per tutte le richieste in ritardo, non solo la prima: sotto il vecchio ID della sessione che ha cambiato la password resta solo un segno, senza utente né MFA, che per 120 secondi (`security.session.superseded_grace_seconds`) risponde senza cookie; dopo, il vecchio cookie riceve una sessione nuova ([ADR-0028](adr/0028-segno-della-sessione-dopo-cambio-password.md)). Le sessioni scadute ricevono il cookie di una sessione nuova.
- Ruoli: `OWNER` attivo nella 1.0; `MANAGER` e `STAFF` definiti nelle policy ma non assegnabili da UI. Negazione predefinita ([ADR-0020](adr/0020-difetti-verifica-pre-pilota.md)): ogni ruolo diverso da `OWNER` riceve `403` su uscita, export, pagamenti e rimborsi, Stripe, accessi di supporto e, quando avranno rotte nel pannello, conservazione e utenti.
- Area della piattaforma ([ADR-0023](adr/0023-milestone-m11-clienti-pagina-gestore.md)): amministratori con `users.is_platform_admin` (comando `platform:admin`), distinto da `is_platform_operator`; nessuno dei due implica l'altro. MFA verificata obbligatoria, `404` per chi non ha il permesso, `reauth` su ogni azione che cambia stato. Lo stato dei clienti si legge solo da `app_platform_clients()` (`SECURITY DEFINER`, elenco chiuso di campi, nessun dato di ospiti, prenotazioni o pagamenti). Il gestore è invitato con un link monouso di 72 ore (token nel frammento, salvato come hash), sceglie la password con `PasswordPolicy` e configura la MFA al primo accesso; il link copiabile dalla pagina del cliente esiste solo fuori dalla produzione.
- Amministratori della piattaforma dall'area ([ADR-0024](adr/0024-milestone-m12-restyling-card.md), 12.8): invito con le stesse garanzie di quello del gestore (token di 32 byte nel frammento, solo hash nel database, 72 ore, `PasswordPolicy`, un unico esito per i token non validi, MFA obbligatoria per entrare nell'area), email da un job in coda con soli ID perché l'outbox è per tenant; il permesso non crea membership. Revoca con ri-autenticazione; vietati il proprio permesso e l'ultimo amministratore attivo con MFA, con le righe degli amministratori bloccate (`FOR UPDATE`) contro le revoche incrociate. Audit con soli ID. Il comando `platform:admin` resta per le emergenze.
- Riepilogo della piattaforma ([ADR-0024](adr/0024-milestone-m12-restyling-card.md), 12.9): i conteggi per cliente vengono da `app_platform_activity` (`SECURITY DEFINER` di `app_migrator`, colonne solo numeriche più l'ID del tenant, verificate da un test sul catalogo), con politiche `definer_lookup` di sola lettura per `app_migrator` su `external_calendars` e `inventory_conflicts`. La risposta contiene solo totali, stati, nome e slug dei clienti: un test verifica che non compaiano email, nomi o ID di ospiti e prenotazioni.
- Accesso di supporto al tenant di un cliente ([ADR-0018](adr/0018-precisazioni-m7-completamento.md) punti 19–25): operatore di piattaforma (`users.is_platform_operator`) con MFA, autorizzazione a tempo creata da `support:open` (motivazione obbligatoria, massimo 2 ore), pannello in sola lettura imposto dal server, banner "Accesso di supporto", revocabile dal gestore, `AuditLog` e pagina "Accessi di supporto" visibili al cliente. Con `app_runtime` e il tenant dell'autorizzazione, non con `app_admin_ops`: RLS resta attiva.

## Token pubblici

- Token casuali di 32 byte (base64url), salvati **solo come hash** (SHA-256) tranne i token dei feed iCal, che servono in chiaro per mostrare l'URL al gestore (cifrati a riposo, con hash per la ricerca).
- Link prenotazione ospite: scadenza 90 giorni dopo il check-out (poi `404`, ADR-0014 punto 26).
- Link preventivo: scadenza = `Quote.expires_at`.
- Nessun token Stripe o segreto negli URL; `Referrer-Policy: strict-origin-when-cross-origin`.

## Protezione dell'import iCal (SSRF)

Vedi 06. Implementazione in un unico client HTTP dedicato (`SafeHttpFetcher`) usato solo per URL forniti dagli utenti: allowlist di schema, risoluzione DNS controllata, blocco reti private/riservate, ricontrollo dopo redirect, limite dimensione e tempo, nessun header di autenticazione interno, egress dal solo worker di sync.

## Dati e cifratura

- In transito: TLS 1.2+ ovunque, HSTS sul dominio pubblico (`Strict-Transport-Security` dall'applicazione sulle risposte https; dietro un load balancer serve `TRUSTED_PROXIES`, ADR-0014 punti 27–28).
- A riposo: dischi cifrati dal provider; cifratura applicativa (Laravel `encrypted` cast) per URL iCal importati, segreti MFA, eventuali token di terze parti.
- Chiavi applicative e segreti (Stripe, email, database) solo in variabili d'ambiente del server o secret manager; mai nel repository. Rotazione documentata.
- Dati di carta: **mai** sui nostri server. Tutto passa da Stripe Checkout.
- Log applicativi: nessun dato personale dell'ospite oltre all'ID; email mascherate; payload webhook non salvati integralmente (solo ID, tipo, hash).

## Header e frontend

- Pagina ospite e pannello: CSP restrittiva (`default-src 'self'`, Stripe solo dove serve), `X-Content-Type-Options: nosniff`.
- Pannello: `frame-ancestors 'none'`.
- Vista embed (iframe, solo le rotte `/e/`): `frame-ancestors *`, incorporabile da qualsiasi sito ([ADR-0022](adr/0022-milestone-m10-prenota-dal-sito.md)); nessun cookie di sessione nell'iframe; il pagamento si apre sempre fuori dall'iframe (finestra principale, nuova scheda o link `target="_top"`). Pagina ospite, preventivo, pannello e API restano `frame-ancestors 'none'`. Le origini registrate dal gestore (`embed_allowed_origins`) servono solo al controllo `Origin` dell'API pubblica. L'altezza arriva al sito con `postMessage` (solo un numero) e `/embed.js` la accetta solo dalla nostra origine e da iframe marcati `data-booking-engine`.

## Audit log

Scritto per: modifiche a struttura, unità, tariffe, stagioni, politiche; ogni transizione di stato di prenotazioni, pagamenti, preventivi, conflitti; rimborsi; blocchi; calendari esterni; accessi e fallimenti di login; accessi di supporto; export di dati. Append-only (revoca di `UPDATE`/`DELETE` ad `app_runtime`), conservato 24 mesi; la cancellazione a scadenza usa solo il ruolo `app_retention` (11, attività 7.2). Gli eventi senza tenant (es. login con email inesistente) hanno `tenant_id` NULL (ADR-0008). Anche `payment_events` è append-only nel database (ADR-0009).

## Backup e ripristino

| Elemento | Politica |
|---|---|
| Database | snapshot giornaliero + WAL continuo (point-in-time recovery 7 giorni) |
| Conservazione | 30 giornalieri, 12 mensili |
| Cifratura | backup cifrati, chiavi separate dai dati |
| Copia | in una seconda regione UE, altro provider o bucket con account separato |
| Storage foto | versioning attivo, 30 giorni |
| Test di ripristino | mensile, automatizzato, in ambiente isolato; esito registrato (invariante I10) |
| Obiettivi | RPO ≤ 15 min, RTO ≤ 4 h |

## Monitoraggio e allerte

| Segnale | Soglia | Canale |
|---|---|---|
| Errori applicativi (Sentry) | nuovo tipo o > 10/min | email + notifica push |
| Coda Horizon in ritardo | job in attesa > 5 min | push |
| Webhook Stripe falliti | ≥ 3 consecutivi | push |
| Prenotazione in `CAPTURING` | > 1 h | push + email |
| Prenotazione in `CAPTURE_FAILED` | all'ingresso e a 12 h | email al gestore |
| Occupazione scaduta non rilasciata | > 30 min | push |
| Incoerenza stato/occupazione (I15) | qualsiasi | push, incidente P1 |
| Rimborso `FAILED` dopo 3 tentativi | qualsiasi | email al gestore |
| Rimborso riuscito dichiarato fallito da Stripe (`SUCCEEDED → FAILED`, ADR-0012 punto 23) | urgente | log `critical` ed email al gestore; nessuna email all'ospite |
| Feed iCal non letto dall'OTA | > 24 h | avviso nel pannello |
| Calendario `UNHEALTHY` | per tenant | email al gestore; riepilogo giornaliero interno |
| Conflitto aperto | qualsiasi | email immediata al gestore |
| Backup o test di ripristino falliti | qualsiasi | push |
| Uptime pagina ospite | 2 controlli falliti | push |

Fino a 6.4 il canale "push" è sostituito da log ed email agli indirizzi della piattaforma (`ALERT_EMAILS`), una email per segnale ogni 60 minuti (ADR-0014 punti 19–21, `OperationalAlerts`).

Health check: `GET /up` (applicazione, database, Redis, coda).

## Ambienti

- `local`, `staging`, `production`, completamente separati (database, Redis, chiavi Stripe test/live, dominio email).
- Staging usa solo Stripe in modalità test e dati sintetici. Mai copie di produzione con dati reali di ospiti.
- Deploy da CI (GitHub Actions) dopo test verdi; migration eseguite con `app_migrator`; rollback documentato.
- Dipendenze: aggiornamenti di sicurezza settimanali (Dependabot), `composer audit` e `npm audit` in CI.

## Gestione incidenti

Classi:

| Classe | Esempi | Presa in carico |
|---|---|---|
| P1 | doppia prenotazione reale, pagamento confermato senza prenotazione, accesso tra tenant, data breach | entro 1 h nelle fasce di supporto, riepilogo scritto entro 24 h |
| P2 | sync fermo per più strutture, webhook non elaborati, email non inviate | entro 4 h lavorative |
| P3 | errori di interfaccia, richieste di modifica | entro 2 giorni lavorativi |

Procedura P1: contenimento (sospendere vendite dell'unità o della funzione), comunicazione al gestore, analisi su audit log, correzione, ADR o post-mortem con test di regressione. Per i data breach vale anche la procedura di 09.

Fasce di supporto e responsabilità contrattuali vanno definite **prima della vendita** nelle condizioni di servizio. Nessuna promessa di assistenza 24/7 nella 1.0.
