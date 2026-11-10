<?php

use App\Domain\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * 11.3 — Invito del gestore (ADR-0023 punto 4).
 *
 * - tenant_invitations: tenant-scoped (RLS abilitata e forzata), FK composita verso il membro invitato;
 *   user_id e created_by sono riferimenti globali come in support_access_grants. Solo l'hash SHA-256 del
 *   token più la copia cifrata per il messaggio dell'outbox (come user_password_resets, ADR-0016), azzerata
 *   all'accettazione, all'annullamento o alla sostituzione. Validità 72 ore (vincolo).
 * - app_invitation_by_token_hash: il tenant dell'invito, con SECURITY DEFINER, come
 *   app_reservation_by_access: chi accetta non è autenticato e il tenant non è ancora noto.
 * - app_platform_clients(): aggiunge lo stato dell'invito più recente e se il gestore ha già scelto una
 *   password con "Password dimenticata" (link usato). L'elenco di campi resta chiuso.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantTable::create('tenant_invitations', function (Blueprint $table): void {
            TenantTable::belongsTo($table, 'member_id', 'tenant_members');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('token_hash')->unique();
            $table->text('token_encrypted')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['tenant_id', 'created_at']);
        });
        TenantTable::check('tenant_invitations', 'max_72_hours', "expires_at > created_at AND expires_at <= created_at + interval '72 hours'");
        TenantTable::check('tenant_invitations', 'single_outcome', 'accepted_at IS NULL OR revoked_at IS NULL');

        DB::statement('CREATE POLICY definer_lookup ON tenant_invitations FOR SELECT TO app_migrator USING (true)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_invitation_by_token_hash(p_token_hash text) RETURNS uuid
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $$
              SELECT i.tenant_id FROM public.tenant_invitations i WHERE i.token_hash = p_token_hash LIMIT 1
            $$
            SQL);
        DB::statement('REVOKE ALL ON FUNCTION app_invitation_by_token_hash(text) FROM PUBLIC');
        DB::statement('REVOKE ALL ON FUNCTION app_invitation_by_token_hash(text) FROM app_admin_ops');
        DB::statement('GRANT EXECUTE ON FUNCTION app_invitation_by_token_hash(text) TO app_runtime');

        // Conservazione e cancellazione del tenant (7.1, 7.2): SELECT e DELETE come per le altre tabelle.
        DB::statement('GRANT SELECT, DELETE ON tenant_invitations TO app_retention');

        // Il tipo restituito cambia: la funzione si ricrea.
        DB::statement('DROP FUNCTION IF EXISTS app_platform_clients()');
        DB::statement('DROP FUNCTION IF EXISTS app_platform_clients(timestamptz)');
        DB::statement(<<<'SQL'
            CREATE FUNCTION app_platform_clients(p_now timestamptz)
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
                owner_password_reset_used boolean,
                invitation_status text,
                invitation_expires_at timestamptz,
                stripe_connected boolean,
                published_properties integer
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $$
              SELECT t.id, t.name, t.slug, t.status, t.created_at, t.dpa_signed_at, t.dpa_version,
                     o.user_id,
                     (u.mfa_enabled_at IS NOT NULL AND u.mfa_secret_encrypted IS NOT NULL),
                     EXISTS (SELECT 1 FROM public.user_password_resets r WHERE r.user_id = o.user_id AND r.used_at IS NOT NULL),
                     CASE
                       WHEN i.id IS NULL THEN NULL
                       WHEN i.accepted_at IS NOT NULL THEN 'ACCEPTED'
                       WHEN i.revoked_at IS NOT NULL THEN 'REVOKED'
                       WHEN i.expires_at <= p_now THEN 'EXPIRED'
                       ELSE 'OPEN'
                     END,
                     i.expires_at,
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
              LEFT JOIN LATERAL (
                SELECT inv.id, inv.accepted_at, inv.revoked_at, inv.expires_at FROM public.tenant_invitations inv
                WHERE inv.tenant_id = t.id AND inv.user_id = o.user_id
                ORDER BY inv.created_at DESC, inv.id DESC
                LIMIT 1
              ) i ON true
              LEFT JOIN public.stripe_accounts sa ON sa.tenant_id = t.id
              ORDER BY t.created_at DESC, t.id
            $$
            SQL);
        DB::statement('REVOKE ALL ON FUNCTION app_platform_clients(timestamptz) FROM PUBLIC');
        DB::statement('REVOKE ALL ON FUNCTION app_platform_clients(timestamptz) FROM app_admin_ops');
        DB::statement('GRANT EXECUTE ON FUNCTION app_platform_clients(timestamptz) TO app_runtime');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS app_platform_clients(timestamptz)');
        DB::statement('DROP FUNCTION IF EXISTS app_invitation_by_token_hash(text)');
        Schema::dropIfExists('tenant_invitations');
        // La versione precedente di app_platform_clients() torna con il rollback della migration 2027_05_13_000100.
    }
};
