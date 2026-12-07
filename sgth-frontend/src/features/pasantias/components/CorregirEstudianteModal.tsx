'use client'

import { Stack } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormProvider, useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { useCorregirPasante } from '../hooks/usePasantias'
import { corregirEstudianteSchema, type CorregirEstudianteFormData } from '../schemas/pasantia.schema'
import type { Pasantia } from '../services/tiposPasantia'
import { CAMPOS_ESTUDIANTE } from '../utils/pasosRegistro'
import { datosDelEstudiante } from '../utils/formulario'
import { CamposEquidad } from './CamposEquidad'
import { CamposEstudiante } from './CamposEstudiante'

/**
 * Corrige los datos del estudiante. Sirven para todas sus pasantías; el
 * documento no cambia: con otro documento es otra persona.
 */
export function CorregirEstudianteModal({ pasantia, onClose }: { pasantia: Pasantia; onClose: () => void }) {
  const corregir = useCorregirPasante(pasantia.id)
  const form = useForm<CorregirEstudianteFormData>({
    resolver: zodResolver(corregirEstudianteSchema),
    defaultValues: { pasante: datosDelEstudiante(pasantia.pasante) },
  })
  const { contexto } = useCamposObligatorios(corregirEstudianteSchema, form.control)

  const enviar = ({ pasante }: CorregirEstudianteFormData) => {
    const { tipo_documento: _tipo, numero_documento: _numero, ...datos } = pasante

    return corregir
      .mutateAsync({ id: pasantia.pasante.id, pasante: datos })
      .then(onClose)
      .catch((e) => erroresAlFormulario(e, form.setError, CAMPOS_ESTUDIANTE, 'No se pudieron corregir los datos'))
  }

  return (
    <FormModal
      opened
      onClose={onClose}
      title={`Corregir datos de ${pasantia.pasante.nombre_completo}`}
      onSubmit={form.handleSubmit(enviar)}
      submitLabel="Guardar cambios"
      submitting={corregir.isPending}
      size="lg"
    >
      <FormProvider {...form}>
        <CamposObligatorios value={contexto}>
          <Stack gap="md">
            <CamposEstudiante />
            <CamposEquidad fechaInicio={pasantia.fecha_inicio} primerInicio={pasantia.pasante.primer_inicio} />
          </Stack>
        </CamposObligatorios>
      </FormProvider>
    </FormModal>
  )
}
