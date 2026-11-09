<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Verifica pre-pilota, osservazioni minori: le durate di 09 espresse in mesi o anni ("24 mesi",
 * "10 anni") si contano in mesi di calendario, non in giorni (730 giorni non sono 24 mesi). Ogni
 * categoria ha una sola durata: `retention_days` oppure `retention_months`.
 * A e C: 120 mesi; B e F: 24 mesi; D, E, G, H restano in giorni. Valori sempre provvisori finché non
 * validati (09); una categoria già validata non cambia.
 */
return new class extends Migration
{
    private const MONTHS = ['A_ADMINISTRATIVE' => 120, 'B_GUEST_IDENTITY' => 24, 'C_PAYMENT_REFERENCES' => 120, 'F_SECURITY_AUDIT' => 24];

    private const DAYS = ['A_ADMINISTRATIVE' => 3650, 'B_GUEST_IDENTITY' => 730, 'C_PAYMENT_REFERENCES' => 3650, 'F_SECURITY_AUDIT' => 730];

    public function up(): void
    {
        DB::statement('ALTER TABLE retention_policies ADD COLUMN retention_months integer');
        DB::statement('ALTER TABLE retention_policies ALTER COLUMN retention_days DROP NOT NULL');
        DB::statement('ALTER TABLE retention_policies DROP CONSTRAINT IF EXISTS retention_policies_days_valid');

        foreach (self::MONTHS as $category => $months) {
            DB::table('retention_policies')->where('category', $category)->whereNull('validated_at')
                ->update(['retention_days' => null, 'retention_months' => $months, 'updated_at' => now()]);
        }

        DB::statement('ALTER TABLE retention_policies ADD CONSTRAINT retention_policies_duration_valid CHECK ('
            .'(retention_days IS NULL) <> (retention_months IS NULL) AND coalesce(retention_days, 1) >= 1 AND coalesce(retention_months, 1) >= 1)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE retention_policies DROP CONSTRAINT IF EXISTS retention_policies_duration_valid');

        foreach (self::DAYS as $category => $days) {
            DB::table('retention_policies')->where('category', $category)->whereNotNull('retention_months')
                ->update(['retention_days' => $days, 'retention_months' => null]);
        }

        DB::statement('ALTER TABLE retention_policies ALTER COLUMN retention_days SET NOT NULL');
        DB::statement('ALTER TABLE retention_policies DROP COLUMN retention_months');
        DB::statement('ALTER TABLE retention_policies ADD CONSTRAINT retention_policies_days_valid CHECK (retention_days >= 1)');
    }
};
