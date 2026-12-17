'use client'

import { useRouter } from 'next/navigation'
import { Stack, Tabs } from '@mantine/core'
import { IconHeart, IconUser, IconUserSearch } from '@tabler/icons-react'
import { DataState, EmptyState, PageHeader, PageShell, Toolbar } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useDatosPersonalesServidor } from '../hooks/useServidorDeBusqueda'
import { BuscarServidorSelect } from './BuscarServidorSelect'
import { ServidorEncabezado } from './ServidorEncabezado'
import { CondicionTab } from './tabs/CondicionTab'
import { DatosPersonalesTab } from './tabs/DatosPersonalesTab'
import { FamiliaTab } from './tabs/FamiliaTab'

interface Props {
  /** El servidor que llega en `?servidor=`, desde el buscador o la bandeja. */
  servidorId: number | null
}

/**
 * «Familia y condición»: la identificación, el contacto y las cargas
 * familiares de un servidor, con sus discapacidades y enfermedades, y la
 * condición del propio servidor. Es como lo lleva Trabajo Social, que no abre
 * el expediente (decisiones de Talento Humano del 2026-12-16): la misma
 * cabecera y las mismas tarjetas del expediente, sin el resto, y en pestañas
 * como allí: «Personal» y «Condición».
 *
 * Todo sale de `datos-personales`, que trae lo de la cabecera y de las dos
 * tarjetas sin la remuneración ni la RMU; la ficha del expediente no se pide.
 *
 * El servidor va en la URL, para que el enlace de «Cargas por validar» y el
 * botón de volver del navegador lleven al mismo.
 */
export function FamiliaYCondicionView({ servidorId }: Props) {
  const router = useRouter()
  const { data: servidor, isLoading, error, refetch } = useDatosPersonalesServidor(servidorId)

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
              {/* La cabecera del expediente, con la foto y el nombre: aquí el
                  título es el de la pantalla. */}
              <ServidorEncabezado servidor={servidor} conNombre />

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
                    Personal del expediente. Sin la tarjeta de condición: aquí
                    la condición tiene su propia pestaña. */}
                <Tabs.Panel value="personal" pt="md">
                  <Stack gap="md">
                    <DatosPersonalesTab servidor={servidor} conCondicion={false} />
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
