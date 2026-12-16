'use client'

import { useRouter } from 'next/navigation'
import { Stack, Tabs } from '@mantine/core'
import { IconHeart, IconUserSearch, IconUsers } from '@tabler/icons-react'
import { DataState, DetailList, EmptyState, PageHeader, PageShell, SectionCard, Toolbar } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import type { ServidorBusqueda } from '@/types/api'
import { useServidorDeBusqueda } from '../hooks/useServidorDeBusqueda'
import { BuscarServidorSelect } from './BuscarServidorSelect'
import { CondicionTab } from './tabs/CondicionTab'
import { FamiliaTab } from './tabs/FamiliaTab'

interface Props {
  /** El servidor que llega en `?servidor=`, desde el buscador o la bandeja. */
  servidorId: number | null
}

const nombreDe = (s: ServidorBusqueda) =>
  [s.nombre, s.segundo_nombre, s.apellido, s.segundo_apellido].filter(Boolean).join(' ')

/**
 * «Familia y condición»: las cargas familiares de un servidor, con sus
 * discapacidades y enfermedades, y la condición del propio servidor. Es como
 * las lleva Trabajo Social, que no abre el expediente (decisión de Talento
 * Humano del 2026-12-16): las mismas secciones del expediente, sin el resto,
 * y en pestañas como allí: «Familia» y «Condición».
 *
 * El servidor va en la URL, para que el enlace de «Cargas por validar» y el
 * botón de volver del navegador lleven al mismo.
 */
export function FamiliaYCondicionView({ servidorId }: Props) {
  const router = useRouter()
  const { data: servidor, isLoading, error, refetch } = useServidorDeBusqueda(servidorId)

  const elegir = (id: number | null) =>
    router.replace(id ? ROUTES.SGTH.FAMILIA_Y_CONDICION_DE(id) : ROUTES.SGTH.FAMILIA_Y_CONDICION)

  return (
    <PageShell>
      <PageHeader
        title="Familia y condición"
        description="Las cargas familiares de un servidor, con sus discapacidades y enfermedades, y la condición del propio servidor."
      />

      <Toolbar>
        <BuscarServidorSelect label="Servidor" size="sm" value={servidorId} onChange={elegir} />
      </Toolbar>

      {servidorId === null ? (
        <EmptyState
          icon={IconUserSearch}
          title="Busque a un servidor"
          description="Escriba su nombre o su cédula para ver y registrar sus cargas familiares y su condición."
        />
      ) : (
        <DataState
          loading={isLoading}
          error={error}
          empty={!servidor}
          errorTitle="No se pudo cargar el servidor"
          onRetry={() => void refetch()}
          emptyProps={{
            icon: IconUserSearch,
            title: 'Servidor no encontrado',
            description: 'No existe o ya no está disponible. Búsquelo de nuevo por su nombre o su cédula.',
          }}
        >
          {servidor && (
            <Stack gap="md">
              <SectionCard title={nombreDe(servidor)}>
                <DetailList
                  columnas={2}
                  items={[
                    { label: 'Cédula', value: servidor.cedula },
                    { label: 'Unidad', value: servidor.unidad_administrativa?.nombre ?? 'Sin unidad' },
                  ]}
                />
              </SectionCard>
              {/* En pestañas, como en el expediente. keepMounted={false}:
                  cada pestaña pide sus consultas solo cuando se abre. */}
              <Tabs defaultValue="familia" keepMounted={false}>
                <Tabs.List>
                  <Tabs.Tab value="familia" leftSection={<IconUsers size={14} />}>
                    Familia
                  </Tabs.Tab>
                  <Tabs.Tab value="condicion" leftSection={<IconHeart size={14} />}>
                    Condición
                  </Tabs.Tab>
                </Tabs.List>

                <Tabs.Panel value="familia" pt="md">
                  <FamiliaTab servidorId={servidor.id} />
                </Tabs.Panel>

                <Tabs.Panel value="condicion" pt="md">
                  <CondicionTab servidorId={servidor.id} />
                </Tabs.Panel>
              </Tabs>
            </Stack>
          )}
        </DataState>
      )}
    </PageShell>
  )
}
