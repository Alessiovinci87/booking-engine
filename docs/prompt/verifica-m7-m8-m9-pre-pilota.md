# Verifica di M7, M8, M9 e della campagna pre-pilota: decisioni e merge

Dato il 09/11/2026. Applicato sul branch `verifica-pre-pilota` (ADR-0020), poi i merge in `main`.

```text
Verifica completata: M7, M8, M9 e campagna pre-pilota approvate. Decisioni sui difetti aperti, da applicare sul branch verifica-pre-pilota (un commit per punto, test che passano da atteso-fallito a verdi):
1. #99: Idempotency-Key obbligatoria su tutte le POST che creano risorse (strutture, unità, tariffe, foto e simili); non richiesta su PUT/PATCH/DELETE.
2. #100: negazione predefinita: ogni ruolo diverso da OWNER riceve 403 su uscita, export (ospite e completo), pagamenti e rimborsi, Stripe, accesso di supporto, retention, utenti. Test per ogni rotta. La matrice dei permessi vera si definirà con la gestione dei collaboratori.
3. #101: le transizioni del rimborso tra SUCCEEDED e FAILED sono ammesse solo dai metodi usati dal processore degli eventi Stripe e dalla riconciliazione; ogni altro percorso le rifiuta.
4. #102: l'anonimizzazione (erase) cancella anche le voci della cache Idempotency-Key che contengono dati dell'ospite (collegale all'ospite quando le salvi). Aggiungi il caso al test I22.
5. Osservazioni minori: date nelle email in formato leggibile (IT "10/07/2027", EN "10 July 2027"); scadenza del preventivo e "oggi" lato server nel fuso della struttura (Europe/Rome), non UTC; "24 mesi" calcolato in mesi di calendario, non 730 giorni. Test per ciascuno.
6. iCal Airbnb: con un file di esempio realistico di Airbnb (inventato, con DESCRIPTION che contiene URL della prenotazione e ultime cifre del telefono), verifica che salviamo solo date, UID e sommario ridotto, e che DESCRIPTION e altri dati dell'ospite non finiscano in database, log o pannello.
7. Le decisioni 1–4 in una nuova ADR "Proposta" con il primo numero libero, riferita alle issue; issue chiuse con il riferimento al commit.
Poi i merge, in ordine, ognuno con CI verde e merge commit:
8. PR #77 (M7) su main: ADR-0018 Accettata (verificata da Claude per Alessio, inclusa la deviazione del punto 21). La milestone M7 resta aperta solo con 7.3 (dal pilota).
9. Riallinea m8 su main, base della PR #85 in main, merge: ADR-0017 Accettata, milestone M8 chiusa.
10. Riallinea m9 su main, base della PR #91 in main, merge: ADR-0019 Accettata, milestone M9 chiusa.
11. Riallinea verifica-pre-pilota su main, base della PR #98 in main, merge; la nuova ADR del punto 7 Accettata.
12. Versione della specifica incrementata; branch unite cancellati (m6-rilascio resta finché M6 è aperta).
13. Salva in docs/prompt/ i testi dei prompt di questo progetto che ti ho dato (Prompt B per la demo e questa verifica), così non dovrò più incollarli.
14. Mostrami git log --oneline -10 di main, stato delle milestone, e fermati.

```
