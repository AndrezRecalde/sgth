<?php

namespace App\Policies\Pasantias;

use App\Enums\Permiso;
use App\Models\Pasantias\Pasantia;
use App\Models\User;

/**
 * Quién ve y quién toca una pasantía fuera de Talento Humano
 * (docs/diseno-pasantias.md, 6.12):
 *
 * - **Talento Humano**, por permiso: `ver-pasantias` para ver y
 *   `gestionar-pasantias` para todo lo demás.
 * - **El tutor**, por la designación (`tutor_servidor_id`): ve su pasantía y
 *   pasa la asistencia. Sin rol ni permiso.
 * - **El jefe de la unidad**, por su puesto (`JefaturaService`): ve la
 *   asistencia de los estudiantes de su unidad y designa al tutor (D13). Nada
 *   más.
 *
 * Las rutas de Talento Humano siguen con su middleware de permiso; esta
 * política cubre las que comparten con el tutor y el jefe.
 */
class PasantiaPolicy
{
    public function verAsistencia(User $user, Pasantia $pasantia): bool
    {
        return $user->can(Permiso::VER_PASANTIAS->value)
            || $this->esTutor($user, $pasantia)
            || $this->dirigeSuUnidad($user, $pasantia);
    }

    public function registrarAsistencia(User $user, Pasantia $pasantia): bool
    {
        return $user->can(Permiso::GESTIONAR_PASANTIAS->value) || $this->esTutor($user, $pasantia);
    }

    /** La evaluación final: el tutor, o Talento Humano si la pasa del papel (D6). */
    public function evaluar(User $user, Pasantia $pasantia): bool
    {
        return $user->can(Permiso::GESTIONAR_PASANTIAS->value) || $this->esTutor($user, $pasantia);
    }

    /** Solo el tutor: lo que ve en «Mis pasantes». */
    public function verComoTutor(User $user, Pasantia $pasantia): bool
    {
        return $this->esTutor($user, $pasantia);
    }

    public function designarTutor(User $user, Pasantia $pasantia): bool
    {
        return $user->can(Permiso::GESTIONAR_PASANTIAS->value) || $this->dirigeSuUnidad($user, $pasantia);
    }

    /** Solo el jefe: lo que ve en «Mi equipo». */
    public function verComoJefe(User $user, Pasantia $pasantia): bool
    {
        return $this->dirigeSuUnidad($user, $pasantia);
    }

    private function esTutor(User $user, Pasantia $pasantia): bool
    {
        return $user->servidor_id !== null && $pasantia->tutor_servidor_id === $user->servidor_id;
    }

    private function dirigeSuUnidad(User $user, Pasantia $pasantia): bool
    {
        return in_array((int) $pasantia->unidad_administrativa_id, $user->unidadesQueDirige(), true);
    }
}
