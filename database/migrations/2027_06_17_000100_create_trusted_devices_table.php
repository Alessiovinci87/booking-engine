<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Dispositivo ricordato (ADR-0026): per 30 giorni il login con la password su quel browser verifica anche
 * la MFA della sessione. Tabella globale senza tenant_id, come user_recovery_codes: il login avviene prima
 * di conoscere il tenant.
 *
 * - token_hash: SHA-256 del token del cookie, unico; il token non è mai salvato;
 * - browser, platform: nomi generici ricavati dallo User-Agent (es. "Chrome", "Windows"), per l'elenco
 *   dell'Account; lo User-Agent completo non si salva;
 * - expires_at: scadenza fissa, non prorogata dall'uso (al massimo 90 giorni, vincolo di sicurezza).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trusted_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('token_hash')->unique();
            $table->text('browser')->nullable();
            $table->text('platform')->nullable();
            // Microsecondi: created_at si confronta con users.sessions_revoked_at (timestamptz(6)).
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('last_used_at', 6)->nullable();
            $table->timestampsTz(6);
            $table->index('user_id');
            $table->index('expires_at');
        });

        DB::statement("ALTER TABLE trusted_devices ADD CONSTRAINT trusted_devices_max_90_days CHECK (expires_at > created_at AND expires_at <= created_at + interval '90 days')");
        DB::statement('ALTER TABLE trusted_devices ADD CONSTRAINT trusted_devices_labels_short CHECK (coalesce(length(browser), 0) <= 40 AND coalesce(length(platform), 0) <= 40)');
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_devices');
    }
};
