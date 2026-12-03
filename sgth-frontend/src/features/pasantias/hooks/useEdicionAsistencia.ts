import { useState } from 'react'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import type { Asistencia, Falta, SemanaAGuardar, SemanaAsistencia } from '../services/tiposPasantia'

export type ValorDia = { horas: number | null; falta: Falta | null }
type Cambio = { dias: Record<number, ValorDia>; actividades: string | null }

const DIAS = [1, 2, 3, 4, 5, 6, 7]

/**
 * Lo que el tutor va cambiando en la tabla de asistencia antes de guardar
 * (docs/diseno-pasantias.md, 6.5). Se guardan solo las semanas tocadas, todas
 * de una vez; los errores del backend (`semanas.{i}.dias.{n}`) vuelven a su
 * semana y su día.
 */
export function useEdicionAsistencia(asistencia: Asistencia | undefined, horasDiarias: number) {
  const [cambios, setCambios] = useState<Record<string, Cambio>>({})
  const [errores, setErrores] = useState<Record<string, string>>({})

  const original = (semana: string) => asistencia?.semanas.find((s) => s.semana === semana)

  const valorDe = (semana: string, dia: number): ValorDia => {
    const cambio = cambios[semana]?.dias[dia]
    if (cambio) return cambio
    const d = original(semana)?.dias.find((x) => x.dia === dia)

    return { horas: d?.horas ?? null, falta: d?.falta ?? null }
  }

  const actividadesDe = (semana: string) =>
    cambios[semana] ? cambios[semana].actividades : (original(semana)?.actividades ?? null)

  /** La semana entera, con lo cambiado encima de lo guardado. */
  const completa = (semana: string): Cambio => ({
    dias: Object.fromEntries(DIAS.map((d) => [d, valorDe(semana, d)])),
    actividades: actividadesDe(semana),
  })

  const tocar = (semana: string, cambiar: (c: Cambio) => Cambio) => {
    setCambios((previos) => ({ ...previos, [semana]: cambiar(previos[semana] ?? completa(semana)) }))
    setErrores((previos) => Object.fromEntries(Object.entries(previos).filter(([k]) => !k.startsWith(`${semana}.`))))
  }

  const cambiarDia = (semana: string, dia: number, valor: ValorDia) =>
    tocar(semana, (c) => ({ ...c, dias: { ...c.dias, [dia]: valor } }))

  const cambiarActividades = (semana: string, texto: string) => tocar(semana, (c) => ({ ...c, actividades: texto }))

  /** Las horas de la jornada en cada día programado que ya pasó y está vacío: el caso de siempre. */
  const llenarConHorario = (s: SemanaAsistencia) =>
    tocar(s.semana, (c) => ({
      ...c,
      dias: Object.fromEntries(DIAS.map((d) => {
        const dia = s.dias.find((x) => x.dia === d)
        const actual = c.dias[d]
        const vacio = actual.horas === null && actual.falta === null

        return [d, dia?.programado && !dia.futuro && vacio ? { horas: horasDiarias, falta: null } : actual]
      })),
    }))

  const horasDe = (semana: string) => DIAS.reduce((total, d) => total + (valorDe(semana, d).horas ?? 0), 0)

  const tocadas = Object.keys(cambios).sort()

  const aGuardar = (): SemanaAGuardar[] => tocadas.map((semana) => ({ semana, ...cambios[semana] }))

  /** Hay horas en un día que el horario no programa: jornada diferenciada, se confirma. */
  const conJornadaDiferenciada = tocadas.some((semana) =>
    original(semana)?.dias.some((d) => d.en_periodo && !d.programado && (cambios[semana].dias[d.dia]?.horas ?? 0) > 0),
  )

  /**
   * Los errores del 422, de `semanas.{i}.…` a `{lunes}.…`. Devuelve cuántos
   * cayeron en una semana y los mensajes que no son de ninguna.
   */
  const recibirErrores = (error: unknown, enviadas: SemanaAGuardar[]): { enSemanas: number; sueltos: string[] } => {
    const porCampo = erroresDeCampo(error) ?? {}
    const sueltos: string[] = []
    const nuevos: Record<string, string> = {}

    for (const [campo, mensaje] of Object.entries(porCampo)) {
      const [, indice, ...resto] = campo.split('.')
      const semana = enviadas[Number(indice)]?.semana
      if (campo.startsWith('semanas.') && semana) nuevos[`${semana}.${resto.join('.')}`] = mensaje
      else sueltos.push(mensaje)
    }
    setErrores(nuevos)

    return { enSemanas: Object.keys(nuevos).length, sueltos }
  }

  const descartar = () => {
    setCambios({})
    setErrores({})
  }

  return {
    valorDe, actividadesDe, cambiarDia, cambiarActividades, llenarConHorario, horasDe,
    tocadas, aGuardar, conJornadaDiferenciada, errorDe: (clave: string) => errores[clave],
    conError: (semana: string) => Object.keys(errores).some((k) => k.startsWith(`${semana}.`)),
    recibirErrores, descartar,
  }
}

export type EdicionAsistencia = ReturnType<typeof useEdicionAsistencia>
