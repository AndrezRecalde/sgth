<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La constatación física se acota a varias unidades, no a una (2026-12-17).
 *
 * En el GADPE se constata la dirección entera con sus subunidades, y a veces
 * dos direcciones del mismo piso a la vez. Antes había una sola unidad
 * opcional: vacía quería decir «todo el piso» sin que se viera, y una
 * dirección no traía los equipos de sus subunidades.
 *
 * Las unidades pasan a su propia tabla. La que tenía cada constatación se
 * copia. Al revertir vuelve una sola por constatación: la primera que se
 * eligió.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('constatacion_unidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('constatacion_id')->constrained('constataciones')->cascadeOnDelete();
            $table->foreignId('unidad_administrativa_id')->constrained('unidades_administrativas');
            $table->timestamps();
            $table->unique(['constatacion_id', 'unidad_administrativa_id']);
        });

        DB::statement(
            'INSERT INTO constatacion_unidades (constatacion_id, unidad_administrativa_id, created_at, updated_at)
             SELECT id, unidad_administrativa_id, created_at, updated_at FROM constataciones
             WHERE unidad_administrativa_id IS NOT NULL'
        );

        Schema::table('constataciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unidad_administrativa_id');
        });
    }

    public function down(): void
    {
        Schema::table('constataciones', function (Blueprint $table) {
            $table->foreignId('unidad_administrativa_id')->nullable()->constrained('unidades_administrativas');
        });

        DB::statement(
            'UPDATE constataciones SET unidad_administrativa_id = (
                SELECT cu.unidad_administrativa_id FROM constatacion_unidades cu
                WHERE cu.constatacion_id = constataciones.id ORDER BY cu.id LIMIT 1
            )'
        );

        Schema::dropIfExists('constatacion_unidades');
    }
};
