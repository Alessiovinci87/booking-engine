# ADR-0026 — Dispositivo ricordato: niente codice MFA per 30 giorni nel pannello del gestore

- **Stato**: Accettata (verifica della PR #133, 2026-11-11, verificata da Claude per Alessio)
- **Data**: 2026-11-11
- **Autori**: Claude Code, su decisione di Alessio (11/11/2026: 30 giorni, amministratori della piattaforma esclusi)
- **Documenti di specifica toccati**: 08 ("Autenticazione e accesso"), 07 (rotte `/admin/auth`), 10 (matrice)

## Contesto

08 chiede la MFA verificata in ogni sessione del pannello. La sessione dura al massimo 12 ore (2 di inattività), quindi il gestore scrive il codice dell'app di autenticazione quasi a ogni apertura del pannello. Alessio lo ha segnalato come la cosa più fastidiosa dell'uso quotidiano e ha chiesto di poterlo evitare per un periodo, scegliendo 30 giorni.

Restano fermi gli elementi che proteggono le azioni con effetti sui soldi e sui dati: password a ogni accesso, ri-autenticazione di 15 minuti per rimborsi, Stripe, export, cambio email e anonimizzazione (08), revoca delle sessioni al cambio o reimpostazione della password e all'azzeramento della MFA.

## Decisione

Dopo un codice valido, il gestore può spuntare **"Non chiedere il codice su questo dispositivo per 30 giorni"**. Per 30 giorni dalla spunta, su quel browser, il login con email e password verifica anche la MFA della sessione. La password resta sempre obbligatoria.

1. **Token del dispositivo**: 32 byte casuali in un cookie `HttpOnly`, `SameSite=Strict`, `Secure` come il cookie di sessione, con percorso `/api/v1/admin/auth` (lo ricevono solo le rotte di accesso). Nel database c'è solo l'hash SHA-256 (`trusted_devices.token_hash`), legato all'utente. Scadenza fissa di 30 giorni dalla creazione, non prorogata dall'uso. Durata da `security.mfa.trusted_device_days`.
2. **Quando vale**: utente con MFA attiva; dispositivo dello stesso utente, non scaduto e creato **dopo** `users.sessions_revoked_at`. Così ogni revoca già prevista (cambio e reimpostazione della password, accettazione di un invito, `user:reset-mfa`) invalida anche i dispositivi ricordati, senza un elenco di punti da aggiornare. Dopo il cambio password anche il dispositivo da cui è stato fatto torna a chiedere il codice.
3. **Esclusi**: amministratori della piattaforma (`is_platform_admin`) e operatori di supporto (`is_platform_operator`) scrivono sempre il codice. La spunta non è offerta, il cookie è ignorato al login e una sessione verificata col dispositivo non vale come MFA per loro (se il permesso arriva a sessione aperta, `EnsureMfaVerified` torna a chiedere il codice).
4. **Gestione dall'Account**: elenco dei dispositivi ricordati (browser e sistema ricavati dallo User-Agent, data di creazione, ultimo uso, scadenza, "questo dispositivo") con "Revoca" e "Revoca tutti". Revocare non chiede la password: toglie accesso, non lo dà.
5. **Audit** con soli ID: `auth.trusted_device.created`, `auth.trusted_device.revoked` (con `all`), e `auth.mfa.verified` con `method: trusted_device` al login che lo usa.
6. **Durata dei dati**: un dispositivo revocato si cancella subito; quelli scaduti o invalidati da una revoca si cancellano ogni notte (`auth:prune-trusted-devices`). È la vita di una credenziale, come le sessioni, non una conservazione di dati: nessuna categoria nuova in `RetentionPolicy`. Le righe seguono l'utente (`ON DELETE CASCADE`).

API (07):
- `POST /admin/auth/login` risponde anche `mfa_verified` (true se il dispositivo è stato riconosciuto).
- `GET /admin/auth/session` risponde anche `trusted_device_available` e `trusted_device_days`.
- `POST /admin/auth/mfa/verify` accetta `remember_device` (booleano, facoltativo; ignorato per gli esclusi).
- `GET /admin/auth/devices`, `POST /admin/auth/devices/{device}/revoke`, `POST /admin/auth/devices/revoke-all` (sessione con MFA verificata).

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| Allungare la sessione (es. 30 giorni) | Una sessione rubata varrebbe 30 giorni senza password; il dispositivo ricordato chiede comunque la password a ogni accesso |
| 7 giorni | Proposti da Alessio come variante prudente; scelti 30 perché password, ri-autenticazione sulle azioni sensibili e revoca restano |
| Valere anche per l'area della piattaforma | L'area vede tutti i clienti: lì il codice resta obbligatorio (decisione di Alessio) |
| Durata scorrevole (rinnovo a ogni uso) | Un dispositivo usato spesso non chiederebbe mai il codice |
| Revocare i dispositivi in ogni punto che chiude le sessioni | Fragile: il confronto con `sessions_revoked_at` copre anche le revoche future |

## Conseguenze

- Il gestore scrive il codice al massimo una volta ogni 30 giorni per browser; password sempre.
- Chi ottiene password **e** browser del gestore entra senza codice fino alla revoca o alla scadenza; resta la ri-autenticazione per le azioni sensibili, che però chiede solo la password. Il gestore può revocare dall'Account; il cambio password revoca tutto.
- Migration: tabella globale `trusted_devices` senza `tenant_id` (come `user_recovery_codes`), quindi senza RLS.

## Impatto sui test

- Test da aggiungere: Feature `TrustedDeviceTest` (creazione con la spunta, login senza codice, scadenza, altro utente, cookie sconosciuto, esclusione di amministratori e operatori anche a sessione aperta, revoca da cambio password e da `user:reset-mfa`, elenco e revoche, pulizia notturna, audit senza dati personali); schema (tabella globale); E2E della spunta e della revoca dall'Account.
- Test da modificare: nessuno.
- Invarianti toccati (I1–I22): nessuno.

## Aggiornamento della specifica

- [x] 08 "Autenticazione e accesso" e 07 rotte `/admin/auth` aggiornati con riferimento a questa ADR
- [x] Versione di 07 e 08 incrementata
