'use client'

import Link from 'next/link'
import { Anchor, Grid, Stack } from '@mantine/core'
import { IconLayoutDashboard } from '@tabler/icons-react'
import { DataState, PageHeader, PageShell, SectionHeading } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { AsistenciaMesTh } from '@/features/tablero-th/components/AsistenciaMesTh'
import { HoyTh } from '@/features/tablero-th/components/HoyTh'
import { PlantillaTh } from '@/features/tablero-th/components/PlantillaTh'
import { PorAtenderTh } from '@/features/tablero-th/components/PorAtenderTh'
import { ProcesosTh } from '@/features/tablero-th/components/ProcesosTh'
import { ProximosPlazosTh } from '@/features/tablero-th/components/ProximosPlazosTh'
import { useInicioTh } from '@/features/tablero-th/hooks/useInicioTh'
import { usePuedeAbrir } from '@/features/tablero-th/hooks/usePuedeAbrir'

function Enlace({ href, children }: { href: string; children: string }) {
  const puedeAbrir = usePuedeAbrir()
  return puedeAbrir(href) ? <Anchor size="xs" component={Link} href={href}>{children}</Anchor> : null
}

/**
 * El Inicio de Talento Humano (docs/diseno-inicio-talento-humano.md, 4.2):
 * lo que espera hoy y lo que vence en 30 días, arriba; el panorama, abajo.
 * Cada bloque llega con su permiso: lo que el rol no ve, el API lo manda en
 * null y aquí no se pinta.
 */
export function SgthHomeView() {
  const { data, isLoading, error, refetch } = useInicioTh()
  const vacio = !!data && !data.hoy && !data.por_atender && !data.plazos && !data.plantilla && !data.asistencia_mes && !data.procesos

  // «Por atender» y «Próximos plazos» comparten la fila; si llega uno solo,
  // ocupa todo el ancho.
  const ambos = !!data?.por_atender && !!data?.plazos
  // Lo mismo con la plantilla y la asistencia del mes.
  const panorama = !!data?.plantilla && !!data?.asistencia_mes

  return (
    <PageShell>
      <PageHeader title="Talento Humano" description="Lo que espera a Talento Humano hoy y lo que vence en los próximos 30 días." />

      <DataState loading={isLoading} error={error} empty={vacio}
        errorTitle="No se pudo cargar el Inicio de Talento Humano" onRetry={() => void refetch()}
        emptyProps={{ icon: IconLayoutDashboard, title: 'Sin nada que mostrar', description: 'Su rol no incluye ninguna de las bandejas ni de los indicadores de Talento Humano.' }}>
        {data && (
          <Stack gap="xl">
            {data.hoy && <HoyTh datos={data.hoy} />}

            {(data.por_atender || data.plazos) && (
              <Grid gap="md">
                {data.por_atender && (
                  <Grid.Col span={{ base: 12, lg: ambos ? 7 : 12 }}>
                    <PorAtenderTh filas={data.por_atender} />
                  </Grid.Col>
                )}
                {data.plazos && (
                  <Grid.Col span={{ base: 12, lg: ambos ? 5 : 12 }}>
                    <ProximosPlazosTh datos={data.plazos} />
                  </Grid.Col>
                )}
              </Grid>
            )}

            {(data.plantilla || data.asistencia_mes) && (
              <Grid gap="md">
                {data.plantilla && (
                  <Grid.Col span={{ base: 12, lg: panorama ? 7 : 12 }}>
                    <PlantillaTh datos={data.plantilla} accion={<Enlace href={ROUTES.SGTH.ESTRUCTURA_PLANTILLA}>Ver la plantilla</Enlace>} />
                  </Grid.Col>
                )}
                {data.asistencia_mes && (
                  <Grid.Col span={{ base: 12, lg: panorama ? 5 : 12 }}>
                    <AsistenciaMesTh datos={data.asistencia_mes} accion={<Enlace href={ROUTES.SGTH.ASISTENCIA_CONSOLIDADO}>Ver el consolidado</Enlace>} />
                  </Grid.Col>
                )}
              </Grid>
            )}

            {data.procesos && (
              <Stack gap="md">
                <SectionHeading title="Procesos en curso" />
                <ProcesosTh datos={data.procesos} />
              </Stack>
            )}
          </Stack>
        )}
      </DataState>
    </PageShell>
  )
}
