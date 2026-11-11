# Rapporto M11 — Attivazione clienti e pagina del gestore

Data: 10/11/2026 · Branch: `m11-clienti-pagina-gestore` (da `main`) · PR verso `main` **senza merge**, in attesa della verifica di Claude · **Nessun deploy sullo staging**

## Esito
**Completata con un'eccezione** (serie E2E completa non tutta verde per un difetto preesistente di 6.11, sotto). Fatte le attività 11.1–11.5, un commit per attività con `Closes #N` (issue #114–#118). Decisioni e confini sono in **ADR-0023 (Proposta)**. Nello stesso branch c'è anche il piano di M12 (restyling a card, ADR-0024 Proposta, 11 v1.9): il gestore l'ha approvato e si apre dopo la verifica di M11.

Da guardare in verifica:
- **Nuovo permesso `users.is_platform_admin`**, distinto da `is_platform_operator`: chi attiva i clienti non vede i loro dati. Lo stato dei clienti si legge da `app_platform_clients()` (`SECURITY DEFINER`, elenco chiuso di campi, nessun dato degli ospiti).
- **Staging senza DPA**: fuori dalla produzione una struttura si pubblica anche senza DPA, con un avviso (`warnings: ["DPA_NOT_SIGNED"]`). In produzione resta il `422`.
- **Link d'invito visibile fuori dalla produzione**: nello staging le email non partono, quindi l'amministratore copia il link dalla pagina del cliente. In produzione il link non si mostra mai.
- **Dati dello staging, non codice**: durante M11, su richiesta del gestore, è stato creato un secondo proprietario del tenant demo dello staging (script eseguito e poi cancellato; password solo nel file locale delle credenziali). Nessun deploy.

Criteri di uscita di M11 (11):

| Criterio | Esito |
|---|---|
| Test per ogni attività | Vedi "Test aggiunti"; E2E `p11-piattaforma.spec.ts` per il flusso completo |
| RLS e isolamento anche per la nuova area | 404 senza permesso su tutte le rotte `/admin/platform/*`; RLS forzata su `tenant_invitations` (catalogo in `tests/Feature/Architecture`); `TenantIsolationRouteSweepTest` copre le nuove rotte del gestore; nessun dato degli ospiti nelle risposte della piattaforma (`PlatformClientsTest`) |
| Testi solo da chiavi di traduzione | Pannello `it.json` (`platform.*`, `invitation.*`, `directBooking.tenant*`), ospite `it`/`en` (`tenant.*`); `tests/Feature/Frontend` verde |
| Zero violazioni axe sulle pagine nuove, telefono e computer | Vedi "Esecuzione" |
| Rapporto con screenshot | Sotto. Gli screenshot sono in `storage/e2e-screenshots`, non committata |
| Serie E2E completa con `--workers=1` | Vedi "Esecuzione" |
| CI verde; PR senza merge; nessun deploy | Vedi "Test" |

## Attività
| # | Stato | Issue | Commit | Note |
|---|---|---|---|---|
| — | Piano | — | `22ea5b1` | 11 versione 1.8 con la sezione M11; ADR-0023 Proposta. |
| 11.1 | Fatta | #114 | `09de954` | Area `/app/piattaforma` con layout proprio, permesso `is_platform_admin`, MFA verificata e `reauth` per ogni azione, comando `platform:admin {email} [--remove]`. |
| 11.2 | Fatta | #115 | `ae58504` | Pagina "Clienti" (stato invito, Stripe, pubblicazione, DPA) e "Nuovo cliente" con controllo dello slug. |
| 11.3 | Fatta | #116 | `3bf4d55` | Invito con link monouso di 72 ore (token nel frammento), password con `PasswordPolicy`, MFA al primo accesso; reinvio e annullamento. |
| 11.4 | Fatta | #117 | `b02650d` | DPA dalla pagina del cliente; avviso nello staging invece del blocco. |
| — | Piano M12 | — | `6990c57` | 11 versione 1.9 con la sezione M12; ADR-0024 Proposta; sorgente dei mockup in `docs/design/m12-restyling.html`. |
| 11.5 | Fatta | #118 | `673de5b` | Pagina del gestore `/p/{cliente}` e `/e/{cliente}`, "prezzo da", redirect con una sola struttura; destinazione "pagina del gestore" in Prenotazioni dirette. |
| — | Chiusura | — | commit finale | Seeder della seconda struttura demo, spec E2E p11, timeout del test m8 del pannello, tracciabilità, rapporto. **Correzione 11.2 trovata dall'E2E**: la richiesta di password del modulo "Nuovo cliente" era un `<form>` dentro il modulo; confermando, ripartiva l'invio del modulo esterno e la creazione del cliente non andava a buon fine. Ora sta fuori dal modulo. |

**11.5 — pagina del gestore**
- `GET /public/{tenantSlug}`: strutture pubblicate ordinate per nome, con località, copertina (prima foto della prima unità attiva) e "prezzo da". Il "prezzo da" è il minimo tra prezzo base e stagioni non finite delle unità attive; pulizie e supplementi esclusi. `404` se il cliente non esiste, è sospeso o in uscita, o non ha strutture pubblicate.
- `/p/{cliente}` e `/e/{cliente}` (stessa CSP di ADR-0022, senza sessione né cookie). Con una sola struttura pubblicata, `302` diretto alla struttura, conservando solo `lang` e `da` validi.
- In "Prenotazioni dirette" il selettore "Destinazione" offre anche "La pagina del gestore (tutte le strutture)" (`/app/prenotazioni-dirette/tutte`): stessi link, pulsante, calendario, QR e cartoncino.

## Test
- Suite PHP completa: **1077 test verdi** (8352 asserzioni), più i 2 nuovi di `DemoSeederTest` (14 verdi).
- `composer analyse` (Larastan 8), `composer lint`, `npm run typecheck`: verdi.
- Test aggiunti: `Feature/Platform/*` (area, clienti, inviti, DPA), `Feature/Public/TenantPageTest` (11 test), `Feature/DemoSeederTest` (seconda struttura), E2E `p11-piattaforma.spec.ts` (4 test).
- Risultato CI: vedi la PR.

### Esecuzione E2E
- `p11-piattaforma.spec.ts` (con m2, che configura la MFA): **5 su 5 verdi**, axe senza violazioni serie o critiche su tutte le pagine nuove, computer e telefono.
- Serie completa con `--workers=1`: **non ancora tutta verde**. Il test m6 "cambio password" (6.11) fallisce per la corsa preesistente descritta sotto. Quando fallisce, Playwright riavvia il worker e gli spec successivi (m8 pannello, m9, p10, p11, pre-pilota) vengono saltati, perché il segreto MFA di m2 vive in `process.env`. In due esecuzioni precedenti, in cui m6 era passato, m9 e p10 erano verdi.
- La verifica decide se chiudere M11 con questa eccezione, o se correggere prima la corsa di 6.11 (issue a parte).

### Screenshot
| Pagina | File |
|---|---|
| Clienti, computer | `m11-clienti.png` |
| Scheda del cliente con link d'invito e DPA registrato | `m11-scheda-cliente.png` |
| Pagina dell'invito ("Scegli la tua password") | `m11-invito.png` |
| Primo accesso del gestore invitato: configurazione MFA | `m11-primo-accesso-mfa.png` |
| Clienti e scheda, telefono (390 px) | `m11-clienti-telefono.png`, `m11-scheda-cliente-telefono.png` |
| Pagina del gestore con due strutture, computer e telefono | `m11-pagina-gestore.png`, `m11-pagina-gestore-telefono.png` |
| Prenotazioni dirette, destinazione "pagina del gestore" | `m11-prenotazioni-dirette-gestore.png` |

## Scostamenti dalla specifica
- Nessuno oltre a quanto deciso in ADR-0023 (Proposta).

## Scelte minori prese
- **Seconda struttura demo in un seeder separato** (`DemoSecondPropertySeeder`, "Casa Demo Stintino", una unità, pubblicata con i pagamenti simulati). Gli E2E precedenti contano unità, calendari e feed della demo con una struttura sola, quindi la lancia solo lo spec p11 (e chi prepara una demo di M11), dopo DemoSeeder. Nella serie E2E le strutture pubblicate sono tre, perché lo spec m2 ne pubblica una dal pannello: p11 legge il numero dall'API invece di fissarlo.
- **Timeout di 240 s per il test m8 "pannello: accessibilità pagina per pagina"**: 16 pagine con axe ciascuna superavano i 120 s generali a macchina carica. Quando quel test falliva, Playwright riavviava il worker e si perdeva il segreto MFA che m2 tiene in `process.env`: per questo gli spec successivi venivano saltati. Anche p11 ora ha la guardia di skip come gli altri spec.
- `PlatformClients::find` marcata `@phpstan-impure` (la legge di nuovo `PlatformDpaController` dopo la scrittura).
- Le rotte con il solo parametro `{format}` sono escluse dalla scansione di `TenantIsolationRouteSweepTest`, perché non hanno ID da scambiare tra tenant.

## Problemi aperti e rischi per la milestone successiva
- **Instabilità degli E2E a macchina carica, preesistente** (nessun file toccato da M11): nelle esecuzioni di chiusura è fallito ogni volta un test diverso. I casi sono: m8 "pannello" oltre i 120 s (corretto con un timeout dedicato), m9 9.2 con "Oggi" ancora in caricamento dopo 10 s, m6 "cambio password" (sotto). Il server E2E è `php -S`, che serve una richiesta alla volta.
- **Corsa dopo il cambio password (6.11, preesistente, confermata dalla traccia di Playwright)**: `PasswordController::change` rigenera l'ID di sessione e prende atto della revoca solo nella sessione nuova.
  - Una richiesta del pannello partita prima con il vecchio cookie ed elaborata dopo trova la vecchia sessione: iniziata prima della revoca e senza presa d'atto.
  - `EnsurePanelSessionIsFresh` la chiude con `invalidate()` e risponde 401 con un cookie di sessione nuovo, non autenticato, che nel browser sostituisce quello appena rigenerato. Il gestore torna all'accesso.
  - È sicuro, ma contraddice "la sessione corrente resta". In uso reale la finestra è minima: le richieste del menu finiscono molto prima dell'invio del modulo. Nella serie E2E, con `php -S` che serve una richiesta alla volta, è successo in 3 esecuzioni su 5, perché il menu lancia a catena le richieste dei calendari di ogni unità mentre il modulo parte.
  - Ho provato ad aggirarla nello spec (attesa della rete quieta) senza successo, e ho tolto il tentativo: lo spec m6 è invariato. La correzione va nel codice di autenticazione e si decide in un'issue a parte. Un'idea da valutare: nel ramo della revoca chiudere la vecchia sessione senza emettere un cookie nuovo.
- Le ADR-0023 e ADR-0024 sono "Proposta" finché la verifica non le accetta.
- M12 tocca solo il pannello e nessun backend. I selettori E2E basati su testid restano; quelli basati su testi e ruoli del menu andranno aggiornati con la nuova navigazione (barra in basso sotto i 1024 px).

## Ore impiegate (stima) rispetto al previsto
- Circa 2 giornate, in linea con il previsto.

## Decisioni dopo la verifica (10/11/2026)
- M11 approvata con l'eccezione accettata (difetto preesistente di 6.11). ADR-0023 **Accettata**; 01, 02, 07, 08 e 09 aggiornati.
- La corsa della sessione dopo il cambio password e la robustezza della serie E2E (segreto MFA non solo in `process.env`) si correggono nel branch `fix-sessione-cambio-password`.
- M12 non si apre ancora (ADR-0024 resta Proposta).
