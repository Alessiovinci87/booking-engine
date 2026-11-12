# ADR-0028 — Cambio password: segno sotto il vecchio ID di sessione per tutte le richieste in ritardo

- **Stato**: Accettata (verifica della PR #138, 2026-11-12: verificata da Claude per Alessio)
- **Data**: 2026-11-12
- **Autori**: Claude Code, su richiesta di Alessio (12/11/2026: m6-password fallisce di nuovo dopo la #120)
- **Documenti di specifica toccati**: 08 ("Autenticazione e accesso", riga sulle sessioni revocate); completa ADR-0025

## Contesto

ADR-0025 (#120) stabilisce che una richiesta partita prima del cambio password, e arrivata dopo con il vecchio cookie, riceva `401` **senza** cookie, così il browser tiene la sessione rigenerata. Il 12/11/2026 l'E2E `m6-password` è fallito di nuovo **su main**, in un giro su tre (traccia di Playwright, giro 2):

1. `POST /admin/auth/password` → `204`, cookie della sessione nuova.
2. Tre richieste `GET /units/{id}/external-calendars`, partite durante il cambio con il vecchio cookie, arrivano dopo. Le manda il menu ("Da fare", `panelAlerts.ts`), una per unità, a catena.
3. La **prima** riceve `401` senza cookie, come previsto da ADR-0025. Però chiude la vecchia sessione con `invalidate()`, che la cancella dal deposito delle sessioni.
4. La **seconda** e la **terza** portano lo stesso vecchio ID, che ora non esiste più: trovano una sessione vuota, cioè una sessione qualsiasi senza accesso, non una sessione revocata. Rispondono `401` **con** un cookie di sessione nuovo e `XSRF-TOKEN`, che nel browser sostituiscono la sessione rigenerata. Le richieste seguenti ricevono `401` e il gestore torna alla pagina di accesso.

`PasswordChangeRaceTest` verificava una sola richiesta in ritardo. Il difetto è nell'implementazione della #120, non nella regola di ADR-0025. Non dipende dal dispositivo ricordato (#133): nella traccia le sessioni dell'E2E sono aperte con il codice e `GET /auth/devices` è finita prima del cambio.

## Decisione

Al cambio password, dopo la rigenerazione, sotto il **vecchio ID** della sessione che ha fatto il cambio resta solo un **segno** (`panel.superseded_at`), senza utente, MFA né altri dati (`PanelSession::supersede`). Per `security.session.superseded_grace_seconds` (120 secondi) ogni richiesta con quel cookie risponde `401` (o `419` per una POST) senza cookie di sessione né `XSRF-TOKEN`, e il segno non si cancella:

- `PanelSession::cookiesSuppressed()` vale anche per il segno ancora nella finestra;
- `App\Http\Middleware\StartSession` non svuota il segno (lo svuotamento resta per la sessione orfana di una revoca);
- `EnsurePanelSessionIsFresh` risponde `401` senza chiudere il segno (di solito risponde prima `auth:sanctum`, perché il segno non ha utente).

Passata la finestra, il vecchio cookie riceve di nuovo una sessione nuova come una sessione scaduta, così un browser rimasto con quel cookie può accedere di nuovo. Le altre sessioni dello stesso utente (altri browser) si chiudono come prima.

### Decisione accessoria: limite di connessione del controllo delle password compromesse

Nello stesso giro di E2E (giro 1 su main) la reimpostazione della password è rimasta ferma circa 12 secondi: Have I Been Pwned non era raggiungibile e il client HTTP ha atteso i suoi 10 secondi predefiniti di connessione prima di accettare la password (fail-open, ADR-0009). `PwnedPasswordsVerifier` ora limita la **connessione a 4 secondi**; il limite dell'intera chiamata resta 30 secondi. Il comportamento concordato non cambia: se il servizio non risponde, la password è accettata con l'avviso nel log.

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| Non chiudere la vecchia sessione alla prima richiesta in ritardo | La vecchia sessione conserverebbe utente e MFA finché qualcuno non la usa: deve chiudersi subito. Con il segno non contiene più l'accesso già dal cambio, che è più sicuro di prima. |
| Segno senza scadenza | Un browser con il vecchio cookie (per esempio una risposta letta prima del cambio e arrivata dopo, con più processi PHP) resterebbe senza cookie nuovi e non potrebbe più accedere fino alla scadenza della sessione. |
| Segno su ogni sessione revocata, anche degli altri browser | Gli altri browser hanno solo il vecchio cookie: senza cookie nuovi il login fallirebbe con `419`. |
| Attesa della rete quieta negli E2E | Già scartata in ADR-0025: nasconderebbe un difetto reale. |

## Conseguenze

- Comportamento: tutte le richieste in ritardo della sessione che ha cambiato la password rispondono senza cookie, non solo la prima. Nessun cambiamento per le altre sessioni, per le sessioni scadute e per la reimpostazione da link.
- Dati: nessuna migration. Il segno è una voce del deposito delle sessioni (Redis) con la durata di una sessione.
- Rischio eliminato: la vecchia sessione non contiene più l'accesso dopo il cambio (prima lo conservava fino alla prima richiesta).
- Rischio che resta (anche prima di questa ADR): con più processi PHP, una richiesta che ha letto la vecchia sessione **prima** del cambio e risponde **dopo** riscrive il vecchio cookie nel browser. Il gestore torna alla pagina di accesso e può accedere di nuovo. Non succede con `php -S`, che serve una richiesta alla volta.

## Impatto sui test

- Test da aggiungere in `Feature/Auth/PasswordChangeRaceTest`:
  - tre GET e una POST in ritardo con il vecchio cookie, nessuna emette cookie, la sessione nuova resta (riproduce il fallimento di m6-password);
  - sotto il vecchio ID resta solo il segno, senza utente né MFA;
  - passata la finestra, il vecchio cookie riceve di nuovo una sessione nuova.
- Test da aggiungere in `Feature/Auth/PwnedPasswordsVerifierTest`: limite di connessione tra 3 e 5 secondi; connessione scaduta → password accettata con avviso.
- Test da modificare: nessuno. `TrustedDeviceTest` ed E2E `m6-password.spec.ts` invariati.
- Invarianti toccati (I1–I22): nessuno.

## Aggiornamento della specifica

- [x] 08 "Autenticazione e accesso": riga sulle sessioni revocate (08 versione 1.12)
- [x] Versione della specifica incrementata
- [x] `docs/10-TRACEABILITY.md`: riga di ADR-0025
