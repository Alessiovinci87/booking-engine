<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * 12.8 — Amministratori della piattaforma (ADR-0024).
 *
 * - users.last_login_at: ultimo accesso completato con la MFA, per l'elenco degli amministratori.
 * - platform_admin_invitations: invito di un nuovo amministratore. Tabella globale senza tenant_id, come
 *   user_password_resets: un amministratore non appartiene a nessun tenant. Solo l'hash SHA-256 del token
 *   più la copia cifrata per l'email e per la copia del link fuori dalla produzione, azzerata
 *   all'accettazione, all'annullamento o alla sostituzione. Validità 72 ore (vincolo), un solo esito.
 *   Nessun dato personale: l'email resta in users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestampTz('last_login_at')->nullable();
        });

        Schema::create('platform_admin_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('token_hash')->unique();
            $table->text('token_encrypted')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['user_id', 'created_at']);
        });

        DB::statement("ALTER TABLE platform_admin_invitations ADD CONSTRAINT platform_admin_invitations_max_72_hours CHECK (expires_at > created_at AND expires_at <= created_at + interval '72 hours')");
        DB::statement('ALTER TABLE platform_admin_invitations ADD CONSTRAINT platform_admin_invitations_single_outcome CHECK (accepted_at IS NULL OR revoked_at IS NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_admin_invitations');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('last_login_at');
        });
    }
};
