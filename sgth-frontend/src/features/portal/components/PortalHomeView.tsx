'use client'

import { useQuery } from '@tanstack/react-query'
import { Grid, Skeleton, Stack } from '@mantine/core'
import { PageHeader } from '@/components/ui'
import api from '@/lib/axios'
import { useAuth } from '@/hooks/useAuth'
import type { UsuarioAuth } from '@/store/auth.store'
import { PerfilServidorCard } from './PerfilServidorCard'
import { NoticiasCard } from './NoticiasCard'
import { DocumentosPorAcusarAviso } from './DocumentosPorAcusarAviso'
import { DocumentosPorEntregarAviso } from './DocumentosPorEntregarAviso'
import { ComunicadosPorConfirmarAviso } from './ComunicadosPorConfirmarAviso'
import { CumpleanosDeHoyCard } from './CumpleanosDeHoyCard'
import { FelicitacionCumpleanos } from './FelicitacionCumpleanos'
import { useCumpleanosDeHoy } from '../hooks/useCumpleanosDeHoy'

export function PortalHomeView() {
  const { usuario, isAuthenticated, setAuth } = useAuth()

  // Al entrar al portal se refresca el perfil guardado en sesión: los datos
  // del servidor (cargo, unidad) cambian sin que el usuario vuelva a entrar.
  const { data: perfil, isLoading } = useQuery({
    queryKey: ['mi-perfil-portal'],
    queryFn: async () => {
      const res = await api.get<{ datos: UsuarioAuth }>('/auth/perfil')
      const data = res.data.datos
      if (data) setAuth(data)
      return data
    },
    enabled: isAuthenticated,
    staleTime: 1000 * 60 * 5,
  })

  const usuarioActual = perfil ?? usuario
  // La misma consulta que la lista de cumpleaños: dice si hoy es el suyo.
  const esMiCumpleanos = useCumpleanosDeHoy().data?.es_mi_cumpleanos ?? false

  if (isLoading || !usuarioActual) {
    return (
      <>
        <PageHeader title="Mi portal" description="Su ficha y las novedades de la institución" />
        <Grid>
          <Grid.Col span={{ base: 12, md: 6 }}><Skeleton height={320} radius="lg" /></Grid.Col>
          <Grid.Col span={{ base: 12, md: 6 }}><Skeleton height={320} radius="lg" /></Grid.Col>
        </Grid>
      </>
    )
  }

  return (
    <>
      <PageHeader title="Mi portal" description="Su ficha y las novedades de la institución" />
      {esMiCumpleanos && <FelicitacionCumpleanos nombre={usuarioActual.servidor?.nombre} />}
      {/* Solo quien es servidor tiene documentos laborales (fase 6.3a). */}
      {usuarioActual.servidor_id && <DocumentosPorAcusarAviso />}
      {usuarioActual.servidor_id && <DocumentosPorEntregarAviso />}
      <ComunicadosPorConfirmarAviso />
      <Grid>
        <Grid.Col span={{ base: 12, md: 6 }}>
          <Stack>
            <PerfilServidorCard usuario={usuarioActual} />
            <CumpleanosDeHoyCard />
          </Stack>
        </Grid.Col>
        <Grid.Col span={{ base: 12, md: 6 }}>
          <NoticiasCard />
        </Grid.Col>
      </Grid>
    </>
  )
}
