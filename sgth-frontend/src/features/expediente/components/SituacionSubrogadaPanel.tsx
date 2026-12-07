'use client'

import { Text } from '@mantine/core'
import { DetailList, SectionHeading } from '@/components/ui'
import { dinero } from '@/lib/dinero'
import type { PuestoConRelaciones, TipoSubrogacion } from '@/types/api'
import { BloqueDetalle } from './BloqueDetalle'

interface Props {
  /**
   * De la unidad solo se pinta el nombre, así que se pide eso y no
   * `UnidadConRelaciones`: exigir el tipo con relaciones obligaba a quien lo
   * usa a asertar el resultado de `useTodasUnidades()` —que devuelve
   * `UnidadAdministrativa`, un tipo que ni siquiera es compatible—, y la regla
   * 09 llama a eso arreglar el tipo, no asertarlo.
   */
  unidad?: { nombre?: string | null } | null
  puesto?: PuestoConRelaciones | null
  /** R.M.U. del subrogante, para calcular la diferencia que se le pagará. */
  rmuSubrogante?: number | null
  /**
   * La figura del acto. El encargo no subroga a nadie: el puesto está vacante
   * y se encarga. Hasta el 2026-12-02 el bloque decía «Puesto a subrogar» en
   * los dos casos, lo que la verificación de la tercera prueba de flujo anotó.
   */
  figura?: TipoSubrogacion | null
}

/**
 * El puesto que se va a subrogar o encargar.
 *
 * Con `SectionHeading` y `DetailList`, como `SituacionActualPanel`, que va a su
 * lado. Hasta el 2026-12-07 tenía su título en mayúsculas escritas a mano, un
 * `Campo` propio, dos columnas también en el teléfono y una tercera copia de
 * `dinero`, que vive en `@/lib/dinero`.
 *
 * Muestra la diferencia de remuneraciones porque es lo que realmente se
 * autoriza: la subrogación no paga el sueldo del puesto, paga la diferencia
 * entre lo que el servidor ya gana y lo que corresponde al puesto que asume.
 * Sin verla, Talento Humano aprueba un gasto que no está viendo.
 */
export function SituacionSubrogadaPanel({ unidad, puesto, rmuSubrogante, figura }: Props) {
  const rmuPuesto = puesto?.rmu != null ? Number(puesto.rmu) : null

  const diferencia = rmuPuesto != null && rmuSubrogante != null
    ? rmuPuesto - rmuSubrogante
    : null

  return (
    <BloqueDetalle altoCompleto>
      <SectionHeading title={figura === 'encargo' ? 'Puesto a encargar' : 'Puesto a subrogar'} mb="xs" />
      <DetailList
        columnas={2}
        items={[
          { label: 'Unidad administrativa', value: unidad?.nombre, ancho: true },
          { label: 'Puesto', value: puesto?.cargo?.nombre, ancho: true },
          {
            label: 'Grupo ocupacional',
            value: puesto?.grupo_ocupacional?.denominacion_generica ?? puesto?.grupo_ocupacional?.grupo,
          },
          { label: 'Partida', value: puesto?.partida_presupuestaria?.codigo },
          { label: 'R.M.U. del puesto', value: dinero(rmuPuesto) },
          {
            label: 'Diferencia a pagar',
            value: diferencia === null ? null : diferencia > 0 ? (
              <Text size="sm" fw={700} c="emerald">{dinero(diferencia)}</Text>
            ) : (
              <Text size="xs" c="amber">
                El puesto no supera la remuneración actual: no genera diferencia.
              </Text>
            ),
          },
        ]}
      />
    </BloqueDetalle>
  )
}
