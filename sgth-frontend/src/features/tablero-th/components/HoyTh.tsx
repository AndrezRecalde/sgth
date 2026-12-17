'use client'

import { SimpleGrid } from '@mantine/core'
import { IconBuildingCommunity, IconCalendarDue, IconUserOff, IconUsers } from '@tabler/icons-react'
import { StatCard } from '@/components/ui'
import type { HoyTh as Datos } from '../services/inicioThService'

const plural = (n: number, uno: string, varios: string) => `${n} ${n === 1 ? uno : varios}`

/** El reparto de los ausentes, solo con las vías que tienen a alguien. */
function repartoDeAusentes(a: NonNullable<Datos['ausentes_hoy']>): string {
  const partes = [
    a.vacaciones && `${a.vacaciones} de vacaciones`,
    a.licencias && `${a.licencias} con licencia`,
    a.permisos && `${a.permisos} con permiso`,
    a.actos && `${a.actos} en comisión o licencia por acto`,
  ].filter(Boolean)

  return partes.length ? partes.join(' · ') : 'Nadie fuera por vacaciones, licencia, permiso o comisión'
}

/**
 * Las cuatro tarjetas de arriba del Inicio (docs/diseno-inicio-talento-humano.md,
 * 4.3): cada una sale con su permiso, así que la fila tiene de una a cuatro.
 */
export function HoyTh({ datos }: { datos: Datos }) {
  const tarjetas = [
    datos.servidores_activos && (
      <StatCard key="activos" label="Servidores activos" value={datos.servidores_activos.total} icon={IconUsers}
        hint={datos.servidores_activos.sin_vinculo
          ? `${plural(datos.servidores_activos.sin_vinculo, 'ficha', 'fichas')} sin vínculo vigente`
          : 'Con vínculo vigente hoy'} />
    ),
    datos.ausentes_hoy && (
      <StatCard key="ausentes" label="Ausentes hoy" value={datos.ausentes_hoy.total} icon={IconUserOff}
        hint={repartoDeAusentes(datos.ausentes_hoy)} />
    ),
    datos.ocupacion && (
      <StatCard key="ocupacion" label="Ocupación de plazas" value={`${datos.ocupacion.porcentaje.toFixed(1)} %`}
        icon={IconBuildingCommunity}
        hint={plural(datos.ocupacion.vacantes, 'plaza vacante', 'plazas vacantes')} />
    ),
    datos.vencen_en_30_dias && (
      <StatCard key="vencen" label="Vencen en 30 días" value={datos.vencen_en_30_dias.total} icon={IconCalendarDue}
        tone={datos.vencen_en_30_dias.vencidos ? 'danger' : datos.vencen_en_30_dias.proximos_7_dias ? 'warning' : undefined}
        hint={`${plural(datos.vencen_en_30_dias.vencidos, 'vencido', 'vencidos')} · ${datos.vencen_en_30_dias.proximos_7_dias} en los próximos 7 días`} />
    ),
  ].filter(Boolean)

  return (
    <SimpleGrid cols={{ base: 1, xs: 2, lg: Math.min(4, tarjetas.length) }} spacing="md">
      {tarjetas}
    </SimpleGrid>
  )
}
