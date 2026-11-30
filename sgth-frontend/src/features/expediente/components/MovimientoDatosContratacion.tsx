'use client'

import { Alert, Select, Switch, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useWatch, type UseFormReturn } from 'react-hook-form'
import { IconInfoCircle } from '@tabler/icons-react'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { useAusenciasTemporales } from '../hooks/useAusenciasTemporales'
import { admiteMarcacion, marcaPorDefecto } from '../utils/nombramiento'
import { TIPO_NOMBRAMIENTO_OPTIONS } from '../utils/tipoNombramientoOptions'
import type { MovimientoFormData } from '../schemas/movimiento.schema'
import { MovimientoSupuestoProvisional } from './MovimientoSupuestoProvisional'
import { formatFecha } from '@/lib/fecha'
import { fromDateValueOrNull, toDateValue } from '@/lib/fecha'

/**
 * Un reemplazo es transitorio por definición: dura lo que dura la ausencia del
 * titular. La misma regla la impone el backend en validarReemplazo().
 */
const NOMBRAMIENTOS_DE_REEMPLAZO = ['servicios_ocasionales', 'servicios_profesionales']

/** Como formatFecha, pero un plazo sin fin se dice con palabras. */
const fechaCorta = (f?: string | null): string => (f ? formatFecha(f) : 'sin fin')

/**
 * Los datos del instrumento que nace con un Ingreso y Vinculación: nombramiento,
 * enlace de reemplazo, número de contrato, plazo y marcación.
 *
 * Solo el ingreso da origen a un contrato. En un traspaso o una comisión estos
 * campos ni se muestran ni se envían —`soloLoQueAplica()` los anula—: no hay
 * instrumento nuevo que numerar.
 */
export function MovimientoDatosContratacion({
  form,
  contratoCivilPara = [],
}: {
  form: UseFormReturn<MovimientoFormData>
  /** Con estos nombramientos el ingreso es del contrato civil (fase 4.2): la ficha médica es opcional. */
  contratoCivilPara?: readonly string[]
}) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<MovimientoFormData>()
  const { control, register, setValue, formState: { errors } } = form

  const nombramiento = useWatch({ control, name: 'tipo_nombramiento_propuesto' })
  const cubreId = useWatch({ control, name: 'cubre_movimiento_id' })

  const puedeCubrir = NOMBRAMIENTOS_DE_REEMPLAZO.includes(nombramiento ?? '')

  // El contrato de servicios ocasionales se pacta con plazo, y hasta el
  // 2026-11-29 no se pedía hasta el último paso: Talento Humano preparaba,
  // suscribía y registraba la acción para toparse con la falta al aprobar el
  // vínculo (hallazgo H11). Espeja TipoNombramiento::exigePlazoAlProponer():
  // Servicios Profesionales lleva plazo igual, pero si se deja vacío toma el
  // 31 de diciembre de su año, así que no detiene el formulario.
  const exigePlazo = nombramiento === 'servicios_ocasionales'

  // Solo las que hoy siguen sin cubrir: ofrecer una ya cubierta serviría solo
  // para que el backend la rechace.
  // Tampoco las jefaturas: se cubren con subrogación o encargo [TH 19].
  const { data: todas = [] } = useAusenciasTemporales({ cubiertas: false })
  const ausencias = todas.filter((a) => !a.es_jefatura)

  const ausenciaOptions = ausencias.map((a) => ({
    value: String(a.id),
    label: `${a.servidor.nombre} — ${a.etiqueta ?? 'Ausencia'} (hasta ${fechaCorta(a.hasta)})`,
  }))

  const ausenciaSel = ausencias.find((a) => a.id === Number(cubreId))
  const marca = admiteMarcacion(nombramiento)
  // El obrero admite marcación pero no se pre-marca: ahí no hay sugerencia
  // que dar y el campo lo dice, en vez de prometerla.
  const sugerida = marcaPorDefecto(nombramiento)

  return (
    <>
      <Controller
        name="tipo_nombramiento_propuesto"
        control={control}
        render={({ field }) => (
          <Select
            label="Tipo de nombramiento"
            withAsterisk={obligatorio('tipo_nombramiento_propuesto')}
            // La autoridad electa no ingresa: empieza su período (fase 4.1).
            data={TIPO_NOMBRAMIENTO_OPTIONS.filter((o) => o.value !== 'eleccion_popular')}
            searchable
            value={field.value ?? null}
            onChange={(v) => {
              field.onChange(v)
              // Al salir de un nombramiento temporal el enlace de reemplazo
              // deja de ser válido.
              if (!NOMBRAMIENTOS_DE_REEMPLAZO.includes(v ?? '')) {
                setValue('cubre_movimiento_id', null)
              }
              /*
              | La marcación se deriva de la modalidad, igual que la ficha de
              | salud en la línea siguiente.
              |
              | Antes aquí solo se forzaba el apagado cuando la modalidad no
              | marca nunca —que hacía falta: el interruptor se pintaba apagado
              | con `checked={admite && …}` pero el valor del formulario
              | seguía en true, viajaba así, y el documento acababa diciendo
              | «Marca asistencia: Sí» en un contrato civil—. Lo que nunca
              | hizo fue **encenderla** donde corresponde, así que un
              | nombramiento permanente abría apagado mientras el texto de
              | ayuda prometía una sugerencia que nadie daba (hallazgo H10).
              */
              setValue('puede_marcar', marcaPorDefecto(v))
              // En el contrato civil la ficha médica es opcional: abre
              // desmarcada, y se puede marcar igual.
              setValue('requiere_dictamen_medico', !contratoCivilPara.includes(v ?? ''))
            }}
            error={errors.tipo_nombramiento_propuesto?.message}
            {...contained}
          />
        )}
      />

      {/* Un reemplazo dura lo que dura la ausencia, así que solo se ofrece con
          nombramiento temporal. La misma regla la impone validarReemplazo(). */}
      {nombramiento === 'nombramiento_provisional' && <MovimientoSupuestoProvisional form={form} />}

      {puedeCubrir && (
        <Controller
          name="cubre_movimiento_id"
          control={control}
          render={({ field }) => (
            <Select
              label="¿Cubre una ausencia temporal?"
              withAsterisk={obligatorio('cubre_movimiento_id')}
              description="Enlaza este ingreso con la comisión o licencia cuyo hueco viene a cubrir. El titular conserva su plaza."
              placeholder={ausenciaOptions.length === 0
                ? 'No hay ausencias sin cubrir'
                : 'Ninguna — es un ingreso ordinario'}
              data={ausenciaOptions}
              disabled={ausenciaOptions.length === 0}
              searchable
              clearable
              value={field.value ? String(field.value) : null}
              onChange={(v) => {
                field.onChange(v ? Number(v) : null)

                // El suplente entra a la plaza del ausente, no a otra.
                const sel = ausencias.find((a) => String(a.id) === v)
                if (sel?.unidad_id) setValue('unidad_destino_id', sel.unidad_id)
                if (sel?.puesto_id) setValue('puesto_destino_id', sel.puesto_id)
              }}
              {...contained}
            />
          )}
        />
      )}

      {ausenciaSel && (
        <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />}>
          Reemplaza a <strong>{ausenciaSel.servidor.nombre}</strong> en{' '}
          {ausenciaSel.puesto ?? 'su puesto'}. El contrato no puede
          pasar del {fechaCorta(ausenciaSel.hasta)}, que es cuando regresa.
        </Alert>
      )}

      <TextInput
        label="Número de contrato"
        withAsterisk={obligatorio('numero_contrato')}
        placeholder="Ej: CT-2026-0099"
        error={errors.numero_contrato?.message}
        {...contained}
        {...register('numero_contrato')}
      />

      <Controller
        name="fecha_fin_propuesta"
        control={control}
        render={({ field }) => (
          <DatePickerInput
            label="Fecha de término del contrato"
            withAsterisk={obligatorio('fecha_fin_propuesta')}
            description={exigePlazo
              ? 'El contrato de servicios ocasionales se pacta con plazo: indique hasta cuándo va.'
              : 'Servicios Profesionales toma el 31 de diciembre de su año si se deja vacío.'}
            valueFormat="DD/MM/YYYY"
            clearable
            value={toDateValue(field.value)}
            onChange={(d) => field.onChange(fromDateValueOrNull(d))}
            error={errors.fecha_fin_propuesta?.message}
            {...contained}
          />
        )}
      />

      <Controller
        name="puede_marcar"
        control={control}
        render={({ field }) => (
          // Servicios profesionales, libre nombramiento y elección popular no
          // marcan nunca: el interruptor se apaga y se bloquea, y el backend
          // fuerza el valor igualmente.
          <Switch
            label="Marcación biométrica"
            description={!marca
              ? 'Esta modalidad no marca biométrico.'
              : sugerida
                ? 'Sugerida según el nombramiento; ajústela si este caso es distinto.'
                : 'En el Código del Trabajo unos marcan y otros no: decídalo en este caso.'}
            checked={marca && !!field.value}
            disabled={!marca}
            onChange={(e) => field.onChange(e.currentTarget.checked)}
          />
        )}
      />
    </>
  )
}
