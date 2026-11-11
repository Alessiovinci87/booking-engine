<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * 12.9 — Riepilogo della piattaforma (ADR-0024).
 *
 * app_platform_activity: conteggi per cliente, con SECURITY DEFINER di app_migrator come
 * app_platform_clients. Elenco chiuso di colonne, tutte numeriche tranne l'ID del tenant: nessuna singola
 * prenotazione, nessun dato degli ospiti, nessun importo per prenotazione.
 * - prenotazioni dirette (DIRECT_WEB, CONFERMATE come nelle Metriche) per data di conferma nei due
 *   intervalli passati dal chiamante (mesi di calendario di Europe/Rome): numero e somma in centesimi;
 * - calendari esterni non sincronizzati (DEGRADED o UNHEALTHY, esclusi quelli dimostrativi);
 * - conflitti aperti (OPEN o INVESTIGATING).
 * Le politiche definer_lookup (solo SELECT, solo per app_migrator) mancavano su external_calendars e
 * inventory_conflicts; reservations l'ha già (2026_12_07_000100).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP POLICY IF EXISTS definer_lookup ON external_calendars');
        DB::statement('CREATE POLICY definer_lookup ON external_calendars FOR SELECT TO app_migrator USING (true)');
        DB::statement('DROP POLICY IF EXISTS definer_lookup ON inventory_conflicts');
        DB::statement('CREATE POLICY definer_lookup ON inventory_conflicts FOR SELECT TO app_migrator USING (true)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_platform_activity(
                p_month_start timestamptz,
                p_month_end timestamptz,
                p_previous_start timestamptz
            )
            RETURNS TABLE (
                tenant_id uuid,
                direct_month_count integer,
                direct_month_cents bigint,
                direct_previous_count integer,
                direct_previous_cents bigint,
                calendars_unsynced integer,
                conflicts_open integer
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $$
              SELECT t.id,
                     COALESCE(d.month_count, 0)::integer,
                     COALESCE(d.month_cents, 0)::bigint,
                     COALESCE(d.previous_count, 0)::integer,
                     COALESCE(d.previous_cents, 0)::bigint,
                     (SELECT count(*)::integer FROM public.external_calendars c
                       WHERE c.tenant_id = t.id AND c.status IN ('DEGRADED', 'UNHEALTHY') AND NOT c.demo),
                     (SELECT count(*)::integer FROM public.inventory_conflicts x
                       WHERE x.tenant_id = t.id AND x.status IN ('OPEN', 'INVESTIGATING'))
              FROM public.tenants t
              LEFT JOIN LATERAL (
                SELECT count(*) FILTER (WHERE r.confirmed_at >= p_month_start AND r.confirmed_at < p_month_end) AS month_count,
                       sum(r.contract_total_cents) FILTER (WHERE r.confirmed_at >= p_month_start AND r.confirmed_at < p_month_end) AS month_cents,
                       count(*) FILTER (WHERE r.confirmed_at >= p_previous_start AND r.confirmed_at < p_month_start) AS previous_count,
                       sum(r.contract_total_cents) FILTER (WHERE r.confirmed_at >= p_previous_start AND r.confirmed_at < p_month_start) AS previous_cents
                FROM public.reservations r
                WHERE r.tenant_id = t.id
                  AND r.channel = 'DIRECT_WEB'
                  AND r.status = 'CONFIRMED'
                  AND r.confirmed_at >= p_previous_start AND r.confirmed_at < p_month_end
              ) d ON true
              ORDER BY t.id
            $$
            SQL);
        DB::statement('REVOKE ALL ON FUNCTION app_platform_activity(timestamptz, timestamptz, timestamptz) FROM PUBLIC');
        DB::statement('REVOKE ALL ON FUNCTION app_platform_activity(timestamptz, timestamptz, timestamptz) FROM app_admin_ops');
        DB::statement('GRANT EXECUTE ON FUNCTION app_platform_activity(timestamptz, timestamptz, timestamptz) TO app_runtime');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS app_platform_activity(timestamptz, timestamptz, timestamptz)');
        DB::statement('DROP POLICY IF EXISTS definer_lookup ON inventory_conflicts');
        DB::statement('DROP POLICY IF EXISTS definer_lookup ON external_calendars');
    }
};
