# Changelog v1.1 → v1.2

Data: 09/11/2026 · Origine: decisioni prese durante lo sviluppo di M1–M9 e la verifica pre-pilota.

Perimetro MVP invariato. Ogni modifica di comportamento è in una ADR; i documenti 01–11 riportano nel proprio numero di versione l'ADR che li ha toccati.

| ADR | Tema | Stato |
|---|---|---|
| [ADR-0008](adr/0008-dettagli-accesso-e-audit-m1.md) | Accesso, audit e outbox emersi in M1 | Accettata |
| [ADR-0009](adr/0009-precisazioni-modello-dopo-m1.md) | Precisazioni del modello dopo M1 | Accettata |
| [ADR-0010](adr/0010-precisazioni-api-m2.md) | Precisazioni dell'API dopo M2 | Accettata |
| [ADR-0011](adr/0011-precisazioni-m3.md) | Prenotazioni, pagamenti e pagina ospite dopo M3 (Idempotency-Key, origini ammesse) | Accettata |
| [ADR-0012](adr/0012-precisazioni-m4-stripe.md) | Pagamenti Stripe dopo M4 | Accettata |
| [ADR-0013](adr/0013-precisazioni-m5-calendari-preventivi.md) | Calendari iCal e preventivi dopo M5 | Accettata |
| [ADR-0014](adr/0014-precisazioni-m6-comunicazioni-privacy.md) | Comunicazioni, privacy, metriche e allerte (M6) | Accettata (verifica parziale di M6) |
| [ADR-0015](adr/0015-hosting-railway-eu.md) | Hosting su Railway, regione EU West | Proposta |
| [ADR-0016](adr/0016-gestione-password-gestore.md) | Gestione della password del gestore (6.11) | Accettata |
| [ADR-0017](adr/0017-milestone-m8-qualita-frontend.md) | Milestone M8 "Qualità del frontend" | Accettata (09/11/2026) |
| [ADR-0018](adr/0018-precisazioni-m7-completamento.md) | Precisazioni di M7, compresa la deviazione da 08 sull'accesso di supporto | Accettata (09/11/2026) |
| [ADR-0019](adr/0019-milestone-m9-nuovo-pannello.md) | Milestone M9 "Nuovo pannello" | Accettata (09/11/2026) |
| [ADR-0020](adr/0020-difetti-verifica-pre-pilota.md) | Difetti della verifica pre-pilota: Idempotency-Key, ruoli, rimborsi, cache e anonimizzazione | Accettata (09/11/2026) |

Modifiche senza ADR, dalle osservazioni minori della verifica pre-pilota: date leggibili nelle email, "oggi" lato server nel fuso della struttura, durate di conservazione in mesi di calendario (`retention_policies.retention_months`, 02 versione 1.4).
