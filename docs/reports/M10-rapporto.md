# Rapporto M10 — Fai prenotare dal tuo sito

Data: 09/11/2026 · Branch: `m10-prenota-dal-sito` (da `main`) · PR verso `main` **senza merge**, in attesa della verifica di Claude · **Nessun deploy sullo staging**

## Esito
**Completata.** Fatte le attività 10.1–10.5, con un commit per attività che riporta `Closes #N` (issue #105–#109). Decisioni e confini sono in **ADR-0022 (Proposta)**.

Da guardare in verifica:
- **Modifica di sicurezza richiesta e documentata.** Le rotte `/e/` ora rispondono con `frame-ancestors *`: il calendario si incorpora da qualsiasi sito. Questo modifica la specifica 08 ("Header e frontend") e ADR-0011 punto 19, che ammettevano solo le origini registrate dal gestore. È la regola "Quando ci si ferma" n. 4: la modifica è stata chiesta esplicitamente. ADR-0022 la motiva e ne analizza il rischio. Il testo di 08 si aggiorna quando l'ADR viene accettata.
- **Una libreria nuova, solo per i test**: `khanamiryan/qrcode-detector-decoder` 2.0.0 (MIT/Apache-2.0, `require-dev`), dichiarata in ADR-0022. Serve a decodificare il QR nei test. In produzione non entra nessuna libreria: il PDF lo scrive un modulo nostro e il QR usa `bacon/bacon-qr-code`, già presente.

Criteri di uscita di M10 (11):

| Criterio | Esito |
|---|---|
| Test per ogni attività | Provenienza salvata e mostrata, CSP per superficie, QR decodificato uguale al link, PDF A6: `DirectSourceTest`, `SecurityHeadersTest`, `QrCodeTest` e lo spec E2E `p10-prenota-dal-sito.spec.ts` |
| E2E della prenotazione dalla vista incorporata | Un sito di prova su un'altra origine incorpora il calendario; la prenotazione arriva fino a CONFIRMED con il gateway finto |
| Zero violazioni axe serie o critiche sulle pagine nuove, telefono e computer | Vedi "Esecuzione" |
| Testi solo da chiavi di traduzione | Pannello `it.json` (`directBooking.*`, `directSource.*`, `metrics.bySource*`); cartoncino `lang/{it,en}/direct_booking.php`. `tests/Feature/Frontend` verde |
| Nessun dato dell'ospite nei link | I link contengono solo slug, `lang` e `da`. Lo verificano i test dell'endpoint (nessuna `@` nella risposta) e del PDF |
| Rapporto con screenshot | Sotto. Gli screenshot sono in `storage/m10`, non committata |
| CI verde; PR senza merge; nessun deploy | Vedi "Test" |

## Attività
| # | Stato | Issue | Commit | Note |
|---|---|---|---|---|
| — | Piano | — | `0c74f16` | 11 versione 1.7 con la sezione M10; ADR-0022 Proposta. |
| 10.1 | Fatta | #105 | `24d558f` | Link con lingua e provenienza. Provenienza salvata sulla prenotazione e mostrata in dettaglio e Metriche. |
| 10.2 | Fatta | #106 | `da69c5a` | Pulsante "Prenota" in HTML puro, tre colori, anteprima. |
| 10.3 | Fatta | #107 | `896c932` | Calendario incorporabile da qualsiasi sito, altezza automatica, pagamento fuori dall'iframe. |
| 10.4 | Fatta | #108 | `a12c615` | Istruzioni passo passo per destinazione, guida per esteso. |
| 10.5 | Fatta | #109 | `086801c` | QR in PNG e SVG, cartoncino A6 in PDF, it/en. |
| — | Chiusura | — | `4138b75` | Rapporto in bozza, tracciabilità 2.0; selettore "Prenotazioni" esatto in m3 (la nuova voce di menu lo rendeva ambiguo). |
| — | Correzione | — | `test(10.5)` | `{format}` delle rotte del QR in `TenantIsolationRouteSweepTest` (segnalato dalla CI). |
| — | Correzione | — | `fix(test)` | Date degli E2E: m6 AC3 oltre i due mesi visibili, `pickDay` condiviso che aspetta il calendario, pre-pilota spostato dalle date di m6 AC17. |
| — | Correzione | — | `test(M10)` | Spec rinominato `p10-prenota-dal-sito` per girare prima di `pre-pilot-flows`. |
| — | Chiusura | — | commit finale | Rapporto completo con esito E2E e CI. |

**10.1 — link e provenienza**
- Pagina del pannello **"Prenotazioni dirette"** (`/app/prenotazioni-dirette/{struttura}`). Si raggiunge dal menu (gruppo Impostazioni) e dalla scheda della struttura ("Fai prenotare dal tuo sito →"). Una pagina per struttura; se le strutture sono più di una, c'è un selettore.
- Link `…/p/{tenant}/{struttura}?lang=it|en&da=…`.
  - La pagina ospite legge `lang` (lingua iniziale) e `da` una sola volta, all'apertura, e li tiene **solo in memoria**: niente cookie né storage.
  - Alla prenotazione, la provenienza va nel corpo della richiesta come `source`. Un valore fuori elenco dà `400 VALIDATION_FAILED`.
- Colonna `reservations.direct_source`: `CHECK` sull'elenco e solo per il canale `DIRECT_WEB`, valori scritti solo alla creazione.
- La provenienza compare in due punti:
  - nel dettaglio della prenotazione ("Provenienza: Instagram");
  - in Metriche, nella tabella "Prenotazioni dirette per provenienza" (confermate del periodo, numero e fatturato; "Non indicata" per quelle senza `da`).

**10.2 — pulsante "Prenota"**
- Un solo `<a>` con stile inline e `rel="noopener"`: niente JavaScript né classi, quindi funziona in qualsiasi editor HTML.
- Tre colori:
  - colore della pagina di prenotazione (`#0f766e`);
  - scuro;
  - "Il colore del mio sito" (selettore di colore).
- Il colore del testo (bianco o scuro) si sceglie in automatico per il contrasto AA. Se il contrasto resta basso compare un avviso.

**10.3 — calendario incorporato**
- Codice da copiare: `<iframe … data-booking-engine>` della vista `/e/…?lang=…&da=sito` più `<script src="…/embed.js" async>`.
- **CSP per superficie**:
  - `/e/…`: `frame-ancestors *`;
  - pannello, pagina ospite (anche prenotazione e conferma), preventivo e API: `frame-ancestors 'none'` (test con un caso per superficie);
  - `embed_allowed_origins` resta, ma solo per il controllo `Origin` dell'API pubblica.
- **Altezza**: la vista incorporata invia al genitore solo l'altezza del contenuto (`postMessage({type:'booking-engine:height', height})`). `embed.js` la applica solo se `event.origin` è la nostra origine e `event.source` è un iframe marcato `data-booking-engine`. Nella vista incorporata la pagina non usa più `min-height: 100vh`: senza questa modifica l'iframe potrebbe solo crescere.
- **Pagamento mai nell'iframe**:
  - si naviga la finestra principale; se il browser lo impedisce si apre una nuova scheda;
  - se dopo 1,5 secondi la pagina è ancora lì, compare "Apri la pagina di pagamento" (link con `target="_top"`, consentito dal clic dell'ospite);
  - il ritorno va sempre a `/p/…/prenotazione/{code}`.
- **Corretto un difetto preesistente**: `window.open(url, '_blank', 'noopener')` restituisce sempre `null`, quindi la vista mostrava l'avviso "finestra bloccata" anche quando la scheda si apriva. Ora la scheda si apre senza `noopener` e il legame (`opener`) si taglia subito dopo.

**10.4 — istruzioni**
- Sezione "Dove mettere il link". Per ogni destinazione c'è il link con la provenienza giusta, il pulsante "Copia" e lo schema dei passi numerati. Le destinazioni:
  - WordPress: blocco "HTML personalizzato" per pulsante e calendario, blocco "Pulsante" con il link;
  - Wix, Squarespace e Jimdo, in breve;
  - Profilo dell'attività su Google;
  - Instagram e Facebook (bio, storie e post);
  - WhatsApp, con un messaggio pronto in it/en;
  - firma email, con una riga pronta in it/en e i passi per Gmail e Outlook.
- Avviso in evidenza: Booking.com e Airbnb vietano di invitare gli ospiti a prenotare fuori piattaforma nei loro messaggi. QR, sito, Google, social, WhatsApp diretto ed email vanno bene.
- **Google**:
  - passi presi dalla guida ufficiale "Link delle attività locali" (https://support.google.com/business/answer/6218037?hl=it, consultata il 09/11/2026), citata con link nel pannello e nella guida;
  - **incertezza dichiarata**: la guida non dice se l'opzione "Prenotazione" compare per le strutture ricettive (per hotel e alloggi Google usa Hotel Center). Il pannello lo scrive e propone come alternativa il campo "Sito web".
- Guida per esteso: `docs/guide/prenotazioni-dirette.md` (bozza da rivedere con Giuseppe, come le altre guide per i gestori).

**10.5 — QR e cartoncino**
- La matrice si calcola con l'encoder di `bacon/bacon-qr-code`, correzione d'errore M, senza prefisso ECI. PNG (GD), SVG e PDF si disegnano dalla stessa matrice.
- Cartoncino **A6** (297,64 × 419,53 pt), in italiano o in inglese:
  - nome della struttura;
  - "La prossima volta prenota direttamente: miglior prezzo, nessuna commissione" / "Next time, book direct: best price, no fees";
  - QR di circa 6,2 cm con margine bianco di 4 moduli;
  - "Inquadra il codice con la fotocamera del telefono";
  - indirizzo.
- Scrittore PDF interno (`SimplePdf`): Helvetica standard con WinAnsi per le lettere accentate, nessun font incorporato.
- Endpoint `GET /admin/properties/{id}/direct-booking/qr.{png|svg}?locale=` e `…/card.pdf?locale=` (download).
- Nel pannello: anteprima, tre download e consigli di stampa ("100%, non adatta alla pagina"; provare il QR col telefono).

## Screenshot
Cartella `storage/m10` (non committata):

| Cosa | File |
|---|---|
| Pagina del pannello, computer (link, pulsante, calendario, QR) | `m10-prenotazioni-dirette-computer.png` |
| Istruzioni aperte (WordPress, Google, WhatsApp, firma) | `m10-istruzioni.png` |
| Pagina del pannello, telefono (390 px, senza scorrimento orizzontale, anteprima del QR) | `m10-prenotazioni-dirette-telefono.png` |
| Pulsante incollato nel sito di prova | `m10-pulsante-sito-di-prova.png` |
| Calendario incorporato nel sito di prova | `m10-calendario-sito-di-prova.png` |
| Conferma dopo il pagamento simulato aperto dall'iframe | `m10-calendario-conferma.png` |
| Cartoncino QR, italiano e inglese (render del PDF) | `cartoncino-it.png`, `cartoncino-en.png` |
| File scaricati dal pannello nell'E2E | `cartoncino-prenota-casa-demo-alghero-it.pdf`, `card-book-casa-demo-alghero-en.pdf`, `qr-prenota-casa-demo-alghero-it.png`, `qr-prenota-casa-demo-alghero-it.svg` |

## Test
- **Invarianti e criteri**: nessuna invariante cambia. La matrice 10 (versione 2.0) ha quattro righe nuove per M10; la riga di 3.7 riporta la nuova regola di `frame-ancestors`.
- **Test aggiunti**:
  - `Feature/DirectBooking/DirectSourceTest` (7): provenienza salvata o vuota, nessun cookie, valore fuori elenco 400, `CHECK` del database (valore e canale), dettaglio admin, `by_source` nelle metriche, link dell'endpoint senza dati degli ospiti, 404 per un altro tenant.
  - `Feature/DirectBooking/QrCodeTest` (7): PNG decodificato uguale al link in it e in en, SVG con la stessa matrice, PDF A6 con nome, testi nelle due lingue e stessa matrice, xref coerente, 400/404/401.
  - `Feature/SecurityHeadersTest`: `/e/` con `frame-ancestors *` anche con origini registrate; sette superfici con `'none'`; controlli di `embed.js`.
  - E2E `tests/E2E/p10-prenota-dal-sito.spec.ts` (4 test, axe su ogni screenshot):
    - pagina del pannello su computer e telefono: link, "Copia" negli appunti, pulsante e colori, QR e download, istruzioni, collegamento dalla scheda della struttura;
    - ospite da `?lang=en&da=instagram` fino alla conferma, con la provenienza nel dettaglio del pannello;
    - pulsante incollato nel sito di prova;
    - calendario incorporato nel sito di prova, con altezza adattata e prenotazione fino a CONFIRMED.
- **Test modificati**:
  - `SecurityHeadersTest`: i due test che si aspettavano `frame-ancestors` = origini registrate (o `'none'` senza origini) per la vista embed;
  - `TenantIsolationRouteSweepTest`: valore per il parametro `{format}` delle nuove rotte del QR, così anche queste rotte rispondono 404 con gli ID di un altro tenant;
  - `m3-guest-booking`: link "Prenotazioni" con `exact: true` (la voce "Prenotazioni dirette" rendeva ambiguo il selettore);
  - `m6-acceptance` AC3 e `pre-pilot-flows`: `pickDay` condiviso (`tests/E2E/support/calendar.ts`), vedi sotto.

### Esecuzione
- `composer lint`, `composer analyse` (Larastan livello 8) e `npm run typecheck` puliti.
- Pest completo in CI: 1022 test passati (1015 in locale dopo 10.3).
- Serie E2E completa (`npx playwright test --workers=1`): **31 passati, 4 saltati, 0 falliti** (15,2 minuti). Saltati come sempre: i 3 test di `m4-stripe-checkout` (girano solo con `E2E_PAYMENT_GATEWAY=stripe`) e Lighthouse (solo con `LIGHTHOUSE=1`).
- axe: **0 violazioni, di qualsiasi gravità, sulle 98 pagine** registrate dalla serie completa (`storage/m10/axe.jsonl`). Le pagine nuove sono 6, telefono e computer: `m10-prenotazioni-dirette-computer`, `m10-istruzioni`, `m10-prenotazioni-dirette-telefono`, `m10-pulsante-sito-di-prova`, `m10-calendario-sito-di-prova`, `m10-calendario-conferma`. Dopo la serie completa ho rilanciato `m2-panel` e `p10-prenota-dal-sito` (5 passati) per far aspettare allo screenshot da telefono l'anteprima del QR, che arriva dopo la pagina.
- CI: verde sul branch, https://github.com/Alessiovinci87/booking-engine/actions/runs/42664062055 (prima del commit finale). Il push precedente era rosso per `TenantIsolationRouteSweepTest` (run 42659647297); corretto in `test(10.5)`.

### Correzioni dei test emerse dalla serie completa
- **m6 AC3, uscita il 2027-01-01**: problema del test, non dell'app. Il calendario mostra due mesi a partire dal mese corrente (`startMonth={today}`, `numberOfMonths={2}`). Il 09/11 oggi+50 (29/12) è visibile, oggi+53 (01/01) cade nel terzo mese e si raggiunge con "Mese successivo", come fa l'ospite. Il test dava per scontato che entrambe le date fossero visibili, cosa vera solo in certi giorni del mese.
- **`pickDay` condiviso**: aspetta prima il calendario, perché `isVisible()` non attende e subito dopo "Scegli le date" c'è ancora lo spinner della disponibilità. Prima della correzione, il helper scorreva fino all'ultimo mese. Sostituisce la copia identica di `pre-pilot-flows`.
- **pre-pilota contro m6 AC17**: prenotavano entrambi il Bilocale a oggi+80…+83, e la prenotazione manuale di AC17 resta confermata. Prima non emergeva perché m6 si fermava ad AC3. Pre-pilota ora usa oggi+120…+123.
- **Ordine degli spec**: `pre-pilot-flows` chiude il tenant demo e deve girare per ultimo; lo spec M10 è diventato `p10-prenota-dal-sito.spec.ts`. Un nome `m10-…` girerebbe prima di `m2-panel`, che configura la MFA.

## Scostamenti dalla specifica
- **08 "Header e frontend" e ADR-0011 punto 19**: `frame-ancestors *` per le sole rotte `/e/`, come chiesto per M10 (ADR-0022, Proposta). Il testo di 08 si aggiorna all'accettazione.

## Scelte minori prese
- **Colore della struttura**: la struttura non ha un campo colore; aggiungerlo sarebbe fuori ambito. Al suo posto ci sono "colore della pagina di prenotazione" e il colore personalizzato (ADR-0022 punto 3).
- **Sito di prova nell'E2E servito da un vero server locale** (`node:http` su `127.0.0.1:8002`) e non da `page.route`: Chrome tratta le risposte intercettate come pagine pubbliche e, per la Local Network Access, blocca iframe e script verso il server E2E su `127.0.0.1`. In produzione siti e piattaforma sono entrambi pubblici e il problema non si pone.
- **Quale ramo del pagamento copre l'E2E**: Chromium consente la navigazione della finestra principale dopo il clic, quindi il test prende quel ramo. Accetta anche il link "Apri la pagina di pagamento" ma non lo forza. Il ramo del link non ha un E2E proprio.
- **Sovrapposizione di 0,3 pt tra i moduli del QR nel PDF**: senza, alcuni visualizzatori mostrano sottili righe bianche tra rettangoli vicini. Il test ricostruisce comunque la stessa matrice; il QR dal PDF renderizzato si decodifica nel link (verifica fatta una volta, a mano).
- **Download con la sessione** (`ProtectedDownload` / `apiDownload`) anche per QR e cartoncino, che non chiedono la password perché non contengono dati personali. L'anteprima del QR è l'SVG scaricato e mostrato da un URL `blob:`, già ammesso dalla CSP del pannello.
- **Correzione d'errore M** per il QR: buon equilibrio tra densità e lettura su carta per link di circa 70 caratteri.

## Problemi aperti e rischi
- **Rischio residuo del framing aperto**: un sito ingannevole può mostrare la vista dentro una pagina che sembra di qualcun altro (ADR-0022). Mitigazioni:
  - la vista mostra sempre nome e contatti della struttura;
  - il pagamento avviene su Stripe, fuori dall'iframe.
- **Menu dei programmi esterni**: i nomi dei pulsanti di WordPress, Wix, Squarespace, Jimdo, Instagram, Facebook, Gmail e Outlook cambiano nel tempo e tra versioni. Tranne Google, che ha la fonte citata, sono scritti da conoscenza generale e non verificati sui programmi. Il pannello lo dice. Da rivedere con Giuseppe insieme alla guida.
- **Google per le strutture ricettive**: l'incertezza è dichiarata. Va verificata su un profilo reale di una struttura ricettiva durante il pilota.
- **Piani dei costruttori di siti**: alcuni piani (WordPress.com senza plugin, certi piani Squarespace o Wix gratuiti) tolgono iframe e script o non eseguono gli script. Pannello e guida indicano il pulsante o il link come alternativa.
- **Deprecazioni della libreria di test**: in PHP 8.4 `khanamiryan/qrcode-detector-decoder` 2.0.0 emette avvisi di deprecazione. Non hanno effetti sui test, che passano, e la libreria è solo `require-dev`.
- **Account di Giuseppe sullo staging**: ancora da creare (l'email non è ancora arrivata; risposta "Later").
- **Deploy sullo staging**: non fatto, come da istruzioni. Dopo la verifica servono `php artisan migrate --database=pgsql_migrator` (colonna `direct_source`) e la pubblicazione di `public/embed.js` con l'immagine.

## Ore impiegate (stima) rispetto al previsto
Circa due giornate di lavoro equivalente: la parte più lunga è stata il calendario incorporato (CSP, altezza, pagamento fuori dall'iframe, E2E su un'altra origine).

## Decisioni dopo la verifica (09/11/2026)

- M10 approvata. ADR-0022 **Accettata** (verificata da Claude per Alessio); 08 (1.7), 02 (1.5) e 07 (1.7) aggiornati come previsto dall'ADR.
- PR #110 unita in `main` con merge commit; issue #105–#109 chiuse; milestone M10 chiusa; branch cancellato.
- Deploy sullo staging da `main` con la migration di `reservations.direct_source`.
