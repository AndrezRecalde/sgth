<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El técnico de la mesa de ayuda ya no tiene nivel.
 *
 * Solo se mostraba al lado del nombre: no decidía a quién va un ticket, ni los
 * permisos, ni los plazos. Desde la centralización, el coordinador reparte y
 * el técnico que escala se lo devuelve a él. El nivel que cuenta es el del
 * ticket (D6, el proveedor como nivel 3), y ese se queda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tecnicos_dtic', function (Blueprint $table) {
            $table->dropColumn('nivel');
        });
    }

    public function down(): void
    {
        Schema::table('tecnicos_dtic', function (Blueprint $table) {
            $table->integer('nivel')->default(1);
        });
    }
};
