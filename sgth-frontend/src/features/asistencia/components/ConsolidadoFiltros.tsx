'use client'

import { Button, Group, Select } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { IconSearch } from '@tabler/icons-react'
import { Toolbar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useTodasUnidades } from '@/features/estructura/hooks/useUnidades'
import { fromDateValueOrNull, toDateValue } from '@/lib/fecha'
import { BuscarServidorSelect } from '@/features/expediente/components/BuscarServidorSelect'
import { LUGARES_DE_TRABAJO } from '@/features/expediente/utils/lugaresDeTrabajo'
import { accedeAPermisos, REGIMEN_LABELS } from '@/lib/regimen'
import { TIPO_OPCIONES_CONSOLIDADO } from './permisos.constants'

export interface FiltrosConsolidado {
  fechaInicio: string | null
  fechaFin:    string | null
  tipo:        string
  /** Sin servidor, el informe es de toda la institución. */
  servidorId:  number | null
  /** La unidad y todo lo que cuelga de ella. El servidor manda sobre esto. */
  unidadId:    string | null
  /** El régimen de la ficha del servidor. El servidor manda sobre esto. */
  regimen:     string | null
  /** El lugar del contrato vigente. El servidor manda sobre esto. */
  lugar:       string | null
}

export const FILTROS_INICIALES_CONSOLIDADO: FiltrosConsolidado = {
  fechaInicio: null,
  fechaFin:    null,
  tipo:        'personal',
  servidorId:  null,
  unidadId:    null,
  regimen:     null,
  lugar:       null,
}

/**
 * Los regímenes que pueden salir en el consolidado del tipo elegido.
 *
 * Servicios profesionales no pide permisos (`accedeAPermisos`): en personal,
 * oficial o calamidad ofrecerlo daría siempre un informe vacío. En enfermedad
 * sí, porque ahí entran también los reposos que emite el dispensario.
 */
export function opcionesRegimenConsolidado(tipo: string) {
  return Object.entries(REGIMEN_LABELS)
    .filter(([valor]) => tipo === 'enfermedad' || accedeAPermisos(valor))
    .map(([value, label]) => ({ value, label }))
}

/** Solo el nombre: es lo que se guarda en el contrato y lo que se imprime. */
const LUGAR_OPCIONES = LUGARES_DE_TRABAJO.map((l) => ({ value: l.nombre, label: l.nombre }))

interface Props {
  filtros:        FiltrosConsolidado
  onCambiar:      (cambio: Partial<FiltrosConsolidado>) => void
  onConsultar:    () => void
  puedeConsultar: boolean
  consultando:    boolean
  /** Exportar y demás acciones sobre el conjunto, a la derecha de Consultar. */
  acciones?:      React.ReactNode
}

/** Rango de fechas y tipo de permiso del consolidado. */
export function ConsolidadoFiltros({
  filtros, onCambiar, onConsultar, puedeConsultar, consultando, acciones,
}: Props) {
  const contained = useContainedInput('sm')
  // La lista pública de unidades y no el listado de Estructura, que exige
  // `ver-estructura`: el técnico de Asistencia no lo tiene.
  const { data: unidades = [] } = useTodasUnidades({ nivel: 2 })

  const unidadOptions = unidades.map((u) => ({
    value: String(u.id),
    label: u.nombre ?? `Unidad ${u.id}`,
  }))

  const regimenOptions = opcionesRegimenConsolidado(filtros.tipo)
  // Con una persona elegida, la unidad, el régimen y el lugar no se envían.
  const mandaElServidor = !!filtros.servidorId

  return (
    <Toolbar
      actions={
        <>
          <Button
            variant="light"
            leftSection={<IconSearch size={16} />}
            disabled={!puedeConsultar}
            loading={consultando}
            onClick={onConsultar}
          >
            Consultar
          </Button>
          {/* Los botones de exportar colgaban de un `Group` suelto entre la
              barra y la tabla. El catálogo reserva el `actions` del `Toolbar`
              para esto: «acciones ligadas a la selección o al conjunto
              (exportar, limpiar…)». */}
          {acciones}
        </>
      }
    >
      {/* Desde y Hasta son un solo filtro, un rango: van juntos. */}
      <Group gap="sm" wrap="nowrap" align="flex-end">
        <DatePickerInput
          label="Fecha inicio"
          placeholder="Desde"
          valueFormat="DD/MM/YYYY"
          {...contained}
          value={toDateValue(filtros.fechaInicio)}
          onChange={(d) => onCambiar({ fechaInicio: fromDateValueOrNull(d ?? null) })}
          style={{ minWidth: 150 }}
        />
        <DatePickerInput
          label="Fecha fin"
          placeholder="Hasta"
          valueFormat="DD/MM/YYYY"
          minDate={toDateValue(filtros.fechaInicio) ?? undefined}
          {...contained}
          value={toDateValue(filtros.fechaFin)}
          onChange={(d) => onCambiar({ fechaFin: fromDateValueOrNull(d ?? null) })}
          style={{ minWidth: 150 }}
        />
      </Group>

      <Select
        label="Tipo de permiso"
        data={TIPO_OPCIONES_CONSOLIDADO}
        {...contained}
        value={filtros.tipo}
        onChange={(v) => {
          const tipo = v ?? 'personal'
          // Al dejar enfermedad, Servicios profesionales deja de ser una
          // opción: se suelta en vez de quedar elegido y oculto.
          const sigueValido = filtros.regimen === null
            || opcionesRegimenConsolidado(tipo).some((o) => o.value === filtros.regimen)
          onCambiar({ tipo, ...(sigueValido ? {} : { regimen: null }) })
        }}
        style={{ minWidth: 200 }}
      />

      {/* Opcional: vacío, el informe es de toda la institución; con alguien,
          de esa persona, y las exportaciones lo respetan. */}
      {/* `sm` como el resto de la barra: sin él salía con la altura de un
          formulario de captura (48 px) entre campos de 40. */}
      <BuscarServidorSelect
        label="Servidor (opcional)"
        size="sm"
        value={filtros.servidorId}
        onChange={(id) => onCambiar({ servidorId: id })}
      />

      {/* Incluye las unidades que cuelgan de la elegida: eso lo resuelve el
          backend, porque la tabla solo trae el NOMBRE de la unidad.

          Se deshabilita con un servidor elegido: ahí ya no puede recortar nada
          útil, solo dejar el informe en blanco si no es la suya. */}
      <Select
        label="Unidad administrativa (opcional)"
        placeholder={mandaElServidor ? 'Manda el servidor elegido' : 'Todas'}
        data={unidadOptions}
        searchable
        clearable
        disabled={mandaElServidor}
        {...contained}
        value={mandaElServidor ? null : filtros.unidadId}
        onChange={(v) => onCambiar({ unidadId: v })}
        style={{ minWidth: 240 }}
      />

      {/* El régimen de hoy, el de la ficha del servidor. */}
      <Select
        label="Régimen laboral (opcional)"
        placeholder={mandaElServidor ? 'Manda el servidor elegido' : 'Todos'}
        data={regimenOptions}
        clearable
        disabled={mandaElServidor}
        {...contained}
        value={mandaElServidor ? null : filtros.regimen}
        onChange={(v) => onCambiar({ regimen: v })}
        style={{ minWidth: 200 }}
      />

      {/* El lugar del contrato vigente: quien no lo tiene registrado no sale
          al filtrar por uno. */}
      <Select
        label="Lugar de trabajo (opcional)"
        placeholder={mandaElServidor ? 'Manda el servidor elegido' : 'Todos'}
        data={LUGAR_OPCIONES}
        clearable
        disabled={mandaElServidor}
        {...contained}
        value={mandaElServidor ? null : filtros.lugar}
        onChange={(v) => onCambiar({ lugar: v })}
        style={{ minWidth: 240 }}
      />
    </Toolbar>
  )
}
