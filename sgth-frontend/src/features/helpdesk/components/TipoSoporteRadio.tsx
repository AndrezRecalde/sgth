'use client'

import { Radio, SimpleGrid } from '@mantine/core'
import { ENTREGA_CONSUMIBLES, ETIQUETA_TIPO_SOPORTE, TIPOS_SOPORTE } from '../constants/soporte'
import type { TipoSoporte } from '../services/tipos'

interface Props {
  value: TipoSoporte | null
  onChange: (tipo: TipoSoporte) => void
  error?: string
  /** La pista de la categoría: se muestra, no se marca. */
  sugerido?: TipoSoporte | null
  /** Un pedido de consumibles: sin mantenimientos, con la entrega. */
  deConsumibles?: boolean
}

/**
 * Qué hizo TIC (2026-12-19). Obligatorio y sin valor por defecto: un valor que
 * hay que acordarse de cambiar queda mal sin que nadie lo note. Cada opción
 * dice cuándo se elige, y los de mantenimiento, que quedan en la ficha.
 */
export function TipoSoporteRadio({ value, onChange, error, sugerido, deConsumibles = false }: Props) {
  const opciones = deConsumibles
    ? [...TIPOS_SOPORTE.filter((t) => !t.mantenimiento), ENTREGA_CONSUMIBLES]
    : TIPOS_SOPORTE

  return (
    <Radio.Group label="Tipo de soporte" withAsterisk error={error} value={value}
      description={sugerido ? `La categoría sugiere «${ETIQUETA_TIPO_SOPORTE[sugerido]}»: elija lo que hizo.` : 'Elija lo que hizo.'}
      onChange={(v) => {
        const elegido = opciones.find((t) => t.value === v)
        if (elegido) onChange(elegido.value)
      }}>
      <SimpleGrid cols={{ base: 1, sm: 2 }} spacing="sm" verticalSpacing="sm" mt={6}>
        {opciones.map((t) => (
          <Radio key={t.value} value={t.value} label={t.label} description={t.ayuda} />
        ))}
      </SimpleGrid>
    </Radio.Group>
  )
}
