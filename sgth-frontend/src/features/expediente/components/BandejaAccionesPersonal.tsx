'use client'

import { useState } from 'react'
import { Select, Stack, Switch, Text } from '@mantine/core'
import { useDisclosure } from '@mantine/hooks'
import { IconFileDescription } from '@tabler/icons-react'
import { DataState, PAGINACION_ES, SgthTable, Toolbar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { POR_PAGINA_BANDEJA, useBandejaMovimientos } from '../hooks/useMovimientoMutations'
import { useCatalogoAcciones } from '../hooks/useCatalogoAcciones'
import { useLotesAccion } from '../hooks/useContratoColectivo'
import { formatFecha } from '@/lib/fecha'
import { plural } from '@/lib/plural'
import { AccionPersonalDetalleDrawer } from './AccionPersonalDetalleDrawer'
import { getBandejaAccionesColumns } from './bandejaAcciones.columns'
import { ESTADO_LABELS } from '../utils/estadoAccionPersonal'
import type { EstadoAccionPersonal, InstrumentoActo } from '@/types/api'

const ESTADO_OPTIONS = (Object.keys(ESTADO_LABELS) as EstadoAccionPersonal[])
  .map((e) => ({ value: e, label: ESTADO_LABELS[e] }))

/** El estado con que abre la bandeja: el de la URL si es uno conocido; si no, los borradores. */
export function estadoInicialDeLaBandeja(estado: string | undefined): EstadoAccionPersonal {
  return estado && Object.hasOwn(ESTADO_LABELS, estado) ? (estado as EstadoAccionPersonal) : 'borrador'
}

/**
 * «1 acción notificada sin acuse», «3 acciones en borrador». Decía «1 acción(es)
 * notificadas», que se leía a medias (regla 08; revisión de diseño, 2026-12-02).
 */
export function cuentaDeLaBandeja(
  total: number,
  filtro: { sinAcuse: boolean; sinPosesion: boolean; estado: EstadoAccionPersonal | null },
): string {
  const acciones = plural(total, 'acción', 'acciones')
  if (filtro.sinAcuse) return `${acciones} ${total === 1 ? 'notificada' : 'notificadas'} sin acuse`
  if (filtro.sinPosesion) return `${acciones} sin posesión`

  return filtro.estado ? `${acciones} en ${ESTADO_LABELS[filtro.estado].toLowerCase()}` : `${acciones} en total`
}

/**
 * Bandeja transversal de acciones de personal. Existe para revisar y aprobar
 * sin entrar expediente por expediente: por defecto muestra los borradores,
 * que son los que esperan decisión de Talento Humano. Con `estado` (el
 * `?estado=` de la URL) abre en otro: así llegan las filas «Acciones por
 * registrar» y «por notificar» del Inicio de Talento Humano.
 */
export function BandejaAccionesPersonal({ estado: estadoDeLaUrl }: { estado?: string } = {}) {
  // Compacta, que es la altura del patrón contained dentro de una `Toolbar`:
  // así el filtro convive con el resto de la barra sin el aire de un formulario
  // de captura.
  const contained = useContainedInput('sm')
  const [estado, setEstado] = useState<EstadoAccionPersonal | null>(() => estadoInicialDeLaBandeja(estadoDeLaUrl))
  const [instrumento, setInstrumento] = useState<InstrumentoActo | null>(null)
  const [lote, setLote] = useState<string | null>(null)
  // Lo notificado por el portal que espera el acuse (fase 6.3a).
  const [sinAcuse, setSinAcuse] = useState(false)
  // Los ingresos que esperan la posesión en su plazo para presentarse (6.4).
  const [sinPosesion, setSinPosesion] = useState(false)
  // Los dos filtros fijan el estado por su cuenta: el selector no cuenta.
  const estadoFijo = sinAcuse || sinPosesion
  const [pagina, setPagina] = useState(1)
  // Los actos de un lote: el incremento de los obreros (fase 4.6).
  // Los más recientes: el listado va por páginas desde la fase 7.2.
  const lotes = (useLotesAccion({ per_page: 100 }).data?.data ?? []).map((l) => ({
    value: String(l.id),
    label: `Lote #${l.id} · ${l.documento_origen} · ${formatFecha(l.fecha_efectiva)}`,
  }))
  // Acciones de personal o registros del contrato (fase 2.7): las opciones
  // y sus nombres los da el catálogo.
  const catalogo = useCatalogoAcciones()
  const instrumentos = (catalogo.data?.instrumentos ?? []).map((i) => ({ value: i.codigo, label: i.etiqueta }))
  const [seleccionadoId, setSeleccionadoId] = useState<number | null>(null)
  const [detalleOpened, { open: abrirDetalle, close: cerrarDetalle }] = useDisclosure(false)

  const { data, isLoading, error, refetch } = useBandejaMovimientos({
    // «Sin acuse» ya es de las notificadas, y «Sin posesión» de las
    // registradas y notificadas: con el estado del selector —que abre en
    // borrador— la consulta no traería nada.
    ...(estado && !estadoFijo ? { estado } : {}),
    ...(instrumento ? { instrumento } : {}),
    ...(lote ? { lote_id: Number(lote) } : {}),
    ...(sinAcuse ? { sin_acuse: true } : {}),
    ...(sinPosesion ? { sin_posesion: true } : {}),
    page: pagina,
  })

  const acciones = data?.data ?? []
  const total = data?.total ?? 0

  /** Cambiar el filtro devuelve a la primera página: la 4 puede no existir. */
  const cambiarEstado = (valor: string | null) => {
    setEstado(valor as EstadoAccionPersonal | null)
    setPagina(1)
  }

  const cambiarInstrumento = (valor: string | null) => {
    setInstrumento(valor as InstrumentoActo | null)
    setPagina(1)
  }

  const cambiarLote = (valor: string | null) => {
    setLote(valor)
    setPagina(1)
  }

  const columns = getBandejaAccionesColumns({
    onVerDetalle: (m) => { setSeleccionadoId(Number(m.id)); abrirDetalle() },
  })

  return (
    <Stack gap="md">
      <Toolbar
        actions={
          <Text size="sm" c="dimmed">
            {cuentaDeLaBandeja(total, { sinAcuse, sinPosesion, estado })}
          </Text>
        }
      >
        <Select
          label="Estado"
          placeholder={sinPosesion ? 'Registradas y notificadas' : 'Todos'}
          data={ESTADO_OPTIONS}
          value={sinAcuse ? 'notificada' : sinPosesion ? null : estado}
          onChange={cambiarEstado}
          // Con «Sin acuse», el estado es el de notificada, y con «Sin
          // posesión», registradas y notificadas: el selector lo dice.
          disabled={estadoFijo}
          clearable
          {...contained}
          style={{ minWidth: 260 }}
        />
        <Select
          label="Instrumento"
          placeholder="Todos"
          data={instrumentos}
          value={instrumento}
          onChange={cambiarInstrumento}
          clearable
          {...contained}
          style={{ minWidth: 240 }}
        />
        <Switch
          label="Sin acuse"
          description="Notificadas por el portal que esperan el acuse"
          checked={sinAcuse}
          onChange={(e) => { setSinAcuse(e.currentTarget.checked); setSinPosesion(false); setPagina(1) }}
        />
        <Switch
          label="Sin posesión"
          description="Ingresos que esperan presentarse, los vencidos primero"
          checked={sinPosesion}
          onChange={(e) => { setSinPosesion(e.currentTarget.checked); setSinAcuse(false); setPagina(1) }}
        />
        {lotes.length > 0 && (
          <Select
            label="Lote"
            placeholder="Todos"
            data={lotes}
            value={lote}
            onChange={cambiarLote}
            clearable
            searchable
            {...contained}
            style={{ minWidth: 260 }}
          />
        )}
      </Toolbar>

      <DataState
        loading={isLoading}
        error={error}
        errorTitle="No se pudo cargar la bandeja de acciones de personal"
        onRetry={refetch}
        empty={!acciones.length}
        page={pagina}
        emptyProps={{
          icon: IconFileDescription,
          // Un vacío dice qué falta y qué hacer (regla 05): la bandeja abre en
          // «Borrador», y el vacío decía que no había acciones cuando lo que las
          // recortaba era el filtro.
          title: sinPosesion || sinAcuse || estado ? 'Nada con estos filtros' : 'Sin acciones de personal',
          description: sinPosesion
            ? 'Ningún ingreso espera la posesión. Apague «Sin posesión» para ver las demás.'
            : sinAcuse
              ? 'Nada de lo notificado por el portal espera el acuse. Apague «Sin acuse» para ver las demás.'
              : estado
                ? 'Ninguna acción está en ese estado. Cambie o quite el filtro «Estado» para ver las demás.'
                : 'Todavía no hay acciones de personal. Se registran desde «Nueva acción de personal».',
        }}
      >
        <SgthTable
          {...PAGINACION_ES}
          records={acciones}
          columns={columns}
          totalRecords={total}
          recordsPerPage={POR_PAGINA_BANDEJA}
          page={pagina}
          onPageChange={setPagina}
          minHeight={200}
        />
      </DataState>

      <AccionPersonalDetalleDrawer
        opened={detalleOpened}
        onClose={cerrarDetalle}
        movimientoId={seleccionadoId}
      />
    </Stack>
  )
}
