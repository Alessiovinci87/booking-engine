# Fai prenotare dal tuo sito

> **BOZZA (M10): da rivedere con Giuseppe** prima di consegnarla ai gestori. Scritta da Claude Code il 09/11/2026 sul pannello di `m10-prenota-dal-sito` (ADR-0022). Le parole tra virgolette sono quelle che vedi sui pulsanti e nei menu. I menu dei programmi esterni (WordPress, Wix, Google, Instagram…) possono cambiare un po' da una versione all'altra.

Nel pannello, menu "Prenotazioni dirette": trovi tutto quello che serve per far arrivare gli ospiti alla tua pagina di prenotazione, senza commissioni. Ogni voce ha il pulsante "Copia". Se hai più strutture, scegli quella giusta in alto.

I link funzionano solo quando la struttura è **pubblicata** (menu "Strutture" → la tua struttura → "Pubblica"). Se non lo è, la pagina te lo ricorda.

## 1. Il link della tua struttura

- Scegli la **lingua** della pagina (italiano o inglese) e **da dove** metterai il link: sito web, Google, Instagram, Facebook, WhatsApp, QR code o email.
- La provenienza serve solo a te: la vedi nel dettaglio di ogni prenotazione ("Provenienza") e nella pagina "Metriche" ("Prenotazioni dirette per provenienza"). Non riguarda l'ospite: niente cookie, niente dati personali, niente statistiche esterne.
- Se non ti interessa, scegli "Senza provenienza".

Esempio: `https://…/p/la-tua-struttura/casa?lang=it&da=instagram`.

## 2. Il pulsante "Prenota"

Un pulsante che porta alla pagina di prenotazione. È solo un link con il suo stile: funziona in qualsiasi sito che accetti del codice HTML.

1. Scegli lingua e colore: quello della pagina di prenotazione, scuro, oppure "Il colore del mio sito" per riprendere il colore che usi già. Il colore del testo (bianco o scuro) si sceglie da solo per restare leggibile.
2. Guarda l'anteprima.
3. Clicca su "Copia" e incolla il codice nel tuo sito (istruzioni al punto 5).

## 3. Il calendario dentro il tuo sito

Il calendario con prezzi e disponibilità, dentro una pagina del tuo sito. L'ospite sceglie le date e scrive i suoi dati senza uscire dal sito. **Per pagare si apre la pagina sicura di Stripe**, fuori dal tuo sito (nella stessa finestra o in una nuova scheda); alla fine l'ospite vede la conferma della prenotazione.

- Copia il codice: sono due righe, vanno incollate **insieme**. La seconda adatta l'altezza del calendario; senza, il calendario funziona lo stesso ma può avere una sua barra di scorrimento.
- Alcuni costruttori di siti, nei piani gratuiti, non permettono di incollare codice: in quel caso usa il pulsante o il link.

## 4. QR code e cartoncino

Vedi la sezione "QR code" nella stessa pagina: QR da scaricare (PNG o SVG) e un cartoncino A6 pronto da stampare, in italiano o in inglese, da lasciare in casa: "La prossima volta prenota direttamente: miglior prezzo, nessuna commissione".

## 5. Dove mettere link, pulsante e calendario

> **Booking.com e Airbnb** vietano di invitare gli ospiti a prenotare fuori dalla piattaforma nei loro messaggi e nelle loro pagine: **non mettere il link nelle chat di Booking.com o Airbnb**. Vanno bene invece il QR code in casa, il tuo sito, Google, i social, WhatsApp con chi ti ha già contattato direttamente e la firma delle tue email.

### WordPress (editor a blocchi)

Pulsante o calendario con il blocco "HTML personalizzato":

1. Apri la pagina del sito in modifica (Pagine → la tua pagina → Modifica).
2. Clicca sul "+" per aggiungere un blocco e cerca "HTML personalizzato".
3. Incolla il codice del pulsante o del calendario.
4. Clicca su "Anteprima" dentro il blocco per vedere il risultato.
5. Clicca su "Aggiorna" (o "Pubblica") in alto a destra.

Solo il link con il blocco "Pulsante":

1. Clicca sul "+" e scegli il blocco "Pulsanti".
2. Scrivi il testo del pulsante, per esempio "Prenota ora".
3. Clicca sull'icona del link (la catena), incolla il link (provenienza "Sito web") e premi Invio.
4. Clicca su "Aggiorna" (o "Pubblica").

Su WordPress.com, nei piani senza plugin, il codice con iframe o script può essere tolto al salvataggio: in quel caso usa il blocco "Pulsante" con il link.

### Wix

1. Nell'editor di Wix clicca su "Aggiungi elementi" (+).
2. Scegli "Incorpora codice" e poi "Incorpora HTML".
3. Clicca su "Inserisci codice", incolla il codice del pulsante o del calendario e clicca su "Aggiorna".
4. Allarga il riquadro trascinandone i bordi: per il calendario lascialo alto almeno 650 pixel.
5. Clicca su "Pubblica".

### Squarespace

1. Apri la pagina e clicca su "Modifica".
2. Clicca su "Aggiungi blocco" (+) e scegli "Codice".
3. Incolla il codice del pulsante o del calendario.
4. Clicca fuori dal blocco e poi su "Salva".

In alcuni piani Squarespace il blocco "Codice" non esegue gli script: il calendario funziona lo stesso, ma con un'altezza fissa e una sua barra di scorrimento.

### Jimdo

- Jimdo Creator: aggiungi un elemento "Widget/HTML", incolla il codice del pulsante o del calendario e salva.
- Editor semplificato di Jimdo: aggiungi un pulsante, scrivi "Prenota ora" e incolla il link come destinazione.

### Profilo dell'attività su Google

1. Cerca su Google il nome della tua struttura, oppure apri Google Maps, mentre sei collegato con l'account che gestisce il profilo.
2. Clicca su "Prenotazione" (in Google Maps: "Modifica profilo" e poi la sezione dei link).
3. Clicca su "Aggiungi link" e incolla il link con provenienza "Google".
4. Clicca su "Salva".

Fonte: guida ufficiale di Google "Link delle attività locali", <https://support.google.com/business/answer/6218037?hl=it> (consultata il 09/11/2026).

**Non siamo sicuri** che l'opzione compaia per le strutture ricettive: la guida di Google non lo dice, e per hotel e alloggi Google mostra spesso prezzi e link tramite un servizio a parte (Hotel Center). Se non trovi "Prenotazione", incolla il link nel campo "Sito web" del profilo.

### Instagram

1. Apri il tuo profilo e tocca "Modifica profilo".
2. Tocca "Link" e poi "Aggiungi link esterno".
3. Incolla il link (provenienza "Instagram"), scrivi un titolo come "Prenota direttamente" e tocca "Fine".
4. Nei post i link non si possono cliccare: scrivi "link nella bio". Nelle storie usa l'adesivo "Link".

### Facebook

1. Apri la tua Pagina e vai su "Modifica" o "Informazioni".
2. Incolla il link (provenienza "Facebook") nel campo "Sito web" e salva.
3. Se la Pagina lo permette, aggiungi il pulsante d'azione "Prenota" e incolla lo stesso link.
4. Nei post puoi incollare il link direttamente nel testo.

### WhatsApp

Nel pannello trovi un messaggio pronto, in italiano o in inglese, con il link (provenienza "WhatsApp"), per chi ti contatta direttamente o per chi è già stato da te:

> Ciao! Per il tuo prossimo soggiorno puoi prenotare direttamente qui, al miglior prezzo e senza commissioni: …

1. Copia il messaggio e incollalo nella chat.
2. Con WhatsApp Business puoi salvarlo come risposta rapida (Strumenti per l'azienda → Risposte rapide).

### Firma delle email

Nel pannello trovi la riga pronta, per esempio "Prenota direttamente al miglior prezzo: …" (provenienza "Email").

- Gmail: Impostazioni (la rotellina) → "Visualizza tutte le impostazioni" → "Generali" → "Firma": incolla la riga e clicca su "Salva modifiche" in fondo alla pagina.
- Outlook: Impostazioni → "Account" → "Firme": incolla la riga e salva.
- Altri programmi: cerca "Firma" nelle impostazioni dell'account di posta.
