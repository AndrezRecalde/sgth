'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { Button, Select, SimpleGrid, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { useDebouncedValue } from '@mantine/hooks'
import {
  IconDoorExit, IconFileCertificate, IconFileDownload, IconPlus, IconRefresh, IconUserPlus,
} from '@tabler/icons-react'
import {
  DataState, PAGINACION_ES, PageHeader, PageShell, SgthTable, StatCard, Toolbar, confirmar, notificar,
} from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useContainedInput } from '@/hooks/useContainedInput'
import { abrirArchivo } from '@/lib/archivo'
import { fromDateValueOrNull, hoyIso } from '@/lib/fecha'
import { getApiErrorMessage, type DeclaracionInformada, type TipoDeclaracion, type TipoNombramiento } from '@/types/api'
import { TIPO_DECLARACION_LABELS, TIPO_DECLARACION_OPTIONS } from '../constants/declaraciones'
import { useDeclaracionMutations } from '../hooks/useDeclaracionMutations'
import { useResumenDeDeclaraciones, useTodasLasDeclaraciones } from '../hooks/useDeclaraciones'
import { declaracionService, type FiltrosDeclaraciones } from '../services/declaracionService'
import { mesAnterior } from '../utils/rangoDeDeclaraciones'
import { TIPO_NOMBRAMIENTO_OPTIONS } from '../utils/tipoNombramientoOptions'
import { ArchivoContraloriaModal } from './ArchivoContraloriaModal'
import { DeclaracionModal } from './DeclaracionModal'
import { getDeclaracionesInformadasColumns } from './declaracionesInformadas.columns'

type Rango = [string | null, string | null]

/**
 * Las declaraciones de todos los servidores, por rango de fechas, y el archivo
 * que se sube cada mes a la Contraloría. Abre en el mes anterior, el que toca
 * informar (docs/diseno-declaraciones-juramentadas.md).
 */
export function DeclaracionesJuramentadasView() {
  const router = useRouter()
  const compacto = useContainedInput('sm')
  const [rango, setRango] = useState<Rango>(() => { const m = mesAnterior(); return [m.desde, m.hasta] })
  const [tipo, setTipo] = useState<TipoDeclaracion | null>(null)
  const [vinculo, setVinculo] = useState<TipoNombramiento | null>(null)
  const [buscar, setBuscar] = useState('')
  const [buscarDiferido] = useDebouncedValue(buscar.trim(), 300)
  const [page, setPage] = useState(1)
  // `null` cerrado; `'nueva'` para registrar; una declaración para editarla.
  const [formulario, setFormulario] = useState<DeclaracionInformada | 'nueva' | null>(null)
  // Cambia en cada apertura: el archivo empieza siempre en el mes anterior.
  const [archivo, setArchivo] = useState({ abierto: false, vez: 0 })

  const filtros: FiltrosDeclaraciones = {
    desde: rango[0] ?? undefined,
    hasta: rango[1] ?? undefined,
    tipo: tipo ?? undefined,
    vinculo: vinculo ?? undefined,
    buscar: buscarDiferido || undefined,
  }
  const { data, isLoading, error, refetch } = useTodasLasDeclaraciones(filtros, page)
  const { data: resumen } = useResumenDeDeclaraciones(filtros)
  const { eliminar } = useDeclaracionMutations()
  const filas = data?.data ?? []
  const enEdicion = formulario === 'nueva' ? null : formulario
  const filtrar = <T,>(fijar: (v: T) => void) => (v: T) => { fijar(v); setPage(1) }

  const columnas = getDeclaracionesInformadasColumns({
    onConstancia: (d) => void declaracionService
      .documento(d.servidor_id, d.id)
      .then(abrirArchivo)
      .catch((e) => notificar.error('No se pudo abrir la constancia', getApiErrorMessage(e))),
    onEditar: setFormulario,
    onExpediente: (d) => router.push(ROUTES.SGTH.EXPEDIENTE_SERVIDOR(d.servidor.id)),
    onEliminar: (d) => confirmar({
      title: 'Eliminar declaración',
      message: `Se elimina la de ${TIPO_DECLARACION_LABELS[d.tipo_declaracion].toLowerCase()} de ${d.servidor.nombre}. No irá en el archivo de la Contraloría.`,
      confirmLabel: 'Eliminar',
      destructiva: true,
      onConfirm: () => eliminar.mutate({ servidorId: d.servidor_id, id: d.id }),
    }),
  })

  const registrar = (
    <Button variant="light" leftSection={<IconPlus size={16} />} onClick={() => setFormulario('nueva')}>
      Registrar declaración
    </Button>
  )

  return (
    <PageShell>
      <PageHeader
        title="Declaraciones juramentadas"
        description="Las de todos los servidores, y el archivo que se sube a la Contraloría en los diez primeros días de cada mes."
        actions={(
          <>
            <Button
              variant="default"
              leftSection={<IconFileDownload size={16} />}
              onClick={() => setArchivo(({ vez }) => ({ abierto: true, vez: vez + 1 }))}
            >
              Generar archivo
            </Button>
            {registrar}
          </>
        )}
      />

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
          label="Tipo"
          placeholder="Todos"
          data={TIPO_DECLARACION_OPTIONS}
          clearable
          style={{ minWidth: 170 }}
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

      <ArchivoContraloriaModal
        key={`archivo-${archivo.vez}`}
        opened={archivo.abierto}
        onClose={() => setArchivo((a) => ({ ...a, abierto: false }))}
        onEditar={setFormulario}
      />
      {/* Después del archivo: se abre encima al corregir una de sus filas. */}
      <DeclaracionModal
        key={enEdicion?.id ?? 'nueva'}
        opened={formulario !== null}
        onClose={() => setFormulario(null)}
        initialValues={enEdicion}
        titular={enEdicion?.servidor}
      />
    </PageShell>
  )
}
