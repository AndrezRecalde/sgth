'use client'

import { Grid, Select, Stack, Switch, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { fromDateValue, hoyIso, toDateValue } from '@/lib/fecha'
import { useProponerDescanso, useRegistrarDia } from '../hooks/useFeriados'
import type { CalendarioDeFeriados } from '../services/feriadoService'
import { noSirveDeDescanso } from '../utils/feriados'
import { AvisoDeTramites } from './AvisoDeTramites'
import { diaNoLaborableSchema, type DiaNoLaborableFormData } from './feriado.schema'

const TIPOS = [
  { value: 'local', label: 'Feriado local' },
  { value: 'suspension', label: 'Suspensión de jornada' },
]

const CAMPOS = ['tipo', 'nombre', 'fecha', 'descanso', 'se_repite', 'norma'] as const

interface Props {
  opened: boolean
  onClose: () => void
  calendario: CalendarioDeFeriados
}

/**
 * Registrar un feriado local o una suspensión de la jornada
 * (docs/diseno-feriados.md, 4.2). Al elegir la fecha del local se propone el
 * descanso con la regla de la ley, y se puede cambiar.
 */
export function RegistrarDiaModal({ opened, onClose, calendario }: Props) {
  // Se monta al abrir: arranca en blanco sin resetear desde un efecto.
  return opened ? <Formulario onClose={onClose} calendario={calendario} /> : null
}

function Formulario({ onClose, calendario }: Omit<Props, 'opened'>) {
  const { anio, dias } = calendario
  const contained = useContainedInput()
  const registrar = useRegistrarDia(anio)
  const proponerDescanso = useProponerDescanso()

  const { control, register, handleSubmit, setValue, getValues, setError, formState: { errors } } = useForm<DiaNoLaborableFormData>({
    resolver: zodResolver(diaNoLaborableSchema),
    defaultValues: { tipo: 'local', nombre: '', fecha: '', descanso: '', se_repite: false, norma: '' },
  })
  const { obligatorio } = useCamposObligatorios(diaNoLaborableSchema, control)
  const [tipo, fecha, descanso] = useWatch({ control, name: ['tipo', 'fecha', 'descanso'] })
  const esLocal = tipo === 'local'

  const ocupado = noSirveDeDescanso(dias)
  const feriados = new Set(dias.filter((d) => d.tipo !== 'suspension').map((d) => d.fecha))
  const mesInicial = hoyIso().startsWith(String(anio)) ? hoyIso() : `${anio}-01-01`

  const elegirFecha = async (nueva: string) => {
    setValue('fecha', nueva, { shouldValidate: true })
    setValue('descanso', '')
    if (!nueva) return
    const propuesto = await proponerDescanso(nueva)
    // Si mientras tanto se eligió otra fecha, esta respuesta ya no vale.
    if (propuesto && getValues('fecha') === nueva && !getValues('descanso')) {
      setValue('descanso', propuesto, { shouldValidate: true })
    }
  }

  const guardar = async (v: DiaNoLaborableFormData) => {
    try {
      await registrar.mutateAsync({
        tipo: v.tipo,
        nombre: v.nombre,
        fecha: v.fecha,
        descanso: v.tipo === 'local' ? v.descanso : null,
        se_repite: v.tipo === 'local' && v.se_repite,
        norma: v.norma || null,
      })
      onClose()
    } catch (error) {
      const campos = erroresDeCampo(error)
      for (const campo of CAMPOS) {
        if (campos?.[campo]) setError(campo, { type: 'server', message: campos[campo] })
      }
    }
  }

  return (
    <FormModal
      opened
      onClose={onClose}
      title={`Registrar día no laborable de ${anio}`}
      onSubmit={handleSubmit(guardar)}
      submitLabel="Registrar día"
      submitting={registrar.isPending}
    >
      <Stack gap="sm">
        <Grid>
          <Grid.Col span={{ base: 12, sm: 5 }}>
            <Controller
              name="tipo"
              control={control}
              render={({ field }) => (
                <Select
                  label="Tipo"
                  data={TIPOS}
                  allowDeselect={false}
                  withAsterisk={obligatorio('tipo')}
                  error={errors.tipo?.message}
                  {...contained}
                  value={field.value}
                  onChange={field.onChange}
                />
              )}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 7 }}>
            <TextInput
              label="Nombre"
              placeholder={esLocal ? 'Ej.: Cantonización de Atacames' : 'Ej.: Suspensión de la jornada laboral'}
              withAsterisk={obligatorio('nombre')}
              error={errors.nombre?.message}
              {...contained}
              {...register('nombre')}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: esLocal ? 6 : 12 }}>
            <Controller
              name="fecha"
              control={control}
              render={({ field }) => (
                <DatePickerInput
                  label="Fecha"
                  placeholder="Seleccionar fecha"
                  valueFormat="DD/MM/YYYY"
                  minDate={`${anio}-01-01`}
                  maxDate={`${anio}-12-31`}
                  defaultDate={mesInicial}
                  excludeDate={(d) => (esLocal ? feriados.has(d) : ocupado(d))}
                  withAsterisk={obligatorio('fecha')}
                  error={errors.fecha?.message}
                  {...contained}
                  value={toDateValue(field.value)}
                  onChange={(d) => { void elegirFecha(fromDateValue(d)) }}
                />
              )}
            />
          </Grid.Col>
          {esLocal && (
            <Grid.Col span={{ base: 12, sm: 6 }}>
              <Controller
                name="descanso"
                control={control}
                render={({ field }) => (
                  <DatePickerInput
                    label="Se descansa el"
                    placeholder={fecha ? 'Seleccionar día' : 'Se propone al elegir la fecha'}
                    valueFormat="dddd DD/MM/YYYY"
                    defaultDate={fecha || mesInicial}
                    excludeDate={ocupado}
                    disabled={!fecha}
                    withAsterisk={obligatorio('descanso')}
                    error={errors.descanso?.message}
                    {...contained}
                    value={toDateValue(field.value)}
                    onChange={(d) => field.onChange(fromDateValue(d))}
                  />
                )}
              />
            </Grid.Col>
          )}
        </Grid>

        <TextInput
          label="Norma"
          placeholder={esLocal ? 'Opcional: la ordenanza o la resolución' : 'El decreto o la resolución que la dispone'}
          withAsterisk={obligatorio('norma')}
          error={errors.norma?.message}
          {...contained}
          {...register('norma')}
        />

        {esLocal && (
          <Controller
            name="se_repite"
            control={control}
            render={({ field }) => (
              <Switch
                label="Se repite cada año"
                description="También se propondrá en los años siguientes, con el descanso que mande la ley."
                checked={field.value}
                onChange={(e) => field.onChange(e.currentTarget.checked)}
              />
            )}
          />
        )}

        <AvisoDeTramites fecha={esLocal ? descanso : fecha} />
      </Stack>
    </FormModal>
  )
}
