<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La baja que se propone al resolver un ticket (2026-12-16): queda con el
 * ticket del que salió, para que el informe técnico y la lista de bajas lo
 * digan. Las que se proponen desde la ficha del equipo no llevan ticket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bajas_bien', function (Blueprint $table) {
            $table->foreignId('ticket_id')->nullable()->after('bien_informatico_id')->constrained('tickets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bajas_bien', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ticket_id');
        });
    }
};
