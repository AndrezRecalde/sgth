'use client'

import { SimpleGrid, Text } from '@mantine/core'
import { IconClockHour4, IconCircleCheck, IconRotate, IconStar } from '@tabler/icons-react'
import { SectionCard, StatCard } from '@/components/ui'
import { plural } from '@/lib/plural'
import type { IndicadoresCalidad as Indicadores } from '../services/actividadesSoporteService'

/** Con coma decimal, como el PDF; «—» si no hay con qué calcularlo. */
export const cifra = (v: number | null, sufijo = '') =>
  v === null ? '—' : `${v.toLocaleString('es-EC', { maximumFractionDigits: 1 })}${sufijo}`

/**
 * La calidad de sus tickets en el rango (2026-12-11): dentro del plazo, tiempo
 * de resolución, satisfacción y reaperturas, sobre los que resolvió. Las
 * cuentas son las del reporte de la mesa de ayuda. Sin tono: los umbrales de
 * qué es bueno no están definidos (regla 06).
 */
export function IndicadoresCalidad({ datos, loading }: { datos: Indicadores | undefined; loading: boolean }) {
  if (!loading && datos && datos.resueltos === 0) {
    return (
      <SectionCard title="Indicadores de calidad">
        <Text size="sm" c="dimmed">En el rango no resolvió tickets de la mesa de ayuda.</Text>
      </SectionCard>
    )
  }

  return (
    <SectionCard title="Indicadores de calidad"
      description={datos ? `Sobre ${plural(datos.resueltos, 'ticket resuelto', 'tickets resueltos')} en el rango` : undefined}>
      {/* Por el ancho del contenedor (2026-12-14): con unos 210 px por tarjeta
          «SATISFACCIÓN» no queda bajo su icono ni «5 / 5» se parte. De dos a
          cuatro, sin tres: no queda una tarjeta sola abajo. */}
      <SimpleGrid type="container" cols={{ base: 1, '440px': 2, '890px': 4 }}>
        <StatCard label="Dentro del plazo" value={cifra(datos?.cumplimiento_sla ?? null, ' %')} icon={IconCircleCheck} loading={loading}
          hint="Comparado con el plazo del SLA" />
        <StatCard label="Tiempo de resolución" value={cifra(datos?.horas_resolucion ?? null, ' h')} icon={IconClockHour4} loading={loading}
          hint="Promedio en horas hábiles" />
        <StatCard label="Satisfacción" value={cifra(datos?.satisfaccion ?? null, ' / 5')} icon={IconStar} loading={loading}
          hint={datos ? plural(datos.encuestas, 'encuesta', 'encuestas') : undefined} />
        <StatCard label="Reabiertos" value={datos?.reabiertos ?? 0} icon={IconRotate} loading={loading}
          hint="Los volvió a abrir el usuario" />
      </SimpleGrid>
    </SectionCard>
  )
}
