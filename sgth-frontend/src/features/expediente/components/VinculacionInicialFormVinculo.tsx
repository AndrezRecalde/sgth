'use client'

import { Alert, Grid, NumberInput, Select, Switch, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useFormContext, useWatch } from 'react-hook-form'
import { IconInfoCircle } from '@tabler/icons-react'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { useTodasUnidades } from '@/features/estructura/hooks/useUnidades'
import { usePuestosDeUnidad } from '@/features/estructura/hooks/usePuestosDeUnidad'
import { TIPO_NOMBRAMIENTO_OPTIONS } from '../utils/tipoNombramientoOptions'
import { admiteMarcacion, marcaPorDefecto, esLosep, remuneracionEsHeredada } from '../utils/nombramiento'
import type { VinculacionInicialFormData } from '../schemas/vinculacionInicial.schema'
import type { UnidadConRelaciones } from '@/types/api'
import { toDateValue, fromDateValue, fromDateValueOrNull } from '@/lib/fecha'

const CON_PLAZO = ['servicios_ocasionales', 'servicios_profesionales', 'eleccion_popular']

/**
 * Contrato vigente del servidor que se está migrando. Es el paso que distingue
 * esta vía del alta ordinaria: aquí el vínculo nace junto con la ficha, sin
 * Acción de Personal, porque el acto ocurrió en papel antes del sistema.
 */
export function VinculacionInicialFormVinculo() {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<VinculacionInicialFormData>()
  const { control, setValue, resetField, formState: { errors } } = useFormContext<VinculacionInicialFormData>()

  const nombramiento = useWatch({ control, name: 'vinculo.tipo_nombramiento' })
  const unidadId     = useWatch({ control, name: 'vinculo.unidad_administrativa_id' })
  const puestoId     = useWatch({ control, name: 'vinculo.puesto_id' })

  const { data: unidadesRaw } = useTodasUnidades({ nivel: 2 })
  const unidades = (unidadesRaw ?? []) as UnidadConRelaciones[]

  const {
    puestos, descripcion, avisoDelTipo, searchValue, onSearchChange,
    // Solo los puestos que admite la modalidad (P9): la carga inicial no
    // registra reemplazos.
  } = usePuestosDeUnidad(unidadId, { seleccionadoId: puestoId, modalidad: nombramiento })

  const puestoSel = puestos.find((p) => p.id === Number(puestoId))
  const rmuPuesto = puestoSel?.rmu ? Number(puestoSel.rmu) : null
  const rmuHeredada = remuneracionEsHeredada(nombramiento, rmuPuesto)
  const llevaPlazo = CON_PLAZO.includes(nombramiento ?? '')
  const esAutoridad = nombramiento === 'eleccion_popular'

  const errVinculo = errors.vinculo

  return (
    <Grid>
      <Grid.Col span={12}>
        <Alert variant="light" color="amber" icon={<IconInfoCircle size={16} />}>
          Este vínculo se registrará <strong>sin Acción de Personal</strong>, porque
          el acto administrativo ya ocurrió en papel. Quedará marcado como carga
          inicial. Todo lo que pase después —traspasos, comisiones, cesaciones—
          seguirá el flujo normal.
        </Alert>
      </Grid.Col>

      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="vinculo.tipo_nombramiento"
          control={control}
          render={({ field }) => (
            <Select
              label="Modalidad de vinculación"
              withAsterisk={obligatorio('vinculo.tipo_nombramiento')}
              placeholder="Seleccionar"
              data={TIPO_NOMBRAMIENTO_OPTIONS}
              searchable
              value={field.value ?? null}
              onChange={(v) => {
                field.onChange(v)
                // La marcación sigue a la modalidad, con la regla de Talento
                // Humano. El formulario abre en permanente, que marca, y al
                // cambiar a obrero se quedaba encendida: el backend solo la
                // fuerza en las tres que no marcan nunca, así que un obrero
                // entraba pre-marcado contra la regla (hallazgo H10).
                setValue('vinculo.puede_marcar', marcaPorDefecto(v))
              }}
              error={errVinculo?.tipo_nombramiento?.message}
              {...contained}
            />
          )}
        />
      </Grid.Col>

      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="vinculo.unidad_administrativa_id"
          control={control}
          render={({ field }) => (
            <Select
              label="Unidad administrativa"
              withAsterisk={obligatorio('vinculo.unidad_administrativa_id')}
              placeholder="Seleccionar"
              data={unidades.map((u) => ({ value: String(u.id), label: u.nombre ?? `Unidad ${u.id}` }))}
              searchable
              value={field.value ? String(field.value) : null}
              onChange={(v) => {
                field.onChange(v ? Number(v) : null)
                resetField('vinculo.puesto_id')
              }}
              error={errVinculo?.unidad_administrativa_id?.message}
              {...contained}
            />
          )}
        />
      </Grid.Col>

      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="vinculo.puesto_id"
          control={control}
          render={({ field }) => (
            <Select
              label="Puesto"
              withAsterisk={obligatorio('vinculo.puesto_id')}
              description={descripcion}
              placeholder={unidadId ? 'Seleccionar' : 'Elija primero la unidad'}
              data={puestos.map((p) => ({ value: String(p.id), label: p.cargo?.nombre ?? `Puesto ${p.id}` }))}
              searchable
              searchValue={searchValue}
              onSearchChange={onSearchChange}
              disabled={!unidadId}
              value={field.value ? String(field.value) : null}
              onChange={(v) => {
                field.onChange(v ? Number(v) : null)
                const sel = puestos.find((p) => String(p.id) === v)
                if (sel?.rmu) setValue('vinculo.remuneracion', Number(sel.rmu))
              }}
              error={errVinculo?.puesto_id?.message ?? avisoDelTipo}
              {...contained}
            />
          )}
        />
      </Grid.Col>

      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="vinculo.remuneracion"
          control={control}
          render={({ field }) => (
            <NumberInput
              label="Remuneración vigente (R.M.U.)"
              withAsterisk={obligatorio('vinculo.remuneracion')}
              description={rmuHeredada
                ? 'Fijada por el grupo ocupacional del puesto. No se edita en régimen LOSEP.'
                : esLosep(nombramiento)
                  ? 'Este puesto no tiene grupo ocupacional: ingrese el monto del rol de pagos.'
                  : 'La del rol de pagos vigente. En este régimen se pacta en el contrato.'}
              placeholder="0.00"
              min={0}
              decimalScale={2}
              readOnly={rmuHeredada}
              value={field.value ?? ''}
              onChange={(v) => {
                const n = typeof v === 'number' ? v : parseFloat(String(v))
                field.onChange(Number.isFinite(n) ? n : undefined)
              }}
              error={errVinculo?.remuneracion?.message}
              {...contained}
            />
          )}
        />
      </Grid.Col>

      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="vinculo.fecha_inicio"
          control={control}
          render={({ field }) => (
            <DatePickerInput
              label="Inicio del contrato vigente"
              withAsterisk={obligatorio('vinculo.fecha_inicio')}
              description="La del contrato o nombramiento actual, no la del primer ingreso."
              valueFormat="DD/MM/YYYY"
              maxDate={new Date()}
              value={toDateValue(field.value)}
              onChange={(d) => field.onChange(fromDateValue(d))}
              error={errVinculo?.fecha_inicio?.message}
              {...contained}
            />
          )}
        />
      </Grid.Col>

      <Grid.Col span={{ base: 12, sm: 6 }}>
        {llevaPlazo ? (
          <Controller
            name="vinculo.fecha_fin"
            control={control}
            render={({ field }) => (
              <DatePickerInput
                label={esAutoridad ? 'Fin del período' : 'Término del contrato'}
                withAsterisk={obligatorio('vinculo.fecha_fin')}
                description={esAutoridad
                  ? 'El de la credencial del CNE: ese día el vínculo se cierra solo.'
                  : 'Servicios Profesionales toma el 31 de diciembre de su año si se deja vacío.'}
                valueFormat="DD/MM/YYYY"
                clearable={!esAutoridad}
                value={toDateValue(field.value)}
                onChange={(d) => field.onChange(fromDateValueOrNull(d))}
                error={errVinculo?.fecha_fin?.message}
                {...contained}
              />
            )}
          />
        ) : (
          <TextInput
            label="Término del contrato"
            description="Esta modalidad no lleva plazo."
            value="Sin plazo"
            readOnly
            {...contained}
          />
        )}
      </Grid.Col>

      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="vinculo.numero_contrato"
          control={control}
          render={({ field }) => (
            <TextInput
              label="N.º de contrato o acción"
              withAsterisk={obligatorio('vinculo.numero_contrato')}
              placeholder="Opcional — si consta en el expediente físico"
              value={field.value ?? ''}
              onChange={(e) => field.onChange(e.currentTarget.value)}
              {...contained}
            />
          )}
        />
      </Grid.Col>

      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="vinculo.resolucion_numero"
          control={control}
          render={({ field }) => (
            <TextInput
              label="N.º de resolución"
              withAsterisk={obligatorio('vinculo.resolucion_numero')}
              placeholder="Opcional"
              value={field.value ?? ''}
              onChange={(e) => field.onChange(e.currentTarget.value)}
              {...contained}
            />
          )}
        />
      </Grid.Col>

      <Grid.Col span={12}>
        <Controller
          name="vinculo.puede_marcar"
          control={control}
          render={({ field }) => {
            // Servicios profesionales, libre nombramiento y elección popular no
            // marcan nunca; el backend lo fuerza igual.
            const admite = admiteMarcacion(nombramiento)

            return (
              <Switch
                label="Marcación biométrica"
                description={admite
                  ? 'Define si la persona entra al control de asistencia.'
                  : 'Esta modalidad no marca biométrico.'}
                checked={admite && !!field.value}
                disabled={!admite}
                onChange={(e) => field.onChange(e.currentTarget.checked)}
              />
            )
          }}
        />
      </Grid.Col>
    </Grid>
  )
}
