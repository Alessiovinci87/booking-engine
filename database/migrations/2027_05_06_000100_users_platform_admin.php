<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 11.1 — Amministratore della piattaforma (ADR-0023 punto 1): permesso per l'area /app/piattaforma
 * (clienti, inviti, DPA), distinto da users.is_platform_operator (accesso di supporto, ADR-0018). Non dà
 * accesso ai dati dei tenant. Si assegna solo con il comando platform:admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_platform_admin')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_platform_admin');
        });
    }
};
