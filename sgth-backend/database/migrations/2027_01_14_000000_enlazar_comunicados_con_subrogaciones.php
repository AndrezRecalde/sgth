<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El comunicado que avisa de una subrogación o un encargo (2026-12-08).
 *
 * Cuando se registra la Acción de Personal de una subrogación o un encargo, el
 * sistema publica un comunicado a todos los servidores (AvisoDeSubrogacion
 * Service). El enlace es lo que permite retirarlo si la subrogación se cancela
 * o termina antes mientras el aviso sigue a la vista, y saber cuál fue el
 * automático de cada una. Los comunicados que escribe Talento Humano a mano no
 * lo llevan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comunicados', function (Blueprint $table) {
            $table->foreignId('subrogacion_id')->nullable()->after('duplicado_de_id')
                ->constrained('subrogaciones')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('comunicados', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subrogacion_id');
        });
    }
};
