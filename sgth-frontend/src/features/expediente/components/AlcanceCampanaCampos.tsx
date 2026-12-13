'use client'

import { Alert, Group, MultiSelect, Radio, Stack, Text } from '@mantine/core'
import { useDebouncedValue } from '@mantine/hooks'
import { IconAlertTriangle, IconUsers } from '@tabler/icons-react'
import { Controller, useWatch, type Control, type FieldErrors } from 'react-hook-form'
import { useTodasUnidades } from '@/features/estructura/hooks/useUnidades'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { plural } from '@/lib/plural'
import { REGIMEN_LABELS, type RegimenServidor } from '@/lib/regimen'
import { useVistaPreviaCampana } from '../hooks/useCampanasDocumentos'
import type { CampanaDocumentosFormData } from '../schemas/campanaDocumentos.schema'

interface Props {
  control: Control<CampanaDocumentosFormData>
  errors: FieldErrors<CampanaDocumentosFormData>
  /** La campaña que se edita, para no cruzarla consigo misma. */
  exceptoId: number | null
  /** Abierta: el alcance ya se le pidió a la gente y no cambia. */
  bloqueado: boolean
}

const OPCIONES_REGIMEN = Object.entries(REGIMEN_LABELS).map(([value, label]) => ({ value, label }))
const esRegimen = (v: string): v is RegimenServidor => v in REGIMEN_LABELS

/**
 * A quién le pide la campaña (diseño, 4.4; D3, D9): a todos, o por unidad, por
 * régimen o por las dos cosas. Una unidad incluye las que dependen de ella
 * (T8). Debajo, a cuántos alcanzaría hoy, cuántos no tienen cuenta en el
 * Portal y si choca con otra campaña (T2).
 */
export function AlcanceCampanaCampos({ control, errors, exceptoId, bloqueado }: Props) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<CampanaDocumentosFormData>()
  const { data: unidades = [] } = useTodasUnidades()
  const [alcance, elegidas, regimenes, tipos, abreEl, cierraEl] = useWatch({
    control,
    name: ['alcance', 'unidades', 'regimenes', 'tipos_documento', 'abre_el', 'cierra_el'],
  })

  const segmentado = alcance === 'segmentado'
  const [consulta] = useDebouncedValue({
    tipos_documento: tipos,
    alcance: { unidades: segmentado ? elegidas : [], regimenes: segmentado ? regimenes : [] },
    abre_el: abreEl,
    cierra_el: cierraEl,
    excepto_id: exceptoId,
  }, 400)
  const sinElegir = segmentado && !elegidas.length && !regimenes.length
  const { data: previa, isFetching } = useVistaPreviaCampana(consulta, !bloqueado && !sinElegir)

  return (
    <Stack gap="md">
      <Controller
        name="alcance"
        control={control}
        render={({ field }) => (
          <Radio.Group label="¿A quién se le pide?" withAsterisk={obligatorio('alcance')} value={field.value}
            onChange={field.onChange}>
            <Group gap="xl" mt="xs">
              <Radio value="todos" label="A todos los servidores" disabled={bloqueado} />
              <Radio value="segmentado" label="A unas unidades o a un régimen" disabled={bloqueado} />
            </Group>
          </Radio.Group>
        )}
      />

      {/* Uno de varios (regla 07): hace falta una unidad o un régimen, y
          ninguno lleva asterisco, porque marcar uno lo haría parecer
          obligatorio por sí solo. Lo dice el aviso de debajo. */}
      {segmentado && (
        <>
          <Controller
            name="unidades"
            control={control}
            render={({ field }) => (
              <MultiSelect
                label="Unidades"
                description="Cada una incluye las que dependen de ella: una dirección trae a sus jefaturas."
                placeholder="Busque una unidad"
                data={unidades.map((u) => ({ value: String(u.id), label: u.nombre ?? '' }))}
                searchable
                clearable
                disabled={bloqueado}
                error={errors.unidades?.message}
                {...contained}
                value={field.value.map(String)}
                onChange={(ids) => field.onChange(ids.map(Number))}
              />
            )}
          />
          <Controller
            name="regimenes"
            control={control}
            render={({ field }) => (
              <MultiSelect
                label="Régimen laboral"
                description="Vacío: cualquier régimen. Con unidades, deben cumplirse las dos cosas."
                placeholder="Cualquiera"
                data={OPCIONES_REGIMEN}
                clearable
                disabled={bloqueado}
                {...contained}
                value={field.value}
                onChange={(valores) => field.onChange(valores.filter(esRegimen))}
              />
            )}
          />
        </>
      )}

      {!bloqueado && sinElegir && (
        <Alert variant="light" color="amber" icon={<IconAlertTriangle size={16} />}>
          <Text size="sm">Elija al menos una unidad o un régimen, o pídala a todos.</Text>
        </Alert>
      )}

      {!bloqueado && !sinElegir && (
        <Alert variant="light" color={previa?.alcanzaria === 0 ? 'amber' : 'ocean'} icon={<IconUsers size={16} />}>
          <Text size="sm">
            {!previa || isFetching
              ? 'Contando a quién alcanzaría…'
              : previa.alcanzaria === 0
                ? 'No alcanzaría a nadie: ningún servidor activo cumple lo elegido.'
                : `Hoy alcanzaría a ${plural(previa.alcanzaria, 'servidor', 'servidores')}.`}
            {previa && previa.sin_cuenta > 0 && !isFetching && (previa.sin_cuenta === 1
              ? ' Uno no tiene cuenta en el Portal: a esa persona le sube el documento Talento Humano.'
              : ` ${previa.sin_cuenta} no tienen cuenta en el Portal: a ellos les sube el documento Talento Humano.`)}
          </Text>
        </Alert>
      )}

      {!bloqueado && previa?.cruces.length ? (
        <Alert variant="light" color="red" icon={<IconAlertTriangle size={16} />}>
          <Text size="sm">
            Se cruza con {previa.cruces.map((c) => `«${c.nombre}»`).join(', ')}, que pide el mismo documento a las
            mismas personas en esas fechas. Cambie las fechas, el alcance o los documentos.
          </Text>
        </Alert>
      ) : null}
    </Stack>
  )
}
