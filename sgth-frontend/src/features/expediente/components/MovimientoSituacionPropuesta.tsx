'use client'

import { NumberInput, Select, Stack } from '@mantine/core'
import { Controller, useWatch, type UseFormReturn } from 'react-hook-form'
import { SectionHeading } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { useTodasUnidades } from '@/features/estructura/hooks/useUnidades'
import { usePuestosDeUnidad } from '@/features/estructura/hooks/usePuestosDeUnidad'
import { SelectPartidaPresupuestaria } from '@/features/estructura/components/SelectPartidaPresupuestaria'
import { esLosep, remuneracionEsHeredada } from '../utils/nombramiento'
import type { MovimientoFormData } from '../schemas/movimiento.schema'
import { opcionesLugarDeTrabajo } from '../utils/lugaresDeTrabajo'
import { BloqueDetalle } from './BloqueDetalle'
import { MovimientoDatosContratacion } from './MovimientoDatosContratacion'
import { numeroDe } from '@/lib/numero'

interface Props {
  form: UseFormReturn<MovimientoFormData>
  /** El ingreso crea el vínculo, así que suma los datos de la contratación. */
  esIngreso: boolean
  /** Nombramiento del vínculo VIGENTE del servidor, si lo tiene. */
  tipoNombramiento?: string | null
  /** Lo que la clase dice de la R.M.U., si tiene regla propia: el ascenso (fase 3.3). */
  notaRmu?: string
  /** Con estos nombramientos el ingreso es del contrato civil (fase 4.2). */
  contratoCivilPara?: readonly string[]
}

/**
 * La columna derecha del documento: dónde queda el servidor después del acto.
 *
 * La piden el ingreso —que es donde nace el vínculo— y las acciones que
 * reubican: el traspaso y la prestación de servicios. Una cesación no propone
 * nada y una comisión deja al servidor en su puesto, así que ahí este bloque no
 * se monta.
 */
export function MovimientoSituacionPropuesta({ form, esIngreso, tipoNombramiento, notaRmu, contratoCivilPara }: Props) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<MovimientoFormData>()
  const { control, setValue, formState: { errors } } = form

  const unidadDestinoId = useWatch({ control, name: 'unidad_destino_id' })
  const puestoDestinoId = useWatch({ control, name: 'puesto_destino_id' })
  const nombramiento = useWatch({ control, name: 'tipo_nombramiento_propuesto' })
  const cubreId = useWatch({ control, name: 'cubre_movimiento_id' })

  const { data: unidades = [] } = useTodasUnidades({ nivel: 2 })

  /**
   * Qué régimen decide si la R.M.U. se hereda o se teclea.
   *
   * En un ingreso es el nombramiento PROPUESTO: es el régimen que va a tener el
   * vínculo que nace, y quien ingresa no tiene ninguno vigente del que sacarlo.
   * Antes se usaba el del vínculo vigente también aquí, y como en un ingreso
   * llega vacío, `esLosep(undefined)` daba true: el campo salía en solo lectura
   * diciendo «No se edita en régimen LOSEP» en todo ingreso, incluidos los de
   * Código del Trabajo y Servicios Profesionales, que son justo los dos casos en
   * que la remuneración se negocia en el contrato.
   *
   * En un traspaso o una prestación de servicios sigue siendo el vigente: esas
   * acciones no cambian de nombramiento, reubican dentro del que ya tiene.
   */
  const regimenDeLaRmu = esIngreso ? nombramiento : tipoNombramiento

  // Solo los puestos que admite esa misma modalidad (P9). El reemplazo entra
  // al puesto del ausente, que `MovimientoDatosContratacion` ya preselecciona.
  const {
    puestos, descripcion, avisoDelTipo, searchValue, onSearchChange,
  } = usePuestosDeUnidad(unidadDestinoId, {
    seleccionadoId: puestoDestinoId, modalidad: regimenDeLaRmu, esReemplazo: Boolean(cubreId),
  })

  const puestoDestino = puestos.find((p) => p.id === Number(puestoDestinoId))
  const rmuHeredada = remuneracionEsHeredada(
    regimenDeLaRmu,
    puestoDestino?.rmu != null ? Number(puestoDestino.rmu) : null,
  )

  const descripcionRmu = notaRmu ?? (rmuHeredada
    ? 'Fijada por el grupo ocupacional del puesto destino. No se edita en régimen LOSEP.'
    : esIngreso && !nombramiento
      ? 'Elija primero el tipo de nombramiento: de él depende si la remuneración se hereda del puesto o se pacta.'
      : esLosep(regimenDeLaRmu)
        ? (puestoDestinoId
          ? 'Este puesto no tiene grupo ocupacional asignado, así que no hay monto que heredar: ingréselo a mano.'
          : 'Elija el puesto destino para heredar la remuneración de su grupo ocupacional.')
        : 'Se pacta en el contrato: este régimen no toma la remuneración del puesto.')

  return (
    <BloqueDetalle>
      <SectionHeading title="Situación propuesta" mb="xs" />
      <Stack gap="xs">
        <Controller
          name="unidad_destino_id"
          control={control}
          render={({ field }) => (
            <Select
              label="Unidad administrativa"
              withAsterisk={obligatorio('unidad_destino_id')}
              allowDeselect={!obligatorio('unidad_destino_id')}
              placeholder="Seleccionar"
              data={unidades.map((u) => ({
                value: String(u.id), label: u.nombre ?? `Unidad ${u.id}`,
              }))}
              searchable
              value={field.value ? String(field.value) : null}
              onChange={(v) => {
                field.onChange(v ? Number(v) : null)
                setValue('puesto_destino_id', null)
              }}
              error={errors.unidad_destino_id?.message}
              {...contained}
            />
          )}
        />

        <Controller
          name="puesto_destino_id"
          control={control}
          render={({ field }) => (
            <Select
              label="Puesto"
              withAsterisk={obligatorio('puesto_destino_id')}
              allowDeselect={!obligatorio('puesto_destino_id')}
              // El listado pide 100 por página, y si la unidad tuviera más se
              // recortaba en silencio: el puesto que falta era indistinguible
              // de uno que no existe. Ya no es un callejón — lo que se teclea
              // viaja como `search` al servidor.
              description={descripcion}
              placeholder={unidadDestinoId ? 'Seleccionar' : 'Elija primero la unidad'}
              data={puestos.map((p) => ({
                value: String(p.id), label: p.cargo?.nombre ?? `Puesto ${p.id}`,
              }))}
              searchable
              searchValue={searchValue}
              onSearchChange={onSearchChange}
              disabled={!unidadDestinoId}
              value={field.value ? String(field.value) : null}
              onChange={(v) => {
                field.onChange(v ? Number(v) : null)
                const sel = puestos.find((p) => p.id === Number(v))
                // La R.M.U. del puesto, solo donde se hereda: en el Código del
                // Trabajo y los servicios profesionales se pacta, y la nota lo
                // decía mientras el campo se llenaba con la del grupo (T9).
                if (sel?.rmu && esLosep(regimenDeLaRmu)) setValue('remuneracion_propuesta', Number(sel.rmu))
                // La partida del puesto es la sugerencia, no una imposición: el
                // campo queda editable porque Talento Humano puede respaldar el
                // vínculo con otra.
                if (sel?.partida_presupuestaria_id != null) {
                  setValue(
                    'partida_presupuestaria_id',
                    Number(sel.partida_presupuestaria_id),
                  )
                }
              }}
              error={errors.puesto_destino_id?.message ?? avisoDelTipo}
              {...contained}
            />
          )}
        />

        {/* La institución tiene tres lugares y nada más (TH, 2026-09-29). Era
            texto libre, y lo que se escribiera ahí salía impreso en el
            documento: «Esmeraldas» es lo que quedó guardado de esa época.
            Obligatorio desde la observación O2: este bloque solo lo montan
            los actos que llevan a la persona a un sitio. */}
        <Controller
          name="lugar_trabajo"
          control={control}
          render={({ field }) => (
            <Select
              label="Lugar de trabajo"
              withAsterisk={obligatorio('lugar_trabajo')}
              allowDeselect={!obligatorio('lugar_trabajo')}
              placeholder="Seleccionar"
              data={opcionesLugarDeTrabajo(field.value)}
              searchable
              value={field.value || null}
              onChange={(v) => field.onChange(v ?? '')}
              error={errors.lugar_trabajo?.message}
              {...contained}
            />
          )}
        />

        <Controller
          name="remuneracion_propuesta"
          control={control}
          render={({ field }) => (
            <NumberInput
              hideControls
              label="R.M.U. propuesta"
              withAsterisk={obligatorio('remuneracion_propuesta')}
              description={descripcionRmu}
              placeholder="0.00"
              min={0}
              decimalScale={2}
              readOnly={rmuHeredada}
              error={errors.remuneracion_propuesta?.message}
              value={field.value ?? ''}
              onChange={(v) => field.onChange(numeroDe(v) ?? null)}
              {...contained}
            />
          )}
        />

        <Controller
          name="partida_presupuestaria_id"
          control={control}
          render={({ field }) => (
            <SelectPartidaPresupuestaria
            required={obligatorio('partida_presupuestaria_id')}
              value={field.value}
              onChange={field.onChange}
              // La partida la decide la modalidad, no el puesto: un ocasional y
              // un permanente sobre la misma plaza se imputan distinto. Se pasa
              // el mismo régimen que manda en la R.M.U. —el propuesto en un
              // ingreso, el vigente cuando solo se reubica—, y no
              // `tipo_nombramiento_propuesto` a secas: fuera del ingreso llega
              // vacío, y el selector caía al catálogo completo justo donde la
              // modalidad más distingue (un provisional, un ocasional y un
              // profesional se imputan a partidas distintas).
              modalidad={regimenDeLaRmu}
            />
          )}
        />

        {esIngreso && <MovimientoDatosContratacion form={form} contratoCivilPara={contratoCivilPara} />}
      </Stack>
    </BloqueDetalle>
  )
}
