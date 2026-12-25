'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { Select, SimpleGrid, Stack, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { useDebouncedValue } from '@mantine/hooks'
import { IconDoorExit, IconFileCertificate, IconRefresh, IconUserPlus } from '@tabler/icons-react'
import { DataState, PAGINACION_ES, SgthTable, StatCard, Toolbar, confirmar, notificar } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useContainedInput } from '@/hooks/useContainedInput'
import { abrirArchivo } from '@/lib/archivo'
import { fromDateValueOrNull, hoyIso } from '@/lib/fecha'
import {
  getApiErrorMessage, type DeclaracionInformada, type EstadoDeclaracion, type TipoDeclaracion, type TipoNombramiento,
} from '@/types/api'
import { ESTADO_DECLARACION_OPTIONS, TIPO_DECLARACION_LABELS, TIPO_DECLARACION_OPTIONS } from '../constants/declaraciones'
import { useDeclaracionMutations } from '../hooks/useDeclaracionMutations'
import { useResumenDeDeclaraciones, useTodasLasDeclaraciones } from '../hooks/useDeclaraciones'
import { declaracionService, type FiltrosDeclaraciones } from '../services/declaracionService'
import { alEliminarla } from '../utils/envioDeLaDeclaracion'
import { mesAnterior } from '../utils/rangoDeDeclaraciones'
import { TIPO_NOMBRAMIENTO_OPTIONS } from '../utils/tipoNombramientoOptions'
import { getDeclaracionesInformadasColumns } from './declaracionesInformadas.columns'

type Rango = [string | null, string | null]

interface Props {
  onEditar: (d: DeclaracionInformada) => void
  /** El botón de registrar, para cuando la lista sale vacía. */
  registrar: React.ReactNode
}

/**
 * «Registradas»: las declaraciones de todos los servidores, con sus filtros
 * (docs/diseno-declaraciones-juramentadas.md, 4.1). Abre en el mes anterior, el
 * que toca informar.
 */
export function DeclaracionesRegistradas({ onEditar, registrar }: Props) {
  const router = useRouter()
  const compacto = useContainedInput('sm')
  const [rango, setRango] = useState<Rango>(() => { const m = mesAnterior(); return [m.desde, m.hasta] })
  const [tipo, setTipo] = useState<TipoDeclaracion | null>(null)
  const [vinculo, setVinculo] = useState<TipoNombramiento | null>(null)
  const [estado, setEstado] = useState<EstadoDeclaracion | null>(null)
  const [buscar, setBuscar] = useState('')
  const [buscarDiferido] = useDebouncedValue(buscar.trim(), 300)
  const [page, setPage] = useState(1)

  const filtros: FiltrosDeclaraciones = {
    desde: rango[0] ?? undefined,
    hasta: rango[1] ?? undefined,
    tipo: tipo ?? undefined,
    vinculo: vinculo ?? undefined,
    estado: estado ?? undefined,
    buscar: buscarDiferido || undefined,
  }
  const { data, isLoading, error, refetch } = useTodasLasDeclaraciones(filtros, page)
  const { data: resumen } = useResumenDeDeclaraciones(filtros)
  const { eliminar } = useDeclaracionMutations()
  const filas = data?.data ?? []
  const filtrar = <T,>(fijar: (v: T) => void) => (v: T) => { fijar(v); setPage(1) }

  const columnas = getDeclaracionesInformadasColumns({
    onConstancia: (d) => void declaracionService
      .documento(d.servidor_id, d.id)
      .then(abrirArchivo)
      .catch((e) => notificar.error('No se pudo abrir la constancia', getApiErrorMessage(e))),
    onEditar,
    onExpediente: (d) => router.push(ROUTES.SGTH.EXPEDIENTE_SERVIDOR(d.servidor.id)),
    onEliminar: (d) => confirmar({
      title: 'Eliminar declaración',
      message: `Se elimina la de ${TIPO_DECLARACION_LABELS[d.tipo_declaracion].toLowerCase()} de ${d.servidor.nombre}. ${alEliminarla(d.envio)}`,
      confirmLabel: 'Eliminar',
      destructiva: true,
      onConfirm: () => eliminar.mutate({ servidorId: d.servidor_id, id: d.id }),
    }),
  })

  return (
    <Stack gap="md">
      <SimpleGrid cols={{ base: 2, md: 4 }}>
        <StatCard label="Total" value={resumen?.total ?? 0} icon={IconFileCertificate} loading={!resumen} />
        <StatCard label="Inicio de gestión" value={resumen?.inicio_gestion ?? 0} icon={IconUserPlus} loading={!resumen} />
        <StatCard label="Periódica" value={resumen?.periodica ?? 0} icon={IconRefresh} loading={!resumen} />
        <StatCard label="Fin de gestión" value={resumen?.fin_gestion ?? 0} icon={IconDoorExit} loading={!resumen} />
      </SimpleGrid>

      <Toolbar>
        <TextInput
          label="Buscar"
          placeholder="Nombre, cédula o código"
          style={{ minWidth: 220 }}
          {...compacto}
          value={buscar}
          onChange={(e) => { setBuscar(e.currentTarget.value); setPage(1) }}
        />
        <DatePickerInput
          type="range"
          label="Fecha de la declaración"
          placeholder="Todas las fechas"
          valueFormat="DD/MM/YYYY"
          allowSingleDateInRange
          clearable
          maxDate={hoyIso()}
          style={{ minWidth: 240 }}
          {...compacto}
          value={rango}
          onChange={filtrar((v: [Date | string | null, Date | string | null]) =>
            setRango([fromDateValueOrNull(v[0]), fromDateValueOrNull(v[1])]))}
        />
        <Select
          label="Estado"
          placeholder="Todos"
          data={ESTADO_DECLARACION_OPTIONS}
          clearable
          w={170}
          {...compacto}
          value={estado}
          onChange={filtrar(setEstado)}
        />
        <Select
          label="Tipo"
          placeholder="Todos"
          data={TIPO_DECLARACION_OPTIONS}
          clearable
          w={185}
          {...compacto}
          value={tipo}
          onChange={filtrar(setTipo)}
        />
        <Select
          label="Vínculo"
          placeholder="Todos"
          data={TIPO_NOMBRAMIENTO_OPTIONS}
          clearable
          style={{ minWidth: 230 }}
          {...compacto}
          value={vinculo}
          onChange={filtrar((v: string | null) => setVinculo(v as TipoNombramiento | null))}
        />
      </Toolbar>

      <DataState
        loading={isLoading}
        error={error}
        empty={filas.length === 0}
        page={page}
        errorTitle="No se pudieron cargar las declaraciones"
        onRetry={() => void refetch()}
        emptyProps={{
          icon: IconFileCertificate,
          title: 'No hay declaraciones con esos filtros',
          description: 'Amplíe las fechas o quite algún filtro. Si falta alguna, regístrela con su constancia.',
          action: registrar,
        }}
      >
        <SgthTable
          records={filas}
          columns={columnas}
          totalRecords={data?.total ?? 0}
          recordsPerPage={15}
          page={page}
          onPageChange={setPage}
          {...PAGINACION_ES}
          minHeight={200}
        />
      </DataState>
    </Stack>
  )
}
