<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Quien termina un contrato de servicios profesionales también presenta la
 * declaración de fin de gestión (Talento Humano, 2026-12-25; Acuerdo
 * 031-CG-2025, art. 1).
 *
 * Hasta aquí la desvinculación le ponía «no aplica» a ese paso al abrirse. En
 * las que siguen abiertas vuelve a pendiente. No se toca lo que marcó una
 * persona, ni las cerradas: reabrirían un trámite ya terminado, y quien no la
 * presentó sale igual en «Por presentar».
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('desvinculacion_pasos')
            ->where('paso', 'declaracion')
            ->where('estado', 'no_aplica')
            ->whereNull('registrado_por')
            // La nota que ponía el sistema: sin quién lo registró no basta, que
            // también queda vacío si se borra su usuario.
            ->where('nota', 'like', 'Servicios Profesionales:%')
            ->whereIn('desvinculacion_id', DB::table('desvinculaciones')->where('estado', 'abierta')->select('id'))
            ->update(['estado' => 'pendiente', 'nota' => null, 'registrado_en' => null, 'updated_at' => now()]);
    }

    /** Nada que deshacer: «pendiente» también valía antes. */
    public function down(): void {}
};
