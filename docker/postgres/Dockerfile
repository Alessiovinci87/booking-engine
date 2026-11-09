# PostgreSQL 18 per lo staging su Railway (ADR-0021, ADR-0015 verifiche 1–4): immagine ufficiale con
# gli stessi script di docker/postgres/init usati in locale e in CI (database, btree_gist, ruoli
# app_migrator, app_runtime, app_admin_ops, app_retention). Gli script girano solo al primo avvio del
# volume, montato su /var/lib/postgresql. Le password arrivano dalle variabili del servizio.
FROM postgres:18

COPY --chmod=755 docker/postgres/init/ /docker-entrypoint-initdb.d/
