'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { Button, Group, Paper, Stack, Stepper } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormProvider, useForm, useWatch, type FieldErrors } from 'react-hook-form'
import { PageHeader, PageShell } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { BuscarEstudiante } from '@/features/pasantias/components/BuscarEstudiante'
import { CamposEquidad } from '@/features/pasantias/components/CamposEquidad'
import { CamposEstudiante } from '@/features/pasantias/components/CamposEstudiante'
import { CamposJornada } from '@/features/pasantias/components/CamposJornada'
import { CamposPractica } from '@/features/pasantias/components/CamposPractica'
import { useRegistrarPasantia } from '@/features/pasantias/hooks/usePasantias'
import { registroSchema, type RegistroFormData } from '@/features/pasantias/schemas/pasantia.schema'
import type { PasanteEncontrado } from '@/features/pasantias/services/tiposPasantia'
import { ESTUDIANTE_VACIO } from '@/features/pasantias/utils/formulario'
import { CAMPOS_PRACTICA, CAMPOS_REGISTRO, pasoConError } from '@/features/pasantias/utils/pasosRegistro'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { hoyIso } from '@/lib/fecha'

const ULTIMO_PASO = 2

/**
 * El registro de una pasantía, en tres pasos (docs/diseno-pasantias.md, 6.4).
 * Talento Humano lo hace al llegar el oficio de la institución educativa. Los
 * documentos se suben después, en la ficha.
 */
export function RegistroPasantiaView() {
  const router = useRouter()
  const registrar = useRegistrarPasantia()
  const [paso, setPaso] = useState(0)
  const [encontrado, setEncontrado] = useState<PasanteEncontrado | null>(null)
  // Aquí y no en la búsqueda, para que sobreviva al ir y volver entre pasos.
  const [cargadoDe, setCargadoDe] = useState<number | null>(null)

  const form = useForm<RegistroFormData>({
    resolver: zodResolver(registroSchema),
    defaultValues: {
      pasante: ESTUDIANTE_VACIO,
      convenio_id: null,
      dias_jornada: [1, 2, 3, 4, 5],
      hora_entrada: '08:00',
      hora_salida: '14:00',
      actividades_planificadas: '',
    },
  })
  const { contexto } = useCamposObligatorios(registroSchema, form.control)
  const fechaInicio = useWatch({ control: form.control, name: 'fecha_inicio' })

  // Sin buscar el documento no se sigue, ni con el de un servidor con vínculo.
  const puedeSeguirDelEstudiante = Boolean(encontrado && !encontrado.servidor)

  const siguiente = async () => {
    const campos = paso === 0 ? (['pasante'] as const) : CAMPOS_PRACTICA
    if (await form.trigger(campos)) setPaso((p) => p + 1)
  }

  const irAlError = (errors: FieldErrors<RegistroFormData>) => {
    const conError = pasoConError(Object.keys(errors))
    if (conError !== null) setPaso(conError)
  }

  const enviar = (v: RegistroFormData) => {
    const { pasante, ...practica } = v

    return registrar
      .mutateAsync({ pasante, practica })
      .then((pasantia) => router.push(ROUTES.SGTH.PASANTIA(pasantia.id)))
      .catch((e) => {
        erroresAlFormulario(e, form.setError, CAMPOS_REGISTRO, 'No se pudo registrar la pasantía')
        const conError = pasoConError(Object.keys(erroresDeCampo(e) ?? {}))
        if (conError !== null) setPaso(conError)
      })
  }

  return (
    <PageShell>
      <PageHeader
        title="Registrar pasantía"
        description="El estudiante, la institución que lo envía y su práctica en el GADPE."
        backHref={ROUTES.SGTH.PASANTIAS}
        backLabel="Pasantías"
      />

      <Paper withBorder p="lg" radius="md">
        <Stepper active={paso} onStepClick={setPaso} allowNextStepsSelect={false} size="sm" mb="lg">
          <Stepper.Step label="Estudiante" description="Documento y datos" />
          <Stepper.Step label="Práctica" description="Institución y oficio" />
          <Stepper.Step label="En el GADPE" description="Unidad, fechas y horario" />
        </Stepper>

        <FormProvider {...form}>
          <CamposObligatorios value={contexto}>
            <form onSubmit={form.handleSubmit(enviar, irAlError)} noValidate>
              <Stack gap="md">
                {paso === 0 && (
                  <>
                    <BuscarEstudiante
                      encontrado={encontrado}
                      onEncontrado={setEncontrado}
                      cargadoDe={cargadoDe}
                      onCargado={setCargadoDe}
                    />
                    {puedeSeguirDelEstudiante && (
                      <>
                        <CamposEstudiante />
                        <CamposEquidad fechaInicio={fechaInicio || hoyIso()} primerInicio={encontrado?.pasante?.primer_inicio} />
                      </>
                    )}
                  </>
                )}
                {paso === 1 && <CamposPractica />}
                {paso === 2 && <CamposJornada />}

                <Group justify="space-between" mt="md">
                  <Button variant="default" onClick={() => (paso === 0 ? router.push(ROUTES.SGTH.PASANTIAS) : setPaso(paso - 1))}>
                    {paso === 0 ? 'Cancelar' : 'Atrás'}
                  </Button>
                  {/* Claves distintas: si React reusara el botón, el clic en «Siguiente»
                      terminaría como envío, porque el paso cambia antes de que el
                      navegador resuelva el clic y el botón ya sería `submit`. */}
                  {paso < ULTIMO_PASO ? (
                    <Button key="siguiente" onClick={siguiente} disabled={paso === 0 && !puedeSeguirDelEstudiante}>Siguiente</Button>
                  ) : (
                    <Button key="registrar" type="submit" loading={registrar.isPending}>Registrar pasantía</Button>
                  )}
                </Group>
              </Stack>
            </form>
          </CamposObligatorios>
        </FormProvider>
      </Paper>
    </PageShell>
  )
}
