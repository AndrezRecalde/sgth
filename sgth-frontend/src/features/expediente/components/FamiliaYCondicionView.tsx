'use client'

import { useRouter } from 'next/navigation'
import { Stack, Tabs } from '@mantine/core'
import { IconHeart, IconUser, IconUserSearch } from '@tabler/icons-react'
import { DataState, DetailList, EmptyState, PageHeader, PageShell, SectionCard, Toolbar } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import type { ServidorBusqueda } from '@/types/api'
import { useDatosPersonalesServidor, useServidorDeBusqueda } from '../hooks/useServidorDeBusqueda'
import { BuscarServidorSelect } from './BuscarServidorSelect'
import { CondicionTab } from './tabs/CondicionTab'
import { DatosPersonalesTab } from './tabs/DatosPersonalesTab'
import { FamiliaTab } from './tabs/FamiliaTab'

interface Props {
  /** El servidor que llega en `?servidor=`, desde el buscador o la bandeja. */
  servidorId: number | null
}

const nombreDe = (s: ServidorBusqueda) =>
  [s.nombre, s.segundo_nombre, s.apellido, s.segundo_apellido].filter(Boolean).join(' ')

/**
 * Las tarjetas «Identificación» y «Contacto» del expediente, con lo que trae
 * `datos-personales` y no la ficha entera. Sin la tarjeta de condición: aquí
 * la condición tiene su propia pestaña.
 */
function IdentificacionYContacto({ servidorId }: { servidorId: number }) {
  const { data, isLoading, error, refetch } = useDatosPersonalesServidor(servidorId)

  return (
    <DataState
      loading={isLoading}
      error={error}
      empty={!data}
      errorTitle="No se pudieron cargar la identificación y el contacto"
      onRetry={() => void refetch()}
      emptyProps={{
        icon: IconUser,
        title: 'Sin datos personales',
        description: 'No se encontró la ficha del servidor. Búsquelo de nuevo.',
      }}
    >
      {data && <DatosPersonalesTab servidor={data} conCondicion={false} />}
    </DataState>
  )
}

/**
 * «Familia y condición»: la identificación, el contacto y las cargas
 * familiares de un servidor, con sus discapacidades y enfermedades, y la
 * condición del propio servidor. Es como lo lleva Trabajo Social, que no abre
 * el expediente (decisiones de Talento Humano del 2026-12-16): las mismas
 * tarjetas del expediente, sin el resto, y en pestañas como allí: «Personal»
 * y «Condición».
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
        description="La identificación, el contacto y las cargas familiares de un servidor, con sus discapacidades y enfermedades, y la condición del propio servidor."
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
              <Tabs defaultValue="personal" keepMounted={false}>
                <Tabs.List>
                  <Tabs.Tab value="personal" leftSection={<IconUser size={14} />}>
                    Personal
                  </Tabs.Tab>
                  <Tabs.Tab value="condicion" leftSection={<IconHeart size={14} />}>
                    Condición
                  </Tabs.Tab>
                </Tabs.List>

                {/* Quién es: identidad, contacto y familia, como la pestaña
                    Personal del expediente. */}
                <Tabs.Panel value="personal" pt="md">
                  <Stack gap="md">
                    <IdentificacionYContacto servidorId={servidor.id} />
                    <FamiliaTab servidorId={servidor.id} />
                  </Stack>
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
