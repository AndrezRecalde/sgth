'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { Select, Stack, Text, TextInput } from '@mantine/core'
import { MonthPickerInput } from '@mantine/dates'
import { IconCircleCheck, IconSearchOff } from '@tabler/icons-react'
import { DataState, PAGINACION_ES, SgthTable, Toolbar } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useContainedInput } from '@/hooks/useContainedInput'
import { fromDateValue } from '@/lib/fecha'
import type { DeclaracionPorPresentar, TipoDeclaracion } from '@/types/api'
import { TIPO_DECLARACION_OPTIONS } from '../constants/declaraciones'
import { useDeclaracionesPorPresentar } from '../hooks/useDeclaraciones'
import { buscarPorPresentar, resumenPorPresentar } from '../utils/faltanPorPresentar'
import { mesAnterior } from '../utils/rangoDeDeclaraciones'
import { ResumenPorTipo } from './ResumenPorTipo'
import { getDeclaracionesPorPresentarColumns } from './declaracionesPorPresentar.columns'

/** En memoria: son las de un solo mes, y el servidor las calcula todas juntas. */
const POR_PAGINA = 15

interface Props {
  /** Si es la pestaña que se ve: escondida conserva sus filtros, y no consulta. */
  activa: boolean
  /** `AAAA-MM`. Sin él, el mes anterior: el que toca informar. */
  mesInicial?: string
  onRegistrar: (f: DeclaracionPorPresentar) => void
}

/**
 * «Por presentar»: a quién le tocaba declarar ese mes y no la tiene registrada
 * (docs/diseno-declaraciones-juramentadas.md, 4.5).
 */
export function DeclaracionesPorPresentar({ activa, mesInicial, onRegistrar }: Props) {
  const router = useRouter()
  const compacto = useContainedInput('sm')
  const [mes, setMes] = useState(() => mesInicial ?? mesAnterior().desde.slice(0, 7))
  const [tipo, setTipo] = useState<TipoDeclaracion | null>(null)
  const [buscar, setBuscar] = useState('')
  const [page, setPage] = useState(1)
  const { data, isLoading, error, refetch } = useDeclaracionesPorPresentar(mes, activa)

  const buscadas = buscarPorPresentar(data ?? [], buscar)
  const filas = tipo ? buscadas.filter((f) => f.tipo_declaracion === tipo) : buscadas
  const hayAlguna = Boolean(data?.length)

  const columnas = getDeclaracionesPorPresentarColumns({
    onRegistrar,
    onExpediente: (f) => router.push(ROUTES.SGTH.EXPEDIENTE_SERVIDOR(f.servidor.id)),
  })

  return (
    <Stack gap="md">
      <Text size="sm" c="dimmed">
        Quien ingresó, salió o cumplió dos años desde su última declaración ese mes, y no la tiene registrada
        en el SGTH. Si la presentó cuando se usaba el sistema anterior, también sale.
      </Text>

      <ResumenPorTipo resumen={data && resumenPorPresentar(buscadas)} />

      <Toolbar>
        <MonthPickerInput
          label="Mes"
          valueFormat="MMMM [de] YYYY"
          style={{ minWidth: 200 }}
          {...compacto}
          value={`${mes}-01`}
          onChange={(v) => { if (v) { setMes(fromDateValue(v).slice(0, 7)); setPage(1) } }}
        />
        <TextInput
          label="Buscar"
          placeholder="Nombre o cédula"
          style={{ minWidth: 220 }}
          {...compacto}
          value={buscar}
          onChange={(e) => { setBuscar(e.currentTarget.value); setPage(1) }}
        />
        <Select
          label="Tipo"
          placeholder="Todos"
          data={TIPO_DECLARACION_OPTIONS}
          clearable
          w={185}
          {...compacto}
          value={tipo}
          onChange={(v) => { setTipo(v); setPage(1) }}
        />
      </Toolbar>

      <DataState
        loading={isLoading}
        error={error}
        empty={filas.length === 0}
        errorTitle="No se pudo consultar quién falta por presentar"
        onRetry={() => void refetch()}
        emptyProps={hayAlguna
          ? {
            icon: IconSearchOff,
            title: 'Nadie coincide con esos filtros',
            description: 'Quite el tipo o la búsqueda para ver a todos los que faltan ese mes.',
          }
          : {
            icon: IconCircleCheck,
            title: 'No falta ninguna ese mes',
            description: 'Todos los que ingresaron, salieron o cumplieron dos años tienen registrada su declaración.',
          }}
      >
        <SgthTable
          records={filas.slice((page - 1) * POR_PAGINA, page * POR_PAGINA)}
          columns={columnas}
          totalRecords={filas.length}
          recordsPerPage={POR_PAGINA}
          page={page}
          onPageChange={setPage}
          {...PAGINACION_ES}
          minHeight={200}
        />
      </DataState>
    </Stack>
  )
}
