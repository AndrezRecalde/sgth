'use client'

import { SimpleGrid } from '@mantine/core'
import { IconCalendarCheck, IconCalendarDue, IconCalendarTime, IconFileAlert, IconUserQuestion } from '@tabler/icons-react'
import { StatCard } from '@/components/ui'
import { useTarjetasPasantias } from '../hooks/useReportesPasantias'

/**
 * Las tarjetas de arriba del listado (docs/diseno-pasantias.md, 6.10): lo que
 * pide algo de Talento Humano. Sin tutor y los convenios por vencer llevan el
 * tono de aviso solo cuando hay alguno.
 */
export function TarjetasPasantias() {
  const { data, isLoading } = useTarjetasPasantias()
  const aviso = (n?: number) => (n ? 'warning' : undefined)

  return (
    <SimpleGrid cols={{ base: 2, sm: 3, lg: 5 }} spacing="md">
      <StatCard label="En curso" value={data?.en_curso ?? 0} icon={IconCalendarTime} loading={isLoading} />
      <StatCard label="Por iniciar" value={data?.por_iniciar ?? 0} icon={IconCalendarDue} loading={isLoading} />
      <StatCard
        label="Por cerrar"
        value={data?.por_cerrar ?? 0}
        icon={IconCalendarCheck}
        hint="Pasó su fin y siguen abiertas"
        tone={aviso(data?.por_cerrar)}
        loading={isLoading}
      />
      <StatCard
        label="Sin tutor"
        value={data?.sin_tutor ?? 0}
        icon={IconUserQuestion}
        tone={aviso(data?.sin_tutor)}
        loading={isLoading}
      />
      <StatCard
        label="Convenios por vencer"
        value={data?.convenios_por_vencer ?? 0}
        icon={IconFileAlert}
        hint="En los próximos 60 días"
        tone={aviso(data?.convenios_por_vencer)}
        loading={isLoading}
      />
    </SimpleGrid>
  )
}
