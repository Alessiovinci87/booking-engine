# ADR-0023 — Milestone M11 "Attivazione clienti e pagina del gestore"

- **Stato**: Accettata (verifica di M11, 2026-11-10)
- **Data**: 2026-11-10
- **Autori**: Claude Code, su indicazione di Alessio
- **Documenti di specifica toccati**: 01 ("Tenant", "Embed"), 02 (`users`, nuova tabella `tenant_invitations`), 07 (API della piattaforma, API pubblica del gestore), 08 ("Autenticazione e accesso", "Multi-tenancy"), 09 (requisito 1, DPA), 11 (M11)

## Contesto

Oggi un cliente si attiva solo da riga di comando: `tenant:create` crea tenant e proprietario con una password scritta da chi lancia il comando, `tenant:dpa` registra il DPA. La password provvisoria va poi consegnata al gestore fuori dal sistema. Per i piloti Alessio vuole un'area web della piattaforma da cui:

- creare un cliente;
- invitare il gestore, che sceglie da solo la password e configura la MFA;
- registrare il DPA;
- vedere a che punto è ogni cliente.

Il tutto **senza** che chi attiva i clienti veda i dati dei clienti.

Il gestore con più strutture, inoltre, non ha una pagina sua: ogni link porta a una sola struttura (`/p/{t}/{p}`).

## Decisione

### 1. Amministratore della piattaforma (11.1)

- Nuovo permesso `users.is_platform_admin` (boolean, predefinito `false`), distinto da `users.is_platform_operator` (accesso di supporto, ADR-0018).
- I due permessi sono indipendenti e nessuno dei due implica l'altro:
  - un amministratore **non** può aprire accessi di supporto né leggere i dati di un tenant;
  - un operatore **non** vede l'area della piattaforma.
- Un amministratore può essere anche proprietario del suo tenant (Alessio). Il permesso non gli dà nulla in più nel pannello del tenant.
- Comando `php artisan platform:admin {email} [--remove]`, con audit `platform.admin_added` / `platform.admin_removed` (senza tenant, come `support.operator_*`).
- Area `/app/piattaforma`: layout proprio, separato dal menu del gestore. Nel menu del gestore compare la voce "Piattaforma" solo per gli amministratori.
- API sotto `/api/v1/admin/platform/*`, con middleware `auth:sanctum`, `panel.fresh`, `mfa` (MFA verificata nella sessione) e il nuovo `platform.admin`:
  - senza permesso → `404 NOT_FOUND`, come una risorsa che non esiste (08);
  - **nessun** middleware `tenant`: l'area non apre il contesto di un tenant per leggere.
- Ogni azione che cambia stato chiede `reauth`: password confermata da meno di 15 minuti, come per le azioni sensibili di 08. Le POST hanno la `Idempotency-Key` (07).
- `GET /admin/auth/session` restituisce anche `platform_admin` (boolean) e `has_tenant` (boolean). Un amministratore senza tenant, dopo l'accesso, arriva direttamente all'area della piattaforma.

### 2. Lettura dello stato dei clienti senza aggirare RLS (11.2)

- Funzione `app_platform_clients()` `SECURITY DEFINER` (come `app_tenant_by_slug` e `app_user_tenants`). Esecuzione concessa solo ad `app_runtime`; revocata a `PUBLIC` e ad `app_admin_ops`.
- Restituisce **solo** questo elenco chiuso di campi:
  - del tenant: `id`, `name`, `slug`, `status`, `created_at`, `dpa_signed_at`, `dpa_version`;
  - `owner_user_id`;
  - lo stato dell'invito più recente: `invitation_status`, `invitation_expires_at`;
  - `stripe_connected`: account con `charges_enabled`;
  - `published_properties`: numero di strutture pubblicate.
- Nessuna colonna di ospiti, prenotazioni, pagamenti o importi.
- L'email del gestore si legge da `users`, che è globale come in tutto il resto del pannello. È un dato del cliente (contatto contrattuale), non di un ospite, ed è necessaria per invitarlo.
- L'area della piattaforma chiama solo questa funzione e `app_tenant_by_slug`: un test architetturale vieta ai controller e ai servizi della piattaforma di usare i modelli di ospiti, prenotazioni, pagamenti, rimborsi, preventivi ed eventi esterni.
- Stato del gestore mostrato nell'elenco:

  | Stato | Quando |
  |---|---|
  | `INVITED` | invito aperto e non scaduto |
  | `INVITE_EXPIRED` | ultimo invito scaduto senza essere usato |
  | `INVITE_REVOKED` | ultimo invito annullato |
  | `PASSWORD_SET` | invito accettato, MFA non ancora configurata |
  | `ACTIVE` | proprietario con MFA attiva |

  Un cliente creato prima di M11 da riga di comando, senza invito, risulta `ACTIVE` se la MFA è attiva, altrimenti `PASSWORD_SET`.

### 3. Il cliente nell'indirizzo dell'area: eccezione alla regola "tenant mai dal client" (11.2–11.4)

- Le azioni su un cliente identificano il tenant con lo **slug nel percorso** (`/admin/platform/clients/{slug}/…`), risolto con `app_tenant_by_slug`.
- È l'unica eccezione alla regola di 08 ("il tenant si ricava solo da membership, slug pubblico…"). Vale solo per le rotte `platform.admin` ed è la stessa scelta dei comandi della piattaforma (`tenant:dpa`, `support:open`), che ricevono lo slug come argomento.
- Le scritture su un tenant (invito, DPA) si fanno con `TenantContext::run($tenantId, …)`, quindi con RLS attiva e solo sulle tabelle che servono: `tenants` (DPA), `tenant_members`, `tenant_invitations`, `outbox_messages`, `audit_log`. Nessuna lettura di dati del tenant oltre a queste.
- Slug inesistente → `404`.

### 4. Nuovo cliente e invito (11.2, 11.3)

- "Nuovo cliente" chiede tre campi:
  - nome dell'attività (1–200 caratteri);
  - email del gestore, unica tra gli utenti, senza distinguere maiuscole;
  - slug: stesse regole di `TenantProvisioning::slugIsValid`, unico. Il controllo di unicità è disponibile anche prima dell'invio (`GET /admin/platform/slug-availability?slug=`).
- In una transazione nel contesto del nuovo tenant si crea:
  - il tenant;
  - l'utente, con una password **inutilizzabile** (hash Argon2id di 64 byte casuali mai mostrati), così nessuno può accedere prima dell'invito;
  - la membership `OWNER`;
  - l'invito;
  - l'email in outbox;
  - l'audit (`tenant.created`, `tenant_member.created`, `tenant.invitation_sent`), con solo ID e ruolo, mai l'email.
- Nuova tabella `tenant_invitations`:
  - tenant-scoped, con RLS abilitata e forzata;
  - FK composita `(tenant_id, …)` verso i membri; `user_id` è un riferimento globale come in `support_access_grants`;
  - colonne `user_id`, `token_hash` (SHA-256), `token_encrypted`, `expires_at` (creazione + **72 ore**), `accepted_at`, `revoked_at`, `created_by`.
- Il token è di 32 byte casuali in base64url e va nel **frammento** del link (`/app/invito#token=…`), come per la reimpostazione della password (ADR-0016): non arriva nei log né nel Referer.
- **Reinvio**: annulla l'invito aperto e ne crea uno nuovo, con nuovo token e nuove 72 ore.
- **Annullamento**: `revoked_at`; il link non vale più. L'utente resta, con la password inutilizzabile; si può reinviare.
- **Accettazione** (`POST /admin/auth/invitation/accept` con token e password):
  - regole di `PasswordPolicy`;
  - token valido, non scaduto, non usato e non annullato, altrimenti un unico esito `INVITATION_INVALID`;
  - imposta la password, segna l'invito come accettato, chiude le eventuali sessioni (`sessions_revoked_at`);
  - non apre una sessione: il gestore accede e il pannello gli impone la configurazione della MFA (08). Stesso comportamento della reimpostazione.
  - Limite: 10 tentativi all'ora per IP.
- **Copia del link d'invito** dalla pagina del cliente: solo dove le email non partono davvero, cioè con `platform.invitation_link_visible` vero. Vale in `local`, `testing` e `staging`; in `production` il flag è sempre falso, qualunque sia la variabile. Il link si mostra solo se l'invito è aperto. L'azione chiede `reauth` ed è registrata nell'audit (`tenant.invitation_link_copied`).
- La "password dimenticata" di un utente invitato funziona come per gli altri utenti: da lì può scegliere la password anche senza l'invito, e lo stato diventa `PASSWORD_SET`.

### 5. DPA dalla pagina del cliente e pubblicazione nello staging (11.4)

- `POST /admin/platform/clients/{slug}/dpa`, con versione (1–50 caratteri) e data della firma (non nel futuro). Usa `DpaService::record`, la stessa logica di `tenant:dpa`, con audit `tenant.dpa_recorded`.
- La guardia `DPA_NOT_SIGNED` alla pubblicazione resta in `production`, `local` e `testing`.
- In **`staging`** la pubblicazione senza DPA è ammessa:
  - la risposta contiene `warnings: ["DPA_NOT_SIGNED"]`;
  - il pannello mostra l'avviso "Accordo sul trattamento dei dati non registrato: in produzione la struttura non si potrebbe pubblicare".
- La scelta dipende solo da `APP_ENV`, non da una variabile: in produzione il DPA non si può aggirare.
- Questo modifica 09 (requisito 1) **solo per lo staging dimostrativo**, che contiene dati inventati (ADR-0021).

### 6. Pagina del gestore (11.5)

- `/p/{tenantSlug}` (pagina) e `/e/{tenantSlug}` (incorporabile), stessa SPA dell'ospite, senza sessione. CSP come le rotte esistenti: `/p/` con `frame-ancestors 'none'`, `/e/` con `frame-ancestors *` (ADR-0022).
- API `GET /public/{tenantSlug}`: elenco delle strutture **pubblicate**, ordinate per nome. Per ciascuna:
  - slug e nome nella lingua richiesta (con il ripiego su `it` già in uso);
  - località (comune e provincia dall'indirizzo);
  - prima foto della prima unità attiva, se esiste;
  - "prezzo da".
- **"Prezzo da"**: il minimo, tra le unità attive della struttura, del prezzo base per notte e dei prezzi per notte delle stagioni non ancora finite. Pulizie e supplementi esclusi; in centesimi interi; `null` se nessuna unità ha un prezzo.
- Con **una sola** struttura pubblicata, `/p/{t}` e `/e/{t}` rispondono con un redirect `302` a `/p/{t}/{p}` (o `/e/{t}/{p}`), conservando `lang` e `da`.
- Tenant inesistente, chiuso o in uscita, oppure senza strutture pubblicate → `404`.
- I link dalla pagina del gestore alle strutture passano `lang` e `da`. La provenienza continua a salvarsi solo sulla prenotazione (ADR-0022).
- **Prenotazioni dirette**: con più strutture la pagina ha un selettore di destinazione, "La pagina del gestore (tutte le strutture)" oppure una struttura. Link, pulsante, calendario incorporato, QR e cartoncino funzionano per entrambe le destinazioni, con `?da=`.
  - Endpoint `GET /admin/direct-booking/tenant`, `…/tenant/qr.{png|svg}` e `…/tenant/card.pdf`.
  - Il cartoncino della pagina del gestore porta il nome del tenant.

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| Area della piattaforma con `app_admin_ops`, ruolo PostgreSQL per le operazioni globali (08) | `app_admin_ops` vede le tabelle dei tenant per i dispatcher: sarebbe un accesso più ampio del necessario. La funzione `SECURITY DEFINER` espone solo l'elenco chiuso di campi |
| Riusare `is_platform_operator` per l'area clienti | La richiesta chiede esplicitamente un permesso distinto: chi attiva clienti non deve per questo poter entrare nei loro dati |
| Password provvisoria scritta dall'amministratore, come in `tenant:create` | La password passerebbe da una persona all'altra fuori dal sistema; l'invito monouso la fa scegliere al gestore |
| Colonna `password_hash` nullable per gli invitati | Cambierebbe il contratto di `users` e i controlli di accesso; un hash inutilizzabile ottiene lo stesso risultato senza modificare lo schema |
| Accettazione dell'invito con sessione già aperta | Diversa dalla reimpostazione (ADR-0016); accedere subito dopo con la nuova password costa un passo e tiene un solo percorso verso la MFA |
| Guardia del DPA disattivabile con una variabile d'ambiente | Una variabile sbagliata in produzione aggirerebbe il requisito 1 di 09; con `APP_ENV` lo staging è l'unica eccezione |
| Pagina del gestore con redirect lato client | Mostrerebbe per un attimo la pagina vuota; il redirect del server conserva i parametri ed è più veloce |

## Conseguenze

- Nuove migration:
  - `users.is_platform_admin`;
  - tabella `tenant_invitations`;
  - funzione `app_platform_clients()`.
- Nessuna modifica ai dati esistenti.
- I clienti creati con `tenant:create` restano validi. Il comando resta disponibile per lo sviluppo e i casi d'emergenza.
- Rischi:
  - un amministratore compromesso può creare clienti e invitare persone, ma non legge i dati dei clienti;
  - il link d'invito copiabile esiste solo fuori dalla produzione.
- Lo staging può pubblicare senza DPA, con avviso; la produzione no.

## Impatto sui test

- **Test da aggiungere**:
  - permesso e area: 404 senza permesso, anche per proprietari e operatori di supporto; MFA verificata obbligatoria; `reauth` sulle azioni;
  - catalogo dei campi di `app_platform_clients()` senza dati di ospiti; test architetturale sui modelli vietati;
  - creazione del cliente con controllo dello slug;
  - invito: 72 ore, monouso, reinvio che annulla il precedente, annullamento, policy della password, nessuna sessione aperta;
  - link copiabile solo fuori dalla produzione;
  - DPA dalla pagina e guardia per ambiente;
  - pagina del gestore: elenco, "prezzo da", redirect con una sola struttura, 404, CSP di `/p/{t}` e `/e/{t}`;
  - prenotazioni dirette per la pagina del gestore, con QR decodificato uguale al link;
  - RLS di `tenant_invitations` (catalogo esistente) e isolamento tra tenant delle nuove rotte;
  - E2E per telefono e computer con axe.
- **Test da modificare**: `TenantIsolationRouteSweepTest` per le rotte della piattaforma, che usano lo slug e non sono rotte del tenant; `PropertyPublishTest` per la guardia del DPA nello staging.
- **Invarianti toccati**: nessuno cambia. I5 (isolamento tra tenant) e I17 (nessun legame tra tenant) valgono anche per la nuova area e per `tenant_invitations`.

## Aggiornamento della specifica

- [x] 01, 02, 07, 08 e 09 aggiornati con riferimento a questa ADR, quando viene accettata
- [x] Versione della specifica incrementata (01 1.2, 02 1.6, 07 1.8, 08 1.8, 09 1.6)
