# ADR-0022 — Milestone M10 "Fai prenotare dal tuo sito"

- **Stato**: Accettata (verifica di M10, 2026-11-09)
- **Data**: 2026-11-09
- **Autori**: Claude Code, su indicazione di Alessio
- **Documenti di specifica toccati**: 01 (metriche), 02 (`reservations`), 07 (API pubblica e admin), 08 ("Header e frontend"), 11 (M10); ADR-0011 punto 19

## Contesto

Il gestore ha la pagina di prenotazione (`/p/{t}/{p}`) e la vista incorporabile (`/e/{t}/{p}`), ma nessun aiuto per farle arrivare agli ospiti: deve sapere da solo come incollare un link in WordPress, nel Profilo dell'attività su Google o su Instagram. Alessio chiede una pagina del pannello che metta tutto a disposizione, con istruzioni semplici, e un modo per sapere da dove arrivano le prenotazioni dirette.

Oggi la vista incorporata è inquadrabile solo dalle origini registrate per il tenant (`embed_allowed_origins`, 08 e ADR-0011 punto 19), che si impostano solo da riga di comando della piattaforma (`tenant:embed-origins`, ADR-0014). Così un gestore non può incollare il calendario nel suo sito senza chiederci di registrarlo.

## Decisione

### 1. Provenienza della prenotazione (10.1)

- Il link della struttura accetta due parametri facoltativi:
  - `lang=it|en`: lingua iniziale della pagina, prima della preferenza salvata e della lingua del browser;
  - `da=sito|google|instagram|facebook|whatsapp|qr|email`: provenienza.
- La pagina ospite (anche `/e/`) legge `da` all'apertura e lo tiene **solo in memoria**: niente cookie, `localStorage` o `sessionStorage`. Valori non in elenco vengono ignorati. Al momento della prenotazione lo invia nel corpo di `POST /public/{t}/{p}/reservations` come `source` (facoltativo; valore fuori elenco → `400 VALIDATION_FAILED`).
- Nuova colonna `reservations.direct_source` (`text`, nullable, `CHECK` sull'elenco), scritta solo alla creazione e solo per il canale `DIRECT_WEB`. È un'etichetta di canale scelta dal gestore, non un dato dell'ospite: nessun identificativo, nessun analytics, nessun tracciamento tra pagine.
- La provenienza compare:
  - nel dettaglio della prenotazione del pannello ("Provenienza");
  - in `GET /admin/metrics` come `by_source` (prenotazioni confermate del periodo, dirette dalla pagina ospite, raggruppate per provenienza con numero e fatturato; `null` = "non indicata"), mostrata nella pagina Metriche.

### 2. Pagina "Prenotazioni dirette" (10.1–10.5)

- Nuova pagina del pannello `/app/prenotazioni-dirette/{propertyId}`, raggiungibile dal menu (gruppo "Impostazioni") e dalla scheda della struttura. Una pagina per struttura.
- Dati da `GET /admin/properties/{property}/direct-booking`: link per lingua e provenienza, URL della vista incorporata, URL dello script, stato di pubblicazione. Se la struttura non è pubblicata la pagina lo dice: i link funzionano solo dopo la pubblicazione.
- Ogni voce ha "Copia" e istruzioni passo passo; tutti i testi sono chiavi di traduzione del pannello (`it`).

### 3. Pulsante "Prenota" (10.2)

- Un elemento `<a>` con stile inline (niente classi, niente JavaScript, `rel="noopener"`), quindi funziona incollato in qualsiasi editor che accetti HTML.
- La struttura non ha oggi un colore proprio. I colori a scelta sono tre: **colore della pagina di prenotazione** (il colore principale del tema della pagina ospite), **scuro** e **personalizzato** (selettore di colore, per riprendere il colore del sito del gestore). Il colore del testo si sceglie in automatico (bianco o scuro) per mantenere il contrasto AA.

### 4. Vista incorporata da qualsiasi sito (10.3) — modifica di 08 e di ADR-0011 punto 19

- **Le rotte `/e/{t}/{p}` rispondono con `frame-ancestors *`**: chiunque può incorporare la vista di una struttura pubblicata. Pannello, pagina ospite, pagina del preventivo e API restano `frame-ancestors 'none'`.
- Perché è accettabile:
  - la vista incorporata non ha sessione né cookie (rotta senza sessione, ADR-0011 punto 19): un sito che la incorpora non può agire per conto di nessuno;
  - ogni prenotazione richiede che l'ospite scriva i propri dati e paghi su Stripe Checkout, che **non gira mai nell'iframe**;
  - un sito estraneo che incorpora una struttura reale le porta solo prenotazioni.
- Rischio residuo: un sito ingannevole può mostrare la vista dentro una pagina che sembra di qualcun altro. Mitigazione: la vista mostra sempre nome e contatti della struttura, e il pagamento avviene sulla pagina di Stripe con l'indirizzo visibile.
- `embed_allowed_origins` e `tenant:embed-origins` **restano** per il controllo `Origin` dell'API pubblica (ADR-0011 punto 18). Le chiamate della vista incorporata partono dal nostro dominio (il documento nell'iframe è nostro), quindi non hanno bisogno di registrazione; le origini registrate servono solo a chi chiama l'API pubblica con un proprio JavaScript.
- **Altezza**: la vista incorporata invia al genitore `postMessage({ type: 'booking-engine:height', height })` a ogni cambio di altezza (solo un numero, nessun dato). Lo script `/embed.js` (file statico nostro, senza dipendenze) accetta il messaggio solo se `event.origin` è la nostra origine e `event.source` è un iframe marcato `data-booking-engine`, e ne imposta l'altezza.
- **Pagamento** (invariato rispetto ad ADR-0011 punto 20, con un passo in più): dalla vista incorporata si naviga la finestra principale; se il browser lo impedisce si apre una nuova scheda; se anche questa è bloccata, o se dopo un attimo la pagina è ancora lì, compare il pulsante "Apri il pagamento" (link con `target="_top"`, che con il clic dell'ospite è sempre consentito). Il ritorno va sempre a `/p/…/prenotazione/{code}`.

### 5. Istruzioni (10.4)

- Nella pagina del pannello, una sezione per destinazione con lo schema dei passi numerati; la stessa guida per esteso in `docs/guide/prenotazioni-dirette.md`.
- Profilo dell'attività su Google: passaggi presi dalla guida ufficiale "Link delle attività locali" (https://support.google.com/business/answer/6218037?hl=it, consultata il 09/11/2026): profilo → "Prenotazione" (in Maps: "Modifica profilo") → "Aggiungi link" → URL → "Salva". La guida **non dice** se l'opzione compare per le categorie di alloggio: per gli hotel Google gestisce prezzi e link di prenotazione con Hotel Center. Lo scriviamo così, con l'alternativa del campo "Sito web" del profilo.
- Avviso: Booking.com e Airbnb vietano di invitare gli ospiti a prenotare fuori dalla piattaforma nei loro messaggi. QR in casa, sito, Google e social vanno bene.

### 6. QR e cartoncino (10.5)

- Il QR punta al link con `?da=qr` nella lingua scelta. La matrice si calcola con l'encoder di `bacon/bacon-qr-code` (già presente); PNG (GD, già richiesto), SVG e PDF si disegnano dalla stessa matrice con codice nostro.
- Il cartoncino è un PDF **A6** (105 × 148 mm), in italiano o in inglese, con nome della struttura, testo "La prossima volta prenota direttamente: miglior prezzo, nessuna commissione" / "Next time, book direct: best price, no fees", QR e indirizzo. Il PDF è generato da un piccolo scrittore PDF interno (font standard Helvetica, nessun font incorporato): **nessuna libreria nuova in produzione**.
- Endpoint: `GET /admin/properties/{property}/direct-booking/qr.{png|svg}?locale=it|en` e `GET /admin/properties/{property}/direct-booking/card.pdf?locale=it|en`, per qualsiasi membro del tenant (contenuto pubblico, nessun dato personale).
- **Libreria nuova solo per i test**: `khanamiryan/qrcode-detector-decoder` (MIT/Apache-2.0, `require-dev`) per decodificare il PNG e verificare che il contenuto sia esattamente il link.

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| Lasciare `frame-ancestors` alle origini registrate e farle registrare al gestore dal pannello | Il gestore non sa cos'è un'origine; spesso non sa neanche quale dominio usa il suo costruttore di siti (anteprime, domini di Wix o Jimdo). Toglierebbe proprio la semplicità che M10 cerca |
| Provenienza in un cookie o in `sessionStorage` | Non serve: la prenotazione avviene nella stessa visita. Senza memorizzazione non serve un banner per i cookie e non si traccia nulla |
| Provenienza come parametro UTM e analytics | Fuori ambito e contro la richiesta: niente analytics |
| dompdf o simili per il PDF | Più dipendenze (font, HTML, SVG) per una pagina fissa di poche righe; lo scrittore interno è piccolo e testato |
| Renderer PNG di bacon (`GDLibRenderer`) | Disegnare PNG, SVG e PDF dalla stessa matrice rende il test di uguaglianza diretto |
| Colore della struttura come nuovo campo | Nessun campo esiste oggi; aggiungerlo è fuori ambito. Il colore personalizzato copre il caso |

## Conseguenze

- 08 "Header e frontend": la riga sulla vista embed diventa "`frame-ancestors *` (qualsiasi sito) per le sole rotte `/e/`; nessun cookie di sessione nell'iframe; il pagamento si apre sempre fuori dall'iframe". ADR-0011 punto 19 è modificato in questo punto.
- Migration: `reservations.direct_source` (nullable, nessun dato esistente da toccare).
- Nuovo file statico `public/embed.js`; nuove rotte admin di sola lettura.
- Rischi: framing da siti ingannevoli (sopra); un parametro `da` falso fa solo sbagliare una statistica del gestore.

## Impatto sui test

- Test da aggiungere: provenienza salvata e rifiutata se fuori elenco; provenienza nel dettaglio e nelle metriche; CSP per superficie (`/e/` con `frame-ancestors *`, tutto il resto `'none'`); endpoint `direct-booking`; QR PNG decodificato uguale al link; SVG e PDF con la stessa matrice; PDF A6 con i testi nelle due lingue; E2E della pagina del pannello (axe, telefono e computer) e della prenotazione dalla vista incorporata in un sito di prova su un'altra origine.
- Test da modificare: quelli che verificano `frame-ancestors` = origini registrate per la vista embed.
- Invarianti toccati: nessuno.

## Aggiornamento della specifica

- [x] 08 "Header e frontend" alla sua accettazione (08 versione 1.7)
- [x] 02 e 07: `reservations.direct_source`, campo `source`, `by_source`, endpoint `direct-booking` (02 versione 1.5, 07 versione 1.7)
- [x] 11: sezione M10
- [x] 10-TRACEABILITY a fine milestone
