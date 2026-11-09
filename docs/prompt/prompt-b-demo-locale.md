# Prompt B — demo in locale

Dato il 07/11/2026. Nota: dopo i merge del 09/11/2026 il branch più completo è `main`; al passo 1 usare `main` al posto di `m8-qualita-frontend`.

```text
Voglio vedere e provare il progetto adesso, in locale. Non scrivere codice e non fare commit.

1. Passa al branch m8-qualita-frontend (è il più completo) e verifica che non ci siano modifiche in sospeso.
2. Avvia Docker (PostgreSQL e Redis) se non è già attivo.
3. Usa PAYMENT_GATEWAY=fake nel .env per questa prova (pagamento simulato).
4. Rigenera il database demo con le migration e il DemoSeeder (va bene cancellare i dati locali) e annota la password del proprietario demo.
5. Esegui npm run build, poi avvia il server dell'applicazione, il worker delle code e lo scheduler, ognuno nella sua finestra, e lasciali accesi.
6. Dammi in un unico messaggio finale:
   - l'indirizzo della pagina ospite della struttura demo;
   - l'indirizzo del pannello, con email e password del proprietario demo;
   - l'indirizzo della casella email di prova (/dev/mail);
   - l'indirizzo di un preventivo demo da aprire come ospite;
   - come fermare tutto quando ho finito.
```
