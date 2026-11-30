# ADR-0029 — Soggiorno scelto sul sito del gestore nel link dell'alloggio

- **Stato**: Proposta
- **Data**: 2026-11-30
- **Autori**: Claude Code, su richiesta di Alessio (30/11/2026: integrazione nel sito di Le Porte di Sardegna)
- **Documenti di specifica toccati**: estende ADR-0022 punto 1 (parametri del link); 10-TRACEABILITY

## Contesto

Il primo gestore pilota (Le Porte di Sardegna, due case) vuole sul proprio sito un calendario **nello stile del sito**, non la vista incorporata `/e/`. Il sito legge disponibilità e prezzo dall'API pubblica (`GET /public/{t}/{p}`, `GET …/availability`, `POST …/quote-price`), già prevista per questo uso: l'origine del sito si registra con `tenant:embed-origins` (ADR-0011 punto 18, ADR-0022 punto 4). I prezzi restano gestiti solo dal gestore nel pannello: il sito mostra il totale che calcola l'API.

Quando l'ospite ha scelto le date e preme "Prenota", il sito apre la pagina dell'alloggio `/p/{t}/{p}/alloggi/{unitId}`. Oggi la pagina parte vuota: l'ospite dovrebbe scegliere di nuovo date e ospiti.

## Decisione

Il link della pagina di un alloggio accetta quattro parametri facoltativi in più, accanto a `lang` e `da` (ADR-0022):

| Parametro | Formato | Uso |
|---|---|---|
| `check_in`, `check_out` | `YYYY-MM-DD`, data di calendario reale, `check_out > check_in` | intervallo già selezionato sul calendario |
| `adults`, `children` | intero 0–99 | contatori degli ospiti |

- Sono una **proposta**, non un vincolo. La pagina:
  - ignora in silenzio parametri malformati (date inesistenti, intervallo rovesciato, numeri non validi);
  - riporta gli ospiti nei limiti dell'alloggio (almeno 1 adulto, totale ≤ `max_occupancy`);
  - **toglie le date e mostra un avviso** ("Le date scelte sul sito non sono più disponibili…") se sono nel passato, oltre i 12 mesi del calendario, più lunghe del massimo di notti, se una notte è non disponibile o se non rispettano il minimo di notti dell'arrivo;
  - altrimenti apre il calendario sul mese dell'arrivo con l'intervallo selezionato e chiede il prezzo all'API come per una scelta fatta a mano.
- Il prezzo, la disponibilità definitiva e la prenotazione restano quelli dell'API (`quote-price`, `POST …/reservations` con `expected_total_cents`): il sito non può imporre né prezzo né date.
- Valgono solo sulla pagina con cui l'ospite è arrivato: tornando alla struttura e scegliendo un altro alloggio la pagina parte vuota.
- Come `lang` e `da`: letti una volta all'apertura, **solo in memoria** (nessun cookie, `localStorage`, `sessionStorage`), nessun dato personale. Le date di un soggiorno non identificano l'ospite e non escono dalla pagina se non verso la nostra API.
- Solo frontend ospite (`arrival.ts`, `BookingPage.tsx`, una chiave di traduzione `booking.arrivalStayUnavailable` in `it` ed `en`). Nessuna modifica ad API, database o pagamenti.

## Alternative considerate

| Alternativa | Perché scartata |
|---|---|
| Il sito crea la prenotazione con `POST …/reservations` e manda l'ospite direttamente a Stripe | Il sito dovrebbe rifare dati dell'ospite, accettazione di condizioni e informativa con le loro versioni, `PRICE_CHANGED`, `DATES_UNAVAILABLE`, idempotenza e pagina di ritorno: logica già fatta e testata qui |
| Vista incorporata `/e/` al posto del calendario del sito | Funziona già (ADR-0022) ma non riprende lo stile del sito, che è la richiesta del gestore |
| Nomi italiani (`arrivo`, `partenza`, `adulti`, `bambini`) | Gli stessi nomi dell'API (`check_in`, `check_out`, `adults`, `children`) evitano conversioni per chi integra |
| Errore bloccante se le date non sono più libere | L'ospite resta sulla pagina giusta e sceglie altre date; l'avviso spiega perché il calendario è vuoto |

## Conseguenze

- Il link di un alloggio può arrivare con un soggiorno già scelto; un link senza i nuovi parametri si comporta come prima.
- Nessun dato esistente toccato, nessuna migration.
- Rischi: un link con date false fa solo partire la pagina con quelle date, poi controllate (disponibilità, minimo di notti, prezzo dall'API).

## Impatto sui test

- Test da aggiungere: E2E `p10-prenota-dal-sito.spec.ts` "ADR-0029": date libere selezionate con ospiti e prezzo dall'API (richiesta `quote-price` con le date e gli ospiti del link), date occupate tolte con avviso, date passate con avviso, data inesistente ignorata; axe sullo screenshot.
- Test da modificare: nessuno.
- Invarianti toccati: nessuno.

## Aggiornamento della specifica

- [x] 10-TRACEABILITY: riga della provenienza (10.1) con i nuovi parametri
- [ ] Alla verifica: stato "Accettata"
