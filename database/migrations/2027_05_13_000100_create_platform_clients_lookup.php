<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * 11.2 — Stato dei clienti per l'area della piattaforma (ADR-0023 punto 2).
 *
 * app_platform_clients(): SECURITY DEFINER di app_migrator con search_path fissato, come le altre funzioni
 * di ricerca (2026_11_09_000900). L'area della piattaforma non apre il contesto di un tenant: legge solo
 * questo elenco chiuso di campi, senza dati di ospiti, prenotazioni, pagamenti o importi:
 *   tenant (id, nome, slug, stato, creazione, DPA), proprietario (ID e MFA attiva), Stripe collegato
 *   (charges_enabled), numero di strutture pubblicate.
 *
 * Con FORCE ROW LEVEL SECURITY anche il proprietario delle tabelle è soggetto a RLS: serve la policy
 * definer_lookup su properties (tenants, tenant_members e stripe_accounts l'hanno già). L'esecuzione è
 * concessa solo ad app_runtime; il controllo del permesso è nel middleware platform.admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE POLICY definer_lookup ON properties FOR SELECT TO app_migrator USING (true)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_platform_clients()
            RETURNS TABLE (
                tenant_id uuid,
                name text,
                slug text,
                status text,
                created_at timestamptz,
                dpa_signed_at timestamptz,
                dpa_version text,
                owner_user_id uuid,
                owner_mfa_enabled boolean,
                stripe_connected boolean,
                published_properties integer
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $$
              SELECT t.id, t.name, t.slug, t.status, t.created_at, t.dpa_signed_at, t.dpa_version,
                     o.user_id,
                     (u.mfa_enabled_at IS NOT NULL AND u.mfa_secret_encrypted IS NOT NULL),
                     COALESCE(sa.charges_enabled, false),
                     (SELECT count(*)::integer FROM public.properties p WHERE p.tenant_id = t.id AND p.status = 'PUBLISHED')
              FROM public.tenants t
              LEFT JOIN LATERAL (
                SELECT m.user_id FROM public.tenant_members m
                WHERE m.tenant_id = t.id AND m.role = 'OWNER'
                ORDER BY m.created_at, m.id
                LIMIT 1
              ) o ON true
              LEFT JOIN public.users u ON u.id = o.user_id
              LEFT JOIN public.stripe_accounts sa ON sa.tenant_id = t.id
              ORDER BY t.created_at DESC, t.id
            $$
            SQL);

        DB::statement('REVOKE ALL ON FUNCTION app_platform_clients() FROM PUBLIC');
        DB::statement('REVOKE ALL ON FUNCTION app_platform_clients() FROM app_admin_ops');
        DB::statement('GRANT EXECUTE ON FUNCTION app_platform_clients() TO app_runtime');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS app_platform_clients()');
        DB::statement('DROP POLICY IF EXISTS definer_lookup ON properties');
    }
};
