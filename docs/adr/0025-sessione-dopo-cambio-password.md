# ADR-0025 — Sessione corrente dopo il cambio password: niente cookie dalle risposte alle sessioni chiuse

- **Stato**: Accettata (verifica della PR #120, 2026-11-10)
- **Data**: 2026-11-10
- **Autori**: Claude Code, su indicazione di Alessio (verifica di M11)
- **Documenti di specifica toccati**: 08 ("Autenticazione e accesso"); ADR-0016 (cambio password: la sessione corrente resta)

## Contesto

ADR-0016 e 6.11 stabiliscono che, dopo il cambio password, la sessione che lo ha fatto resti aperta e le altre si chiudano. Nella chiusura di M11 la serie E2E ha mostrato una corsa che viola questa regola (rapporto M11, "Problemi aperti"; traccia di Playwright):

1. `POST /admin/auth/password` rigenera l'ID di sessione e manda al browser il cookie della sessione nuova.
2. Una richiesta del pannello partita prima, con il vecchio cookie, arriva al server dopo il cambio. Nel pannello succede spesso: il menu chiede i calendari di ogni unità, a catena.
3. La vecchia sessione ha l'hash della password di prima. `AuthenticateSession` di Sanctum la chiude e risponde 401. Lo stesso fa `EnsurePanelSessionIsFresh` per una sessione revocata.
4. Come ogni risposta, anche quel 401 porta un cookie di sessione (una sessione nuova, vuota) e un `XSRF-TOKEN`. Nel browser sostituiscono i cookie della sessione buona, e il gestore torna alla pagina di accesso.

Il problema è nei cookie della risposta, non nella chiusura della vecchia sessione: quella è giusta.

## Decisione

Quando una richiesta arriva con una sessione chiusa per **revoca** (hash della password cambiato, oppure `sessions_revoked_at` successivo all'inizio della sessione e non preso in carico), la sessione si chiude sul server come oggi e la risposta resta `401 UNAUTHENTICATED`, ma **non emette né il cookie di sessione né `XSRF-TOKEN`**. Il browser tiene i cookie che ha: quelli della sessione nuova se il cambio è avvenuto nello stesso browser, quelli della sessione chiusa (ormai vuota) negli altri.

- Il segno è nella sessione: `PanelSession::withoutCookies()`, letto da `cookiesSuppressed()`.
- Lo impostano `App\Http\Middleware\AuthenticateSession` (sottoclasse di quella di Sanctum, solo quando chiude per hash cambiato) ed `EnsurePanelSessionIsFresh` (solo nel ramo della revoca, non per la scadenza).
- Lo leggono:
  - `App\Http\Middleware\StartSession`, sottoclasse di quella del framework: non aggiunge il cookie e svuota la sessione orfana. È registrata al posto di quella del framework in `AppServiceProvider`, perché Sanctum la richiama per nome di classe.
  - `App\Http\Middleware\ValidateCsrfToken`, sottoclasse di quella del framework: non aggiunge `XSRF-TOKEN`.
- `config/sanctum.php` punta alle due sottoclassi (`authenticate_session`, `validate_csrf_token`).
- Le sessioni scadute (2 ore di inattività, 12 ore assolute) continuano a ricevere il cookie di una sessione nuova, come oggi.

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| Non rigenerare l'ID di sessione al cambio password | Toglie una protezione (fissazione della sessione). Inoltre la richiesta in ritardo salverebbe comunque la sessione letta prima del cambio, cancellando la presa d'atto della revoca |
| Tenere valida per qualche secondo anche la vecchia sessione | Lascerebbe aperta una sessione che la revoca deve chiudere |
| Gestire il 401 nel pannello (ignorare i 401 delle richieste partite prima del cambio) | Il cookie sbagliato lo scrive il browser all'arrivo della risposta, prima che il codice del pannello possa intervenire |
| Aggirare la corsa negli E2E (attesa della rete quieta) | Provato nella chiusura di M11 senza risultato: le richieste partono a catena mentre il modulo si invia. In ogni caso nasconderebbe un difetto reale |

## Conseguenze

- Comportamento: le risposte 401 per sessione revocata non hanno `Set-Cookie`. Le altre risposte non cambiano.
- Nessuna migration né cambiamento ai dati.
- Tre sottoclassi di middleware del framework, ciascuna con un solo metodo sovrascritto. Rischio: un aggiornamento di Laravel o Sanctum che cambi quei metodi; lo coprono i test sotto.

## Impatto sui test

- Test da aggiungere: `Feature/Auth/PasswordChangeRaceTest`. Usa cookie veri e una sessione nuova per richiesta, come il browser, e verifica che:
  - la richiesta in ritardo con il vecchio cookie riceva 401 senza cookie;
  - la sessione corrente resti aperta e la vecchia sia chiusa;
  - l'altra sessione dello stesso utente sia revocata;
  - una sessione scaduta riceva ancora il cookie.
- Test da modificare: nessuno. E2E `m6-password.spec.ts` invariato: ora passa senza aggiramenti.
- Invarianti toccati: nessuno.

## Aggiornamento della specifica

- [x] 08 "Autenticazione e accesso": riga sulle risposte senza cookie alle sessioni revocate (08 versione 1.9)
- [x] Versione della specifica incrementata
