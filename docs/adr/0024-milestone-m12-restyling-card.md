# ADR-0024 — Milestone M12 "Restyling a card"

- **Stato**: Accettata (verifica di M12, 2026-11-11, verificata da Claude per Alessio)
- **Data**: 2026-11-10
- **Autori**: Claude Code (stesura) su richiesta di Alessio, da verificare con Claude (chat) per Alessio
- **Documenti di specifica toccati**: 11-MILESTONES (nuova sezione M12, versione 1.9; area della piattaforma, versione 1.10), 10-TRACEABILITY (a fine milestone); per 12.8–12.9 anche 02 (`users.last_login_at`, `PlatformAdminInvitation`), 07 (`/admin/platform/admins`, `/admin/platform/summary`), 08 (amministratori della piattaforma); modifica l'impostazione del menu decisa in [ADR-0019](0019-milestone-m9-nuovo-pannello.md) (attività 9.1)

## Contesto

- Dopo M9 il pannello ha un menu laterale con voci raggruppate (Operativo, Impostazioni, Report) e, sotto i 1024 px, un menu che si apre con un pulsante. Le pagine usano soprattutto elenchi e tabelle.
- Il 10/11/2026 Alessio ha chiesto un restyling "più card, app, semplice e intuitiva". Sono stati preparati dei mockup di sei schermate, ognuna su computer e su telefono: Oggi, Calendario, Prenotazioni, Dettaglio prenotazione, Strutture, Altro. Dal mockup è stata ricavata la presentazione `restyling-pannello-presentazione.pdf`, e il sorgente HTML è in `docs/design/m12-restyling.html`.
- Lo stesso giorno Alessio ha approvato il restyling: "confermo il nuovo restyling.. procedi".
- All'apertura di M12 (10/11/2026) Alessio ha aggiunto l'area della piattaforma: pagina degli amministratori, riepilogo con totali e avvisi, stesso stile a card (attività 12.8–12.10). Oggi un amministratore si aggiunge solo con il comando `platform:admin` e l'area si apre direttamente sull'elenco dei clienti.

## Decisione

Si aggiunge la milestone **M12 "Restyling a card"**, da sviluppare dopo la verifica di M11 sul branch `m12-restyling-card`. La milestone porta nel pannello del gestore l'impostazione dei mockup approvati.

**Perimetro di 12.1–12.7: solo il pannello del gestore e solo la presentazione** (come in M9). Le attività 12.8–12.10 riguardano l'area della piattaforma e possono toccare il backend, con migration e test (sotto).
- Il backend non cambia: API, codici di errore, stati e dati restano quelli di 01–09. Ogni schermata mostra solo dati che le API esistenti già restituiscono.
- Le azioni nelle card (per esempio "Approva" e "Rifiuta" in "Oggi") chiamano gli stessi endpoint di oggi, con le stesse conferme, la stessa ri-autenticazione e le stesse chiavi di idempotenza.
- Restano esclusi la pagina dell'ospite, la vista incorporabile e la pagina del preventivo. L'area della piattaforma è in 12.8–12.10.
- Non si aggiungono librerie: icone SVG inline, componenti di `resources/js/shared/ui.tsx` (ADR-0017), Tailwind come in ADR-0006.
- **Carattere**: resta lo stack di sistema (`--font-sans`). I mockup usano Inter da Google Fonts, ma una richiesta a Google violerebbe la CSP (`font-src 'self'`) e trasmetterebbe l'indirizzo IP del gestore a terzi (09). Una copia locale di Inter si potrà valutare in futuro, con una sua ADR.

Le attività sono le seguenti.
- **12.1 Elementi di base**: token di colore e superficie aggiornati in `theme.css` (sfondo `#f4f6f8`, card bianche con raggio di 16 px e ombra leggera). In `shared/ui.tsx` si aggiungono i componenti Card, card numerica, card di elenco, filtro a pillola e riquadro della data. Gli stati usano sempre colore e parola insieme.
- **12.2 Navigazione**:
  - su computer, menu laterale con cinque voci (Oggi, Calendario, Prenotazioni, Strutture, Altro), con i contatori di oggi;
  - sotto i 1024 px, barra in basso con quattro voci (Oggi, Calendario, Prenotazioni, Altro), che sostituisce il menu a scomparsa;
  - nuova pagina `/app/altro`, con un riquadro per ogni sezione secondaria (Pagamenti, Preventivi, Calendari esterni, Prenotazioni dirette, Statistiche, Conflitti, Dati degli ospiti, Accesso di supporto, Account, e su telefono anche Strutture), ciascuno con lo stato ricavato dalle API esistenti.
  - Gli indirizzi delle pagine non cambiano.
- **12.3 Oggi**: card numeriche (arrivi, partenze, da fare, occupazione) e card "Da fare" con l'azione nella card. Poi gli arrivi e le partenze, e l'occupazione dei prossimi 14 giorni per struttura.
- **12.4 Calendario**: su computer, griglia di 14 giorni con tutte le unità e le prenotazioni come barre colorate per canale e stato; su telefono, mese di una sola unità con l'elenco delle prenotazioni del mese.
- **12.5 Prenotazioni e dettaglio**:
  - l'elenco diventa una serie di card, con filtri a pillola e ricerca;
  - il dettaglio è fatto di card per soggiorno, importi (righe di prezzo, acconto, saldo, pagato), ospite (con le note) e azioni. Su telefono le azioni principali stanno fisse in basso.
  - La cronologia mostra solo le date già disponibili (creazione, scadenze). Una cronologia completa richiederebbe un endpoint nuovo ed è esclusa.
- **12.6 Strutture**: una card per struttura con foto, stato (Pubblicata o Bozza), numero di unità e azioni ("Gestisci", "Link e QR"). Per le bozze, le voci mancanti si mostrano come oggi, dopo il tentativo di pubblicazione (`details.missing`). Un riepilogo di avanzamento senza quel tentativo richiederebbe un campo nuovo nelle API ed è escluso.
- **12.7 Pagine restanti**: Preventivi, Pagamenti, Calendari esterni, Prenotazioni dirette, Statistiche, Conflitti, Dati degli ospiti, Accesso di supporto, Account e le pagine di struttura e unità passano alle card, con l'intestazione comune di M9.
- **12.8 Amministratori della piattaforma** (pagina `/app/piattaforma/amministratori`):
  - **Elenco**: email, MFA attiva, ultimo accesso (`users.last_login_at`, nuovo, aggiornato al completamento del login con la MFA), stato (attivo, invitato, invito scaduto, password scelta senza MFA). Le email sono quelle degli amministratori, non dei clienti.
  - **"Nuovo amministratore"** (ri-autenticazione e chiave di idempotenza, come "Nuovo cliente"): crea un utente con password inutilizzabile e il permesso, senza membership, e un invito come in 11.3:
    - token di 32 byte, nel database solo l'hash SHA-256 più la copia cifrata per l'email, validità 72 ore (vincolo), un invito nuovo annulla quello aperto;
    - accettazione dalla stessa pagina `/app/invito` e dallo stesso endpoint, con PasswordPolicy e un unico esito per token non validi; dopo, login e configurazione obbligatoria della MFA (l'area richiede la MFA);
    - link copiabile solo con `platform.invitation_link_visible`, mai in produzione.
    - Gli inviti stanno nella tabella globale `platform_admin_invitations` (senza `tenant_id`, come `user_password_resets`): un amministratore non appartiene a nessun tenant.
    - L'email non passa dall'outbox, che è per tenant (02): un job in coda con i soli ID, accodato dopo il commit, legge il token cifrato e non invia niente se l'invito non è più aperto. È la stessa garanzia "nessun dato nel payload" dell'outbox; il job ripete l'invio con la chiave di idempotenza del mailer.
    - Un'email già registrata dà `409 USER_EMAIL_TAKEN`: un gestore esistente diventa amministratore solo con `platform:admin` (un invito gli farebbe cambiare la password). Fa eccezione un invito di amministratore mai accettato e poi revocato: si può invitare di nuovo. Gli inviti aperti o scaduti si reinviano dalla riga dell'elenco.
  - **Revoca** del permesso con conferma della password (ri-autenticazione): annulla l'invito aperto. Vietato togliere il proprio permesso (`409 CANNOT_REMOVE_SELF`) e togliere l'ultimo amministratore attivo con MFA (`409 LAST_PLATFORM_ADMIN`), con le righe degli amministratori bloccate nella transazione perché due revoche contemporanee non lascino l'area senza amministratori.
  - Il permesso non crea membership: l'amministratore non è proprietario di nessun cliente e le rotte del pannello del tenant rispondono 404, come oggi.
  - **Audit** con soli ID, senza email: `platform.admin_invited`, `platform.admin_invitation_resent`, `platform.admin_invitation_link_copied`, `platform.admin_invitation_accepted`, `platform.admin_removed` (autore: l'amministratore; per il comando resta `system`).
  - Il comando `platform:admin` resta invariato, per le emergenze (anche per togliere l'ultimo amministratore).
- **12.9 Riepilogo della piattaforma** (pagina iniziale `/app/piattaforma`, endpoint `GET /admin/platform/summary`):
  - clienti per stato: *invitato* (cliente attivo con il gestore senza MFA), *attivo* (gestore con MFA), *sospeso*, *in uscita*; strutture pubblicate; dagli stessi dati di `app_platform_clients`;
  - prenotazioni dirette (`DIRECT_WEB`, confermate) del mese corrente e del precedente, mesi di calendario di Europe/Rome sulla data di conferma: numero e valore totale in centesimi, solo il totale della piattaforma;
  - avvisi per cliente: Stripe non collegato, DPA mancante, invito in scadenza (aperto con meno di 24 ore o scaduto), calendari non sincronizzati (`DEGRADED` o `UNHEALTHY`), conflitti aperti (`OPEN` o `INVESTIGATING`): solo booleani e conteggi, con nome e slug del cliente.
  - I conteggi vengono dalla funzione `app_platform_activity(...)`, `SECURITY DEFINER` di app_migrator come `app_platform_clients`, con un elenco chiuso di colonne tutte numeriche (ID del tenant e conteggi o somme). Nessuna singola prenotazione, nessun dato degli ospiti. Test sul catalogo delle colonne restituite e test che la risposta non contenga email, nomi o ID di ospiti e prenotazioni.
- **12.10 Area della piattaforma a card**: Riepilogo, Clienti, scheda del cliente e Amministratori con i componenti di 12.1, su computer e telefono; menu dell'area con le tre voci (Riepilogo, Clienti, Amministratori).

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| Iniziare subito, interrompendo M11 prima di 11.5 | Il piano è vincolante: una milestone alla volta (11-MILESTONES, CLAUDE.md regola 3). Si può fare solo se Alessio decide esplicitamente di sospendere M11 |
| Inter da Google Fonts, come nei mockup | Richiesta esterna bloccata dalla CSP e trasferimento dell'IP del gestore a Google (09) |
| Libreria di componenti (shadcn, Headless UI, ecc.) | Nuova dipendenza per componenti semplici; ADR-0017 la esclude |
| Endpoint nuovi (cronologia, avanzamento della pubblicazione) | Cambierebbero il contratto (07); da proporre a parte se il restyling ne mostra il bisogno |
| Inviti degli amministratori in `tenant_invitations` e email dall'outbox | Entrambi sono per tenant (RLS, FK composita verso il membro): servirebbe un tenant finto o una membership, cioè proprio quello che 12.8 esclude |
| Invito anche per un utente già registrato (per esempio un gestore) | Accettandolo cambierebbe la password di un account esistente; per questi casi c'è `platform:admin` |
| Riepilogo calcolato in PHP aprendo il contesto di ogni tenant | L'area leggerebbe le tabelle dei tenant con i modelli del dominio, contro ADR-0023 punto 2 e il test Arch dell'area |
| Restyling anche della pagina dell'ospite | Non richiesto e già rifatta in M8 e M10; da decidere a parte |

## Conseguenze

- 12.1–12.7: nessuna migration e nessuna modifica alle API.
- 12.8–12.9: migration con `users.last_login_at`, la tabella `platform_admin_invitations` e la funzione `app_platform_activity` (con le policy `definer_lookup` su `external_calendars` e `inventory_conflicts`); endpoint nuovi in 07; codici di errore nuovi `CANNOT_REMOVE_SELF`, `LAST_PLATFORM_ADMIN`.
- Il menu raggruppato di ADR-0019 (9.1) viene sostituito: cinque voci più "Altro" su computer, barra in basso su telefono.
- Sotto i 1024 px la barra in basso occupa spazio fisso: le pagine aggiungono un margine inferiore e le azioni fisse in basso stanno sopra la barra.
- Gli E2E si aggiornano solo nei selettori e nei percorsi, mai nel comportamento verificato.
- Rischio: il passaggio di molte pagine alle card può introdurre regressioni di accessibilità. Si mitiga con axe su ogni pagina toccata.

## Impatto sui test

- Test da aggiungere: E2E della navigazione (menu laterale, barra in basso a 390 px, pagina "Altro"), delle azioni nelle card di "Oggi", dei filtri delle prenotazioni e del calendario su telefono; axe su ogni pagina toccata, su telefono e computer (zero violazioni serie o critiche).
- Test da modificare: E2E esistenti solo nei selettori e nei percorsi.
- 12.8–12.10: test Feature degli amministratori (invito, accettazione, reinvio, revoca, divieti, isolamento, audit senza email), del riepilogo (aggregati, nessun dato personale nella risposta, catalogo delle colonne della funzione), Arch dell'area della piattaforma esteso; E2E dell'area (gestore senza accesso, amministratore senza dati dei clienti, ultimo amministratore) con axe.
- Invarianti toccati (I1–I22): nessuno.

## Aggiornamento della specifica

- [x] 11-MILESTONES: sezione M12, versione 1.9; 12.8–12.10, versione 1.10
- [x] 02, 07, 08: amministratori e riepilogo della piattaforma (con 12.8–12.9)
- [x] 10-TRACEABILITY: righe di M12 a fine milestone
- [x] Stato "Accettata" alla verifica di M12 (11/11/2026)
