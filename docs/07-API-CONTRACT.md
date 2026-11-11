# 07 — Contratto API

Versione: 1.10 · Data: 11/11/2026 · Modifiche: [CHANGELOG-v1.1](CHANGELOG-v1.1.md); 1.2: ADR-0008, ADR-0009; 1.3: ADR-0010 (codici, rotte, avvisi e guardia dei pagamenti dopo M2; API pubblica senza CSRF, `UNIT_NOT_BOOKABLE`); 1.4: ADR-0012 (`GET /admin/disputes`, `502 PAYMENT_PROVIDER_REJECTED`, ri-autenticazione dei rimborsi); 1.5: ADR-0013 (calendari, feed, conflitti e preventivi dopo M5); 1.6: [ADR-0020](adr/0020-difetti-verifica-pre-pilota.md) (`Idempotency-Key` su ogni `POST` che crea una risorsa, `403 FORBIDDEN` per i ruoli diversi da `OWNER`); 1.7: [ADR-0022](adr/0022-milestone-m10-prenota-dal-sito.md) (`source`, `by_source`, `direct-booking`) · 1.8: area della piattaforma, invito, DPA, `GET /public/{t}` e prenotazioni dirette del gestore ([ADR-0023](adr/0023-milestone-m11-clienti-pagina-gestore.md)) · 1.9: amministratori della piattaforma ([ADR-0024](adr/0024-milestone-m12-restyling-card.md), 12.8), riepilogo (12.9) · 1.10: dispositivo ricordato per la MFA ([ADR-0026](adr/0026-dispositivo-ricordato-mfa.md))

REST JSON, prefisso `/api/v1`. Tre superfici con autenticazione diversa:

| Superficie | Prefisso | Autenticazione | Tenant risolto da |
|---|---|---|---|
| Pubblica (ospite) | `/api/v1/public/{tenantSlug}/{propertySlug}` | nessuna; rate limit per IP | slug nell'URL |
| Accesso ospite a una prenotazione/preventivo | `/api/v1/public/reservations/{code}`, `/api/v1/public/quotes/{token}` | token segreto nel link | token |
| Pannello gestore | `/api/v1/admin` | Sanctum (cookie SPA), MFA obbligatoria | membership dell'utente |
| Webhook | `/webhooks/stripe` | firma Stripe | `event.account` |
| ICS export | `/ical/{feed_token}.ics` (un feed per unità e destinazione) | token del feed | token |

Il `tenant_id` non viene **mai** accettato dal client.

L'API pubblica non usa cookie di sessione e quindi non usa il token CSRF (ADR-0010). È protetta dal rate limit, dall'`Idempotency-Key` sulle `POST` e, per le chiamate dalla vista incorporata, dal controllo dell'header `Origin` rispetto agli `embed_allowed_origins` del tenant (02).

## Convenzioni

- `Content-Type: application/json`; date `YYYY-MM-DD`; timestamp ISO 8601 UTC; importi `{ "amount_cents": 158500, "currency": "EUR" }`.
- Intervalli di soggiorno: `{ "check_in": "2027-08-10", "check_out": "2027-08-17" }` con check-out escluso.
- Lingua: header `Accept-Language` (`it` | `en`, fallback `en`) o parametro `locale`.
- Paginazione cursor-based: `?cursor=…&limit=50` (max 100); risposta `{ "data": [...], "next_cursor": "…" | null }`.
- **Idempotenza**: tutte le `POST` che creano prenotazioni, checkout, preventivi, rimborsi o qualsiasi altra risorsa (strutture, unità, tariffe e stagioni, foto, feed, calendari esterni, export, collegamento a Stripe: [ADR-0020](adr/0020-difetti-verifica-pre-pilota.md)) o cambiano stato richiedono header `Idempotency-Key` (UUID, conservato 24 h per utente/IP). Stessa chiave + stesso body → stessa risposta; stessa chiave + body diverso → `422 IDEMPOTENCY_KEY_REUSED`. `PUT`, `PATCH` e `DELETE` non la richiedono; per le foto l'impronta della richiesta comprende il contenuto dei file.
- **Concorrenza ottimistica** sulle modifiche admin: header `If-Match: "<version>"`; versione non corrispondente → `412`.

## Formato errori

```json
{
  "error": {
    "code": "DATES_UNAVAILABLE",
    "message": "Le date selezionate non sono più disponibili.",
    "details": { "unit_id": "…", "nights": ["2027-08-12"] },
    "request_id": "01J…"
  }
}
```

| HTTP | Codici |
|---|---|
| 400 | `VALIDATION_FAILED` (`details.fields`: errori per campo) |
| 401 | `UNAUTHENTICATED`, `MFA_REQUIRED`, `MFA_SETUP_REQUIRED`, `INVALID_CREDENTIALS`, `INVALID_MFA_CODE` |
| 403 | `FORBIDDEN` (anche per l'API pubblica chiamata da un'origine non ammessa, ADR-0011), `REAUTH_REQUIRED`, `SUPPORT_READ_ONLY`, `SUPPORT_ACCESS_INACTIVE` (accesso di supporto, ADR-0018 punto 22) |
| 404 | `NOT_FOUND` (anche per risorse di altri tenant: mai `403`) |
| 409 | `IDEMPOTENCY_KEY_IN_USE` (ADR-0011), `TENANT_SLUG_TAKEN`, `USER_EMAIL_TAKEN`, `OWNER_ALREADY_ACTIVE`, `INVITATION_NOT_OPEN` (area della piattaforma, ADR-0023), `ADMIN_ALREADY_ACTIVE`, `CANNOT_REMOVE_SELF`, `LAST_PLATFORM_ADMIN` (amministratori della piattaforma, ADR-0024), `DATES_UNAVAILABLE`, `CHECKOUT_EXPIRED`, `CONFLICT_OPEN`, `ILLEGAL_TRANSITION`, `PRICE_CHANGED`, `MFA_ALREADY_ENABLED`, `EXTERNAL_CALENDARS_ACTIVE`, `UNIT_NOT_BOOKABLE`, `ICS_FEED_EXISTS`, `UNIT_IS_INSTANT`, `QUOTE_ALREADY_ACCEPTED`, `QUOTE_CHECKOUT_IN_PROGRESS` (ADR-0013), `GUEST_HAS_ACTIVE_RESERVATION` (ADR-0014), `TENANT_OFFBOARDING`, `TENANT_NOT_OFFBOARDING`, `TENANT_CLOSED`, `OFFBOARDING_NOT_READY` (`details.missing`: `feeds_retired` o `export_wait`) (ADR-0018), `SUPPORT_ACCESS_NOT_ACTIVE` (ADR-0018 punto 24) |
| 419 | `CSRF_TOKEN_EXPIRED` (la SPA richiede un nuovo cookie CSRF e ripete una volta) |
| 410 | `QUOTE_EXPIRED`, `QUOTE_REVOKED`, `QUOTE_EXHAUSTED`, `FEED_RETIRED`, `EXPORT_EXPIRED` (ADR-0018) |
| 412 | `VERSION_MISMATCH` |
| 422 | `MIN_NIGHTS_NOT_MET`, `OCCUPANCY_EXCEEDED`, `AMOUNT_BELOW_MINIMUM`, `PAYMENTS_NOT_ENABLED`, `IDEMPOTENCY_KEY_REUSED`, `INVALID_ICAL_URL`, `CANCELLATION_POLICY_MISSING`, `PRIVACY_POLICY_MISSING`, `DPA_NOT_SIGNED` (ADR-0014), `NO_ACTIVE_UNITS`, `TRANSLATION_IT_MISSING`, `QUOTE_EMAIL_MISSING`, `CHECKLIST_STEP_INVALID` (ADR-0013), `PASSWORD_RESET_INVALID` (ADR-0016), `INVITATION_INVALID` (ADR-0023) |
| 429 | `RATE_LIMITED` |
| 502 | `PAYMENT_PROVIDER_REJECTED` (richiesta rifiutata da Stripe; codice di Stripe in `details.provider_code`, ADR-0012) |
| 503 | `PAYMENT_PROVIDER_UNAVAILABLE` (Stripe non risponde) |

Nello **staging** dimostrativo (ADR-0023 punto 5) `DPA_NOT_SIGNED` non blocca `POST /properties/{id}/publish`: la pubblicazione riesce e la risposta contiene `warnings: ["DPA_NOT_SIGNED"]`. In `production`, `local` e `testing` resta una guardia.

I messaggi `message` sono localizzati; il client si basa sempre su `code`.

---

## API pubblica (ospite)

Senza cookie né CSRF. Ogni richiesta con intestazione `Origin` deve provenire dall'origine dell'app o da una delle `embed_allowed_origins` del tenant, altrimenti `403 FORBIDDEN` (ADR-0011).

### `GET /public/{t}` *(ADR-0023)*
Pagina del gestore: nome dell'attività e strutture **pubblicate**, ordinate per nome nella lingua richiesta. Per ciascuna: `slug`, `name` (con il ripiego di `GET /public/{t}/{p}`), `locality` (`city`, `province`), `photo` (prima foto della prima unità attiva, o `null`) e `price_from` (`{ amount_cents, currency }` o `null`). "Prezzo da" = minimo, tra le unità attive, del prezzo base per notte del piano attivo e dei prezzi per notte delle stagioni non ancora finite; pulizie e supplementi esclusi. Tenant inesistente, non attivo o senza strutture pubblicate: `404 NOT_FOUND`. Le pagine `/p/{t}` e `/e/{t}` con una sola struttura pubblicata rispondono `302` verso `/p/{t}/{p}` (o `/e/{t}/{p}`) conservando `lang` e `da` validi.

### `GET /public/{t}/{p}`
Struttura pubblicata: nomi e descrizioni nella lingua richiesta (con `translation_fallback: true` se manca), foto, orari, politiche, unità attive con capienza e foto, `privacy_policy_url`, `terms_url` e le rispettive versioni `privacy_version`, `terms_version` (primi 12 caratteri esadecimali dello SHA-256 dell'URL, ADR-0011). Una struttura pubblicata senza unità attive risponde con `units: []`: la pagina ospite mostra "Nessuna disponibilità al momento" (ADR-0010).

### `GET /public/{t}/{p}/availability?unit_id=&from=&to=`
Notti non vendibili per unità nell'intervallo (max 18 mesi). Non rivela il motivo (prenotazione, blocco, conflitto). Unità con vendite sospese o non attiva: `409 UNIT_NOT_BOOKABLE` (ADR-0010).

```json
{ "unit_id": "…", "unavailable_nights": ["2027-08-10", "…"], "min_nights_by_night": { "2027-08-01": 5 } }
```

### `POST /public/{t}/{p}/quote-price`
Calcola il prezzo senza creare nulla. Body: `unit_id`, `check_in`, `check_out`, `adults`, `children`. Risposta: righe, totale, caparra, saldo, `booking_mode`, politica di cancellazione. Errori: `MIN_NIGHTS_NOT_MET`, `OCCUPANCY_EXCEEDED`, `DATES_UNAVAILABLE`, `UNIT_NOT_BOOKABLE` (unità con vendite sospese o non attiva, ADR-0010).

### `POST /public/{t}/{p}/reservations` · Idempotency-Key
Avvia una prenotazione. Body:

```json
{
  "unit_id": "…", "check_in": "2027-08-10", "check_out": "2027-08-17",
  "adults": 4, "children": 1,
  "guest": { "first_name": "…", "last_name": "…", "email": "…", "phone": "…", "country_code": "DE" },
  "locale": "en",
  "accepted_terms_version": "2026-11-01", "accepted_privacy_version": "2026-11-01",
  "expected_total_cents": 158500
}
```

`guest.notes` è facoltativo. `source` è facoltativo: provenienza dal parametro `da` del link (`sito`, `google`, `instagram`, `facebook`, `whatsapp`, `qr`, `email`), salvata in `reservations.direct_source`; fuori elenco → `400 VALIDATION_FAILED` ([ADR-0022](adr/0022-milestone-m10-prenota-dal-sito.md)). `accepted_privacy_version` è obbligatorio e deve coincidere con `privacy_version` della struttura; `accepted_terms_version` deve coincidere con `terms_version`, oppure essere `null` se la struttura non ha condizioni (altrimenti `400 VALIDATION_FAILED`, ADR-0011).

Il server ricalcola il prezzo; se diverso da `expected_total_cents` → `409 PRICE_CHANGED` con il nuovo prezzo in `details.price` (formato di `quote-price`). Risposta `201`:

```json
{ "reservation_code": "K7Q2MZ4A", "status": "AWAITING_PAYMENT", "checkout_url": "https://checkout.stripe.com/…", "checkout_expires_at": "…", "access_token": "…" }
```

`access_token` compare solo qui (nel database resta l'hash) e serve a `GET /public/reservations/{code}` (ADR-0011). Limite: 10 richieste ogni 10 minuti per IP e per email.

Il client apre `checkout_url` **in top-level** (`window.top.location` o nuova scheda se l'iframe non lo consente).

### `GET /public/reservations/{code}?token=`
Stato della prenotazione per l'ospite (riepilogo, stato leggibile, importi pagati e dovuti, politica). Usato dalla pagina di ritorno da Stripe con polling ogni 2 s fino a 60 s. Il token arriva nella risposta di `POST /reservations` e nell'email; viene confrontato con l'hash. Codice o token errati → `404 NOT_FOUND`, senza distinguere i due casi. La risposta non contiene dati personali dell'ospite né `checkout_url`; include `status`, `booking_mode`, struttura e unità, date, ospiti, `contract_total`, `deposit_due`, `balance_due`, `paid`, `outstanding`, `economic_status`, `refund_status`, `approval_deadline`, `confirmed_at`, `cancelled_at` e la politica di cancellazione congelata (ADR-0011).

### `GET /public/quotes/{token}`
Preventivo: unità, date, ospiti, righe, sconto, totale, scadenza, `booking_mode`. Scaduto → `410 QUOTE_EXPIRED`.

### `POST /public/quotes/{token}/accept` · Idempotency-Key
Body: dati ospite (precompilati), versioni di termini e privacy accettati. Blocca la riga del preventivo, controlla scadenza, tentativi e disponibilità; **non** ricalcola il prezzo (congelato). Risposta come `POST /reservations`.

Se esiste già un tentativo attivo (`IN_CHECKOUT`) ancora valido, restituisce `200` con **lo stesso** `reservation_code` e `checkout_url`, senza creare nulla (I21). Tentativi esauriti → `410 QUOTE_EXHAUSTED`. Il secondo accept risponde con `access_token: null`; un tentativo in corso non più recuperabile → `409 QUOTE_CHECKOUT_IN_PROGRESS`; preventivo già accettato → `409 QUOTE_ALREADY_ACCEPTED` (ADR-0013 punti 39–41).

---

## API pannello (`/admin`)

### Accesso (ADR-0008)
Sotto `/admin/auth/`, con sessione Sanctum e CSRF:

| Metodo | Percorso | Note |
|---|---|---|
| POST | `/auth/login` | email e password; risponde `{ mfa_setup_required, mfa_verified }` (`mfa_verified` true se il browser è un dispositivo ricordato valido, ADR-0026); limite 5 tentativi/15 min per account e per IP |
| GET | `/auth/session` | `{ mfa_enabled, mfa_verified, trusted_device_available, trusted_device_days }` (ADR-0026: la spunta si offre solo se `trusted_device_available`) |
| POST | `/auth/logout` | |
| GET/POST | `/auth/mfa/setup` | solo con la MFA non ancora attiva: QR (SVG generato in locale) e chiave; la conferma restituisce 10 codici di recupero, una sola volta |
| POST | `/auth/mfa/verify` | `code` TOTP oppure `recovery_code`; `remember_device` facoltativo *(ADR-0026)*: imposta il cookie del dispositivo ricordato per 30 giorni, ignorato per amministratori della piattaforma e operatori di supporto; stesso limite di tentativi del login |
| POST | `/auth/confirm-password` | ri-autenticazione valida 15 minuti per le azioni sensibili (`403 REAUTH_REQUIRED` senza) |
| POST | `/auth/password/forgot` | *(ADR-0016)* senza sessione; `{ email }` → sempre `202 { status: "accepted" }`, che l'email esista o no; limite 3/ora per email e 10/ora per IP (`429 RATE_LIMITED`); link monouso di 60 minuti via email (outbox) |
| POST | `/auth/password/reset` | *(ADR-0016)* senza sessione; `{ token, password, password_confirmation }` → `204`; `422 PASSWORD_RESET_INVALID` per link inesistente, scaduto, usato o sostituito; chiude tutte le sessioni e **non** apre la sessione: dopo serve il login con la MFA |
| POST | `/auth/password` | *(ADR-0016)* sessione con MFA verificata; `{ current_password, password, password_confirmation }` → `204`; `401 INVALID_CREDENTIALS` con la password attuale errata (limite del login); chiude le altre sessioni (confronto al microsecondo con `sessions_revoked_at`), la corrente resta aperta |
| GET | `/auth/devices` | *(ADR-0026)* sessione con MFA verificata; `{ data: [ { id, browser, platform, created_at, last_used_at, expires_at, current } ] }`: solo i dispositivi validi dell'utente |
| POST | `/auth/devices/{device}/revoke` | *(ADR-0026)* sessione con MFA verificata; → `204`, senza ri-autenticazione; `404 NOT_FOUND` se non è un dispositivo dell'utente; cancella il cookie se è il dispositivo corrente |
| POST | `/auth/devices/revoke-all` | *(ADR-0026)* sessione con MFA verificata; → `204`; cancella il cookie |

Ogni altra rotta `/admin/*` richiede, nell'ordine: sessione valida (2 h di inattività, 12 h assolute), MFA verificata nella sessione, limite di 300 richieste/min per utente, tenant dalla membership.

### Area della piattaforma *(ADR-0023)*

Solo per gli amministratori della piattaforma (`users.is_platform_admin`): sessione valida, MFA verificata, permesso (`404 NOT_FOUND` per chiunque altro, anche proprietari e operatori di supporto), **senza** contesto di tenant. Il cliente si identifica con lo slug nel percorso (unica eccezione alla regola "tenant mai dal client", ADR-0023 punto 3). Nessun dato degli ospiti. Le azioni chiedono la ri-autenticazione (`403 REAUTH_REQUIRED`) e le POST la `Idempotency-Key`.

| Metodo | Percorso | Note |
|---|---|---|
| GET | `/admin/platform/session` | `{ user: { id, email }, has_tenant, invitation_link_visible }` |
| GET | `/admin/platform/summary` | `{ data: { clients: { invited, active, suspended, offboarding }, published_properties, direct_bookings: { month: { month, count, total_cents }, previous: { … } }, alerts: [ { slug, name, stripe_missing, dpa_missing, invitation_expiring, calendars_unsynced, conflicts_open } ] } }`: solo totali e stati (12.9, ADR-0024). *invitato* = cliente attivo con il gestore senza MFA; prenotazioni `DIRECT_WEB` confermate per data di conferma nei mesi di calendario di Europe/Rome; `alerts` solo per i clienti con almeno un avviso; i clienti chiusi non contano. Nessuna email, nessuna singola prenotazione, nessun dato degli ospiti |
| GET | `/admin/platform/clients` | `{ data: [ { slug, name, status, created_at, owner: { email, status, invitation_expires_at }, stripe_connected, published_properties, dpa: null \| { signed_at, version } } ] }`; `owner.status` ∈ `INVITED`, `INVITE_EXPIRED`, `INVITE_REVOKED`, `PASSWORD_SET`, `ACTIVE` |
| GET | `/admin/platform/clients/{slug}` | un cliente, stessa forma; `404` se lo slug non esiste |
| GET | `/admin/platform/slug-availability?slug=` | `{ slug, valid, available }` |
| POST | `/admin/platform/clients` | `{ name, owner_email, slug }` → `201 { data }`; crea tenant, gestore con password inutilizzabile, membership `OWNER` e invito (email in outbox); `409 TENANT_SLUG_TAKEN`, `409 USER_EMAIL_TAKEN` |
| POST | `/admin/platform/clients/{slug}/invitation` | nuovo invito (annulla quello aperto) → `200 { data }`; `409 OWNER_ALREADY_ACTIVE` se il gestore ha già scelto la password |
| POST | `/admin/platform/clients/{slug}/invitation/revoke` | annulla l'invito aperto → `200 { data }`; `409 INVITATION_NOT_OPEN` |
| POST | `/admin/platform/clients/{slug}/dpa` | `{ version, signed_at }` (versione 1–50 caratteri, data `AAAA-MM-GG` non nel futuro) → `200 { data }`; stessa logica di `tenant:dpa` (`DpaService::record`), audit `tenant.dpa_recorded` con l'amministratore come autore |
| GET | `/admin/platform/admins` | `{ data: [ { id, email, mfa_enabled, last_login_at, status, invitation_expires_at, is_self } ] }`; `status` ∈ `INVITED`, `INVITE_EXPIRED`, `PASSWORD_SET`, `ACTIVE`; solo gli amministratori della piattaforma (12.8, ADR-0024) |
| POST | `/admin/platform/admins` | `{ email }` → `201 { data }`; utente con password inutilizzabile e `is_platform_admin`, senza membership, e invito di 72 ore in `platform_admin_invitations` (email da un job con soli ID, dopo il commit); ri-autenticazione; `409 USER_EMAIL_TAKEN` (tranne un amministratore invitato, mai entrato e poi rimosso); audit `platform.admin_invited` |
| POST | `/admin/platform/admins/{userId}/invitation` | nuovo invito (annulla quello aperto) → `200 { data }`; `409 ADMIN_ALREADY_ACTIVE` se ha già scelto la password; audit `platform.admin_invitation_resent` |
| GET | `/admin/platform/admins/{userId}/invitation/link` | `{ url }` con `Cache-Control: no-store`, come il link del gestore (mai in produzione: `404`); audit `platform.admin_invitation_link_copied`; `409 INVITATION_NOT_OPEN` |
| POST | `/admin/platform/admins/{userId}/revoke` | toglie il permesso e annulla l'invito aperto → `204`; ri-autenticazione; `409 CANNOT_REMOVE_SELF`, `409 LAST_PLATFORM_ADMIN` (resterebbero solo amministratori senza MFA; righe bloccate nella transazione); `404` se non è amministratore; audit `platform.admin_removed` |
| GET | `/admin/platform/clients/{slug}/invitation/link` | `{ url }` con `Cache-Control: no-store`, solo con `platform.invitation_link_visible` (mai in produzione: altrimenti `404`); ri-autenticazione; audit `tenant.invitation_link_copied`; `409 INVITATION_NOT_OPEN` |

Accettazione dell'invito, senza sessione come la reimpostazione della password:

| Metodo | Percorso | Note |
|---|---|---|
| POST | `/admin/auth/invitation/accept` | `{ token, password, password_confirmation }` → `204`; `PasswordPolicy`; `422 INVITATION_INVALID` per invito inesistente, scaduto, usato, annullato o sostituito; limite 10/ora per IP (`429 RATE_LIMITED`); chiude le sessioni e **non** apre la sessione: dopo il login il pannello chiede la configurazione della MFA |


Tutte richiedono utente autenticato con MFA verificata nella sessione e membership `OWNER` nel tenant attivo (nella 1.0 c'è un solo tenant per utente; header `X-Tenant` riservato per il futuro, validato contro le membership). Negazione predefinita ([ADR-0020](adr/0020-difetti-verifica-pre-pilota.md)): un ruolo diverso da `OWNER` riceve `403 FORBIDDEN` sulle rotte di uscita dalla piattaforma, export, pagamenti e rimborsi, Stripe e accessi di supporto; la matrice dei permessi arriverà con la gestione dei collaboratori.

### Struttura e unità
| Metodo | Percorso | Note |
|---|---|---|
| GET/POST | `/properties` | elenco e creazione (ADR-0010) |
| GET/PATCH | `/properties/{id}` | incluse traduzioni; `approval_window_hours` 1–48 (ADR-0012 punto 22) |
| POST | `/properties/{id}/publish` | richiede, nell'ordine: ≥ 1 unità attiva (`422 NO_ACTIVE_UNITS`), traduzione `it` (`422 TRANSLATION_IT_MISSING`), politica di cancellazione predefinita della struttura (`422 CANCELLATION_POLICY_MISSING`, ADR-0009), link all'informativa privacy (`422 PRIVACY_POLICY_MISSING`, ADR-0011), DPA firmato (`422 DPA_NOT_SIGNED`, ADR-0014), account Stripe del tenant con `charges_enabled` (`422 PAYMENTS_NOT_ENABLED`). Risponde con il codice della prima guardia non soddisfatta e l'elenco di tutte in `details.missing`; già pubblicata → `200` senza modifiche; archiviata → `409 ILLEGAL_TRANSITION`. Senza `Idempotency-Key` finché non c'è il meccanismo generico di I9: l'operazione è idempotente per natura (ADR-0010) |
| GET | `/properties/{id}/direct-booking` | link della struttura per lingua e provenienza, URL della vista incorporata e di `/embed.js`, stato di pubblicazione; nessun dato personale ([ADR-0022](adr/0022-milestone-m10-prenota-dal-sito.md)) |
| GET | `/properties/{id}/direct-booking/qr.{png\|svg}?locale=it\|en` e `/card.pdf?locale=it\|en` | QR del link con `da=qr` e cartoncino A6 da stampare, come download ([ADR-0022](adr/0022-milestone-m10-prenota-dal-sito.md)) |
| GET | `/direct-booking/tenant`, `/direct-booking/tenant/qr.{png\|svg}?locale=it\|en`, `/direct-booking/tenant/card.pdf?locale=it\|en` | stesse voci per la pagina del gestore `/p/{t}` (`tenant_name`, `published_count`, link, vista incorporata, QR e cartoncino con il nome dell'attività), [ADR-0023](adr/0023-milestone-m11-clienti-pagina-gestore.md) |
| GET/POST | `/properties/{id}/units` | |
| GET/PATCH | `/units/{id}` | cambio a `INSTANT` rifiutato se ci sono calendari esterni attivi (`409 EXTERNAL_CALENDARS_ACTIVE`, `details.active_calendars`); disattivare l'ultima unità attiva di una struttura pubblicata è consentito (il pannello mostra un avviso, ADR-0010); `cancellation_policy_id` facoltativa, solo tra le politiche della stessa struttura |
| GET/POST | `/units/{id}/photos` | elenco e caricamento; lettura con URL firmato |
| PUT | `/units/{id}/photos/order` | corpo `photo_ids`; la prima foto è la copertina (ADR-0010) |
| DELETE | `/units/{id}/photos/{photoId}` | (ADR-0010) |
| GET/POST | `/units/{id}/ics-feeds` | un feed per destinazione (`BOOKING`, `AIRBNB`, `OTHER`), accoppiato al calendario importato dallo stesso canale; restituisce URL e ultima lettura |
| POST | `/ics-feeds/{id}/rotate` | nuovo token; il vecchio resta `FROZEN` 7 giorni. Creazione di un feed già esistente per la destinazione → `409 ICS_FEED_EXISTS` (ADR-0013 punti 24–29) |
| GET | `/units/{id}/calendar-checklist` | stato dei passi di collegamento a stella (06; ADR-0013 punto 35) |
| POST | `/units/{id}/calendar-checklist/confirm` | conferma del gestore di un passo manuale (`step` nel body; `422 CHECKLIST_STEP_INVALID`) |
| PATCH | `/units/{id}/sales` | sospende o riattiva le vendite dell'unità |

### Tariffe
| Metodo | Percorso |
|---|---|
| GET/PATCH | `/units/{id}/rate-plan` |
| GET/POST/PATCH/DELETE | `/units/{id}/seasons[/{seasonId}]` (le risposte di `GET`, `POST` e `PATCH` contengono `warnings`: `{ code: "SEASON_OVERLAP_SAME_PRIORITY", priority, seasons: [{ id, name, first_night, last_night }] }`, ADR-0010) |
| POST | `/units/{id}/price-preview` (stesso calcolo della pubblica) |

### Calendario
| Metodo | Percorso | Note |
|---|---|---|
| GET | `/calendar?unit_id=&from=&to=` | occupazioni (prenotazioni in ogni stato occupante e blocchi manuali), eventi esterni con classificazione eco, conflitti, con origine |
| POST/DELETE | `/units/{id}/blocks[/{blockId}]` | blocchi manuali |
| GET/POST | `/units/{id}/external-calendars` | validazione URL (06): `422 INVALID_ICAL_URL` con `details.reason`; unità `INSTANT` → `409 UNIT_IS_INSTANT` salvo conferma del passaggio a `REQUEST` (ADR-0013 punti 31–34) |
| PATCH/DELETE | `/external-calendars/{id}` | disattiva/rimuove |
| POST | `/external-calendars/{id}/sync-now` | max 1 ogni 2 min |
| GET | `/external-calendars/{id}/runs` | storico SyncRun |

### Prenotazioni
| Metodo | Percorso | Note |
|---|---|---|
| GET | `/reservations?status=&from=&to=&unit_id=` | |
| GET | `/reservations/{id}` | dettaglio, righe, pagamenti, rimborsi, storico, audit; `actions` (azioni ammesse nello stato attuale, dalla tabella delle transizioni) e, se `CONFIRMED`, `cancellation_refund` con rimborso proposto e massimo (ADR-0011) |
| POST | `/reservations` | manuale, confermata anche senza pagamento (stato economico `UNPAID`) · Idempotency-Key |
| POST | `/reservations/{id}/approve` | Idempotency-Key; `409 CONFLICT_OPEN` se ci sono conflitti sulle date |
| POST | `/reservations/{id}/reject` | Idempotency-Key, `reason` opzionale |
| POST | `/reservations/{id}/cancel` | Idempotency-Key; body `refund_cents` (default = proposto dalla policy, max = incassato online); rimborso > 0 → ri-autenticazione (08, `403 REAUTH_REQUIRED`, ADR-0012 punto 24). Risposta: prenotazione `CANCELLED` e `refund_status` (`PENDING`/`NONE`), mai "rimborsato" |
| POST | `/reservations/{id}/modify-preview` | anteprima della modifica: stesso body del `PATCH`, risponde `current`, `proposed` (righe e totale), `difference`, `version`; non salva nulla (ADR-0011 punto 28) |
| PATCH | `/reservations/{id}` | modifica date/ospiti/note · If-Match; `expected_total_cents` facoltativo dall'anteprima → `409 PRICE_CHANGED` se il prezzo è cambiato (ADR-0011 punto 28) |
| POST | `/reservations/{id}/offline-payments` | registra pagamento fuori piattaforma |
| POST | `/reservations/{id}/balance-link` | link di pagamento del saldo (nessuna occupazione nuova) · Idempotency-Key |
| POST | `/reservations/{id}/recovery-link` | solo da `CAPTURE_FAILED` (T15); body `deadline_hours` 1–24 · Idempotency-Key |
| POST | `/reservations/{id}/release-dates` | solo da `CAPTURE_FAILED` (T16) · Idempotency-Key |
| GET | `/refunds?status[]=FAILED&status[]=PENDING` | rimborsi da gestire, con prenotazione, tentativi e prossimo tentativo (ADR-0012) |
| POST | `/refunds/{id}/retry` | Idempotency-Key · ri-autenticazione (08, `403 REAUTH_REQUIRED`) |
| POST | `/refunds/{id}/mark-offline` | Idempotency-Key · ri-autenticazione (08); `note` obbligatoria (3–500 caratteri, dato personale: in `refunds.reason`, mai nell'audit); il rimborso diventa `SUCCEEDED` con metodo `OFFLINE` e parte l'email di completamento (ADR-0012) |
| GET | `/disputes` | contestazioni aperte (Stripe `charge.dispute.*`), con prenotazione e importo (ADR-0012) |

### Preventivi
| Metodo | Percorso |
|---|---|
| GET/POST | `/quotes` (POST con Idempotency-Key) |
| GET | `/quotes/{id}` |
| POST | `/quotes/{id}/send` (`channel` = `email` o `link`; restituisce `link`, `whatsapp_text`, `whatsapp_url`; `422 QUOTE_EMAIL_MISSING`, `410` se scaduto; ADR-0013 punti 36–37) |
| POST | `/quotes/{id}/revoke` |

### Conflitti
| Metodo | Percorso |
|---|---|
| GET | `/conflicts?status[]=OPEN` (ADR-0013 punto 20) |
| POST | `/conflicts/{id}/investigate` |
| POST | `/conflicts/{id}/resolve` (`resolution`, `notes`) |
| POST | `/conflicts/{id}/ignore` (`notes` obbligatorie) |
| POST | `/external-events/{id}/not-echo` (riclassifica un'eco sospetta come prenotazione vera; `409 ILLEGAL_TRANSITION` altrimenti; ADR-0013 punto 20) |

### Pagamenti e account
| Metodo | Percorso |
|---|---|
| GET | `/stripe/account` (stato onboarding: `NOT_CONNECTED`, `ONBOARDING_INCOMPLETE`, `IN_REVIEW`, `ENABLED`; `?refresh=1` rilegge da Stripe al rientro dall'onboarding, ADR-0012) |
| POST | `/stripe/onboarding-link` (ri-autenticazione, 08: collegamento o cambio dell'account Stripe) |
| GET | `/metrics?from=&to=` (fatturato diretto, commissioni evitate, beneficio stimato, con percentuale usata; check-in nel periodo, predefinito il mese corrente, massimo 366 giorni; ADR-0014 punti 7–10). `by_source`: prenotazioni dirette confermate dalla pagina ospite per provenienza, con numero e fatturato (`source: null` = non indicata; [ADR-0022](adr/0022-milestone-m10-prenota-dal-sito.md)) |
| GET | `/exports/reservations.csv?from=&to=` (separatore `;`, BOM UTF-8, protezione dalle formule; registrato in audit; ADR-0014 punto 11; ri-autenticazione, `403 REAUTH_REQUIRED`, ADR-0014 punto 25) |

### Privacy (vedi 09)
| Metodo | Percorso |
|---|---|
| GET | `/guests/{id}/export` (JSON scaricabile; versione stampabile nel pannello; ADR-0014 punto 13; ri-autenticazione, ADR-0014 punto 25) |
| POST | `/guests/{id}/erase` (anonimizzazione, se non soggetta a conservazione obbligatoria; ri-autenticazione; `409 GUEST_HAS_ACTIVE_RESERVATION`; ADR-0014 punti 14–16) |
| POST | `/tenant/export` (export completo per uscita cliente, asincrono: `202` con l'export `PENDING`; ri-autenticazione; `409 TENANT_CLOSED`; ADR-0018 punto 6) |
| GET | `/tenant/exports` (ultimi 20 export con stato, scadenza e `download_path` firmato) |
| GET | `/tenant/exports/{id}/download` (ZIP; link firmato valido fino alla scadenza, 30 giorni, più ri-autenticazione; `410 EXPORT_EXPIRED`; ADR-0018 punto 7) |
| POST | `/tenant/offboarding/start` (feed `FROZEN`, vendite chiuse; ri-autenticazione) |
| GET | `/tenant/offboarding` (stato dei feed, ultima lettura per OTA, conferme, export) |
| POST | `/tenant/offboarding/channels/{feedId}/confirm-removed` (ri-autenticazione; `409 TENANT_NOT_OFFBOARDING`) |

Con il tenant `OFFBOARDING` o `CLOSED` ogni richiesta del pannello che modifica dati risponde `409 TENANT_OFFBOARDING`, salvo cancellazione e rifiuto delle prenotazioni, rimborsi, anonimizzazione dell'ospite, export e conferme dei feed (ADR-0018 punto 5).

### Accessi di supporto (vedi 08, ADR-0018 punti 19–25)
| Metodo | Percorso |
|---|---|
| GET | `/support-access` (ultime 100 autorizzazioni: email dell'operatore, motivo, apertura, scadenza, revoca, prima e ultima lettura, `active`) |
| POST | `/support-access/{id}/revoke` (ri-autenticazione; `409 SUPPORT_ACCESS_NOT_ACTIVE`; ammessa anche con il tenant `OFFBOARDING`) |

Per un operatore di piattaforma con un'autorizzazione attiva ogni rotta del pannello è in sola lettura: i metodi diversi da `GET` e le rotte con ri-autenticazione rispondono `403 SUPPORT_READ_ONLY`; senza autorizzazione `403 SUPPORT_ACCESS_INACTIVE`. `GET /me` riporta `support` (`id`, `reason`, `expires_at`) e `role: null`.

---

## Rate limit

| Superficie | Limite |
|---|---|
| Pubblica lettura | 120 req/min per IP |
| Pubblica creazione prenotazione/accettazione preventivo | 10 req/10 min per IP e per email ospite |
| Login | 5 tentativi/15 min per account e per IP |
| Admin | 300 req/min per utente |
| ICS export | 60 req/ora per token |

## Versionamento

Modifiche compatibili (campi aggiunti) restano in `v1`. Rimozioni o cambi di significato richiedono `v2` e una ADR. La specifica OpenAPI (`openapi.yaml`) viene generata dal codice e verificata in CI contro questo documento.
