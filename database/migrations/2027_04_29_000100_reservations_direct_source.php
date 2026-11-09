<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Provenienza della prenotazione diretta (10.1, ADR-0022): parametro `?da=` del link della struttura,
 * salvato solo sulla prenotazione creata dalla pagina ospite. Nullable: le prenotazioni esistenti, quelle
 * manuali e quelle da preventivo non hanno provenienza.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE reservations ADD COLUMN direct_source text');
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_direct_source_valid CHECK (direct_source IS NULL OR (channel = 'DIRECT_WEB' AND direct_source IN ('sito', 'google', 'instagram', 'facebook', 'whatsapp', 'qr', 'email')))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_direct_source_valid');
        DB::statement('ALTER TABLE reservations DROP COLUMN IF EXISTS direct_source');
    }
};
