'use client'

import { createContext, useContext, useMemo } from 'react'
import { useWatch, type Control, type FieldValues, type Path } from 'react-hook-form'
import type { z } from 'zod/v4'
import { esObligatorio } from '@/lib/obligatorio'

/*
| El asterisco de un campo sale del esquema del formulario, no se escribe a
| mano (observación O1 de la prueba de Acciones de Personal). La regla está en
| `lib/obligatorio.ts`; aquí, cómo llega a los campos.
|
| Quien tiene el formulario y su esquema lo calcula una vez:
|
|   const { obligatorio, contexto } = useCamposObligatorios(completarVinculoSchema, control)
|   <TextInput label="Número de contrato" withAsterisk={obligatorio('numero_contrato')} … />
|
| y, si el formulario está partido en piezas que no tienen el esquema, se lo
| pasa por contexto:
|
|   <CamposObligatorios value={contexto}>…</CamposObligatorios>
|   // en la pieza:
|   const obligatorio = useObligatorio<MovimientoFormData>()
|
| Es obligatorio **ahora**, con los valores que tiene el formulario: el plazo
| del ocasional se marca al elegir servicios ocasionales y se desmarca al
| cambiar a otro nombramiento, sin repetir la condición en la pantalla.
*/

type Obligatorio = (campo: string) => boolean

const Contexto = createContext<Obligatorio>(() => false)

/** Pasa `obligatorio` a las piezas del formulario. Fuera de él, nada se marca. */
export const CamposObligatorios = Contexto.Provider

export interface CamposObligatoriosDe<T extends FieldValues> {
  /** Para los campos del propio componente: una ruta mal escrita no compila. */
  obligatorio: (campo: Path<T>) => boolean
  /** La misma función, para `<CamposObligatorios value={…}>`. */
  contexto: Obligatorio
}

export function useCamposObligatorios<T extends FieldValues>(
  esquema: z.core.$ZodType,
  control: Control<T>,
): CamposObligatoriosDe<T> {
  const valores = useWatch({ control })

  return useMemo(() => {
    const respuestas = new Map<string, boolean>()

    const obligatorio = (campo: string): boolean => {
      const sabida = respuestas.get(campo)
      if (sabida !== undefined) return sabida

      const respuesta = esObligatorio(esquema, valores, campo)
      respuestas.set(campo, respuesta)

      return respuesta
    }

    return { obligatorio, contexto: obligatorio }
  }, [esquema, valores])
}

/**
 * Lo mismo, para una pieza del formulario que recibe `obligatorio` por
 * `CamposObligatorios`. El tipo del formulario hace que una ruta mal escrita no
 * compile: sin él, un campo que no existe respondería «no» y el asterisco
 * faltaría sin avisar.
 */
export function useObligatorio<T extends FieldValues>(): (campo: Path<T>) => boolean {
  return useContext(Contexto)
}
