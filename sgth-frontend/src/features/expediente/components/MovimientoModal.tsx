'use client'

import React from 'react'
import { Alert, Button, Grid, Stack, Stepper } from '@mantine/core'
import { DataState, ModalFooter, SgthModal } from '@/components/ui'
import { useForm, useWatch, type DefaultValues } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { enfocarPrimerError } from '@/lib/enfocarError'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { plural } from '@/lib/plural'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { IconInfoCircle } from '@tabler/icons-react'
import { crearMovimientoSchema, type MovimientoFormData } from '../schemas/movimiento.schema'
import { SituacionActualPanel } from './SituacionActualPanel'
import { tituloDelFalloAlGuardar, useGuardarAccionPersonal } from '../hooks/useGuardarAccionPersonal'
import { useCatalogoAcciones } from '../hooks/useCatalogoAcciones'
import {
  buscarClase, causalesDisponibles, clasesDisponibles, type VinculoDelServidor,
} from '../utils/catalogoAcciones'
import type {
  CatalogoAccionesPersonal, FamiliaAccionPersonal, MovimientoPersonal,
} from '@/types/api'
import { MovimientoPasoTipo } from './MovimientoPasoTipo'
import { MovimientoSituacionPropuesta } from './MovimientoSituacionPropuesta'
import { MovimientoDatosDelActo } from './MovimientoDatosDelActo'
import { AvisoBienesDeLaSalida } from './AvisoBienesDeLaSalida'
import { MovimientoDatosAdenda } from './MovimientoDatosAdenda'
import { MovimientoDatosCambioObrero } from './MovimientoDatosCambioObrero'
import { MovimientoPlazoParaPresentarse } from './MovimientoPlazoParaPresentarse'
import { valoresDelBorrador, VALORES_EN_BLANCO } from '../utils/movimientoIniciales'

interface Props {
  opened: boolean
  onClose: () => void
  servidorId: number
  /** El nombramiento del vínculo vigente. Decide qué clases se ofrecen. */
  tipoNombramiento?: string | null
  /** El servidor todavía no tiene vínculo: solo cabe el ingreso, que lo crea. */
  sinVinculo?: boolean
  /** Sin vínculo, el nombramiento del último que tuvo: decide qué restitución es (fase 4.5b). */
  ultimoNombramiento?: string | null
  /** Si cabe la restitución (T8): sin el dato no se ofrece. */
  admiteRestitucion?: boolean
  /** Para qué se dio el provisional vigente: qué causales se le ofrecen (T8). */
  supuestoProvisional?: string | null
  /**
   * Presente = modo edición sobre un borrador. El mismo formulario sirve para
   * crear y para corregir: separarlos era lo que producía dos pantallas con
   * campos distintos y ninguna con todos.
   */
  movimiento?: MovimientoPersonal | null
  /**
   * Abre con la familia ya elegida: desde el selector de «Nueva acción de
   * personal», o el ingreso desde su propia pantalla. Si en ella hay una sola
   * clase sin causal, no hay nada que preguntar y el paso de selección se salta.
   */
  familia?: FamiliaAccionPersonal
  /** Encabezado del modal cuando el contexto ya dice de quién se trata. */
  titulo?: string
}

export function MovimientoModal({
  opened, onClose, servidorId, tipoNombramiento, sinVinculo, ultimoNombramiento, admiteRestitucion,
  supuestoProvisional, movimiento = null, familia, titulo,
}: Props) {
  const catalogo = useCatalogoAcciones()

  const etiquetaFamilia = familia
    ? catalogo.data?.familias.find((f) => f.codigo === familia)?.etiqueta
    : undefined

  const encabezado = titulo
    ?? (movimiento
      ? 'Editar acción de personal en borrador'
      : etiquetaFamilia ?? 'Registrar acción de personal')

  return (
    <SgthModal
      opened={opened}
      onClose={onClose}
      title={encabezado}
      size="xl"
    >
      {/* Se monta al abrir, así el formulario arranca limpio sin resetear
          estado desde un efecto. */}
      {opened && (
        // La carga en esqueleto y el error con «Reintentar», como toda lista
        // (regla 05): era un cargador centrado, y el error dejaba el modal sin
        // pie, solo con la X.
        catalogo.isPending || catalogo.isError ? (
          <>
            <DataState
              loading={catalogo.isPending}
              error={catalogo.error}
              errorTitle="No se pudo cargar el catálogo de acciones de personal"
              onRetry={() => catalogo.refetch()}
              skeletonRows={6}
            />
            {catalogo.isError && <ModalFooter onCancel={onClose} cancelLabel="Cerrar" sinPrincipal />}
          </>
        ) : movimiento && !movimiento.editable_en_formulario ? (
          /* La subrogación y el encargo nacen en su propia pantalla, y la
             bitácora del expediente no se edita. Abrirlos aquí dejaba un
             formulario que no los representa, y «Guardar cambios» no hacía
             nada ni decía por qué. */
          <>
            <Alert icon={<IconInfoCircle size={16} />} color="amber" variant="light">
              «{movimiento.etiqueta}» no se corrige con este formulario: nace en su
              propia pantalla. Anule el borrador y registre la acción que
              corresponda.
            </Alert>
            <ModalFooter onCancel={onClose} cancelLabel="Cerrar" sinPrincipal />
          </>
        ) : (
          <FormularioAccion
            key={movimiento?.id ?? familia ?? 'nuevo'}
            catalogo={catalogo.data}
            servidorId={servidorId}
            vinculo={{ sinVinculo, tipoNombramiento, ultimoNombramiento, admiteRestitucion, supuestoProvisional }}
            movimiento={movimiento}
            familia={familia}
            onClose={onClose}
          />
        )
      )}
    </SgthModal>
  )
}

/**
 * Orquesta el formulario: decide los pasos, junta los bloques y envía.
 *
 * Los cuatro bloques —paso de tipo, situación propuesta, datos de la
 * contratación y datos del acto— viven en sus propios archivos y cada uno pide
 * los datos que necesita. Qué bloque aparece lo dice la clase elegida, que
 * trae del catálogo lo que pide.
 */
/** Los campos del primer paso: con un error en ellos, se vuelve a él. */
const CAMPOS_DEL_PASO_TIPO: readonly string[] = ['clase', 'causal']

function FormularioAccion({
  catalogo,
  servidorId,
  vinculo,
  movimiento,
  familia,
  onClose,
}: {
  catalogo: CatalogoAccionesPersonal
  servidorId: number
  vinculo: VinculoDelServidor
  movimiento?: MovimientoPersonal | null
  familia?: FamiliaAccionPersonal
  onClose: () => void
}) {
  const edicion = !!movimiento

  const clases = clasesDisponibles(catalogo, vinculo, familia)
  const unicaClase = clases.length === 1 ? clases[0] : undefined

  /**
   * Sin paso de selección: al editar, porque cambiar la naturaleza del acto no
   * es editarlo; y cuando la familia elegida deja una sola clase sin causal,
   * porque ya no hay nada que preguntar.
   *
   * Con causal —la cesación— el paso sigue haciendo falta aunque la clase sea
   * una sola: es la causal la que determina las reglas y el documento.
   */
  const sinPasoDeTipo = edicion || (!!unicaClase && unicaClase.causales.length === 0)

  const [paso, setPaso] = React.useState(sinPasoDeTipo ? 1 : 0)

  const iniciales: DefaultValues<MovimientoFormData> = edicion
    ? valoresDelBorrador(movimiento!)
    : {
      ...VALORES_EN_BLANCO,
      clase: unicaClase?.codigo,
      requiere_dictamen_medico: unicaClase?.dictamen_medico_por_defecto ?? false,
    }

  // Al corregir el borrador de una restitución, el nombramiento al que vuelve
  // dice si es el reintegro del obrero (fase 4.5b).
  const ultimoNombramiento = vinculo.ultimoNombramiento
    ?? (movimiento?.clase === 'restitucion' ? movimiento.tipo_nombramiento_propuesto : null)

  const schema = React.useMemo(
    () => crearMovimientoSchema(catalogo, vinculo.tipoNombramiento, ultimoNombramiento),
    [catalogo, vinculo.tipoNombramiento, ultimoNombramiento],
  )

  const form = useForm<MovimientoFormData>({
    resolver: zodResolver(schema),
    defaultValues: iniciales,
  })

  const { control, handleSubmit, reset, setValue, formState: { errors } } = form
  // El asterisco de cada campo, del mismo esquema que lo valida
  // (observación O1). Las piezas lo leen con `useObligatorio()`.
  const { contexto: obligatorios } = useCamposObligatorios(schema, control)


  const claseElegida = buscarClase(catalogo, useWatch({ control, name: 'clase' }))
  const causalElegida = useWatch({ control, name: 'causal' })

  const causales = causalesDisponibles(claseElegida, vinculo.tipoNombramiento, vinculo.supuestoProvisional)
  const esIngreso = !!claseElegida?.pide_contratacion
  const muestraPropuesta = !!claseElegida?.pide_situacion_propuesta

  const handleClose = () => {
    reset(VALORES_EN_BLANCO)
    onClose()
  }

  /**
   * Elegir clase o causal arrastra el valor inicial de la ficha de salud
   * ocupacional: abre marcada en el ingreso y la jubilación, y sigue siendo
   * editable. La incapacidad ya no: la respalda el documento que la declara
   * (P6). Se deriva aquí y no en un efecto: es consecuencia
   * directa de elegir, no una sincronización con nada externo.
   */
  const elegirClase = (codigo: string | null) => {
    const clase = buscarClase(catalogo, codigo)

    setValue('clase', clase?.codigo ?? '')
    setValue('causal', null)
    setValue('requiere_dictamen_medico', clase?.dictamen_medico_por_defecto ?? false)
  }

  const elegirCausal = (codigo: string | null) => {
    const causal = claseElegida?.causales.find((c) => c.codigo === codigo)

    setValue('causal', causal?.codigo ?? null)
    setValue(
      'requiere_dictamen_medico',
      causal?.dictamen_medico_por_defecto ?? claseElegida?.dictamen_medico_por_defecto ?? false,
    )
  }

  const guardar = useGuardarAccionPersonal({
    servidorId,
    movimientoId: movimiento?.id,
    catalogo,
    onGuardado: handleClose,
  })

  /**
   * El 422 del backend, cada error bajo su campo (regla 07). Antes solo salía
   * en un aviso rojo: con unos treinta campos repartidos en dos pasos, quien
   * registraba tenía que adivinar cuál era —un puesto sin plaza, una
   * ejecutoria anterior al cese— (revisión de diseño, 2026-12-02).
   *
   * Si el campo es del paso de la clase, se vuelve a él: el error estaría
   * puesto donde no se ve. Lo que no es de ningún campo va a la notificación.
   */
  const alFallarElGuardado = (error: unknown, formulario?: HTMLElement) => {
    const campos = erroresDeCampo(error)
    if (!campos) return

    erroresAlFormulario(error, form.setError, Object.keys(schema.shape), tituloDelFalloAlGuardar(edicion))
    if (Object.keys(campos).some((campo) => CAMPOS_DEL_PASO_TIPO.includes(campo))) setPaso(0)
    enfocarPrimerError(formulario)
  }

  if (!sinPasoDeTipo && clases.length === 0) {
    return (
      <>
        <Alert icon={<IconInfoCircle size={16} />} color="amber" variant="light">
          El servidor no tiene un contrato vigente elegible para ninguna acción de
          personal formal, o no tiene contrato vigente registrado.
        </Alert>
        {/* Sin formulario que enviar, el modal se cierra con «Cerrar» (regla 06). */}
        <ModalFooter onCancel={handleClose} cancelLabel="Cerrar" sinPrincipal />
      </>
    )
  }

  const soloFaltaLaCausal = !!unicaClase && unicaClase.causales.length > 0
  // «Por qué termina» es de la cesación: la licencia, el traslado o la
  // sanción también tienen causal, y el paso les decía lo mismo (T12).
  const queEsLaCausal = unicaClase?.familia === 'cesacion' ? 'Por qué termina' : 'Cuál corresponde'

  /*
  | El formulario es largo y el pie va fijo abajo: un campo obligatorio sin
  | llenar puede quedar fuera de la parte visible, y entonces pulsar «Registrar
  | en borrador» no hacía nada visible —el error estaba puesto, en rojo, donde
  | no se veía—. Así no se distingue «falta un dato» de «el botón no
  | funciona» (hallazgo N12).
  |
  | El formulario sale del propio evento del envío, que es su `target`.
  */
  return (
    <form
      onSubmit={handleSubmit(
        (v, evento) => guardar.mutate(v, {
          onError: (error) => alFallarElGuardado(error, evento?.target as HTMLElement | undefined),
        }),
        (_errores, evento) => enfocarPrimerError(evento?.target as HTMLElement | undefined),
      )}
      noValidate
    >
      <CamposObligatorios value={obligatorios}>
      <Stepper
        active={paso}
        onStepClick={sinPasoDeTipo ? undefined : setPaso}
        size="sm"
      >
        {/* Con la clase ya decidida, lo único que queda por elegir aquí es la
            causal — y el rótulo debe decirlo solo cuando de verdad la haya. */}
        <Stepper.Step
          label={soloFaltaLaCausal ? 'Causal' : 'Tipo de acción'}
          description={soloFaltaLaCausal ? queEsLaCausal : 'Qué se va a registrar'}
        >
          <MovimientoPasoTipo
            form={form}
            catalogo={catalogo}
            clases={clases}
            causales={causales}
            claseElegida={claseElegida}
            causalElegida={causalElegida}
            preguntaLaClase={!unicaClase}
            agruparPorFamilia={!familia}
            elegirClase={elegirClase}
            elegirCausal={elegirCausal}
            onCancel={handleClose}
            onContinuar={() => setPaso(1)}
          />
        </Stepper.Step>

        <Stepper.Step label="Detalle" description="Datos de la acción">
          <Stack gap="sm" mt="md">
            {/* Lo que tiene que devolver quien sale: un aviso, no frena el acto (D8). */}
            {claseElegida?.familia === 'cesacion' && <AvisoBienesDeLaSalida servidorId={servidorId} />}

            {muestraPropuesta && (
              <Grid>
                <Grid.Col span={{ base: 12, md: 6 }}>
                  <SituacionActualPanel servidorId={servidorId} />
                </Grid.Col>
                <Grid.Col span={{ base: 12, md: 6 }}>
                  <MovimientoSituacionPropuesta
                    form={form}
                    esIngreso={esIngreso}
                    tipoNombramiento={vinculo.tipoNombramiento}
                    contratoCivilPara={claseElegida?.contrato_civil_para}
                    notaRmu={claseElegida?.codigo === 'ascenso'
                      ? 'La de la escala del puesto ganado; si hoy cobra más, conserva la suya (LOSEP, transitoria tercera).'
                      : undefined}
                  />
                </Grid.Col>
              </Grid>
            )}

            {/* El término para presentarse del ingreso (fase 6.4). */}
            {esIngreso && <MovimientoPlazoParaPresentarse form={form} clase={claseElegida} />}

            {/* La adenda del contrato civil: lo que cambia, si cambia (fase 4.2). */}
            {claseElegida?.pide_adenda && (
              <MovimientoDatosAdenda form={form} servidorId={servidorId} clase={claseElegida} />
            )}

            {/* Y lo que cambia del contrato de trabajo de un obrero (fase 4.3). */}
            {claseElegida?.cambio_del_obrero && (
              <MovimientoDatosCambioObrero form={form} servidorId={servidorId} clase={claseElegida} />
            )}

            <MovimientoDatosDelActo
              form={form}
              clase={claseElegida}
              tipoNombramiento={vinculo.tipoNombramiento}
              ultimoNombramiento={ultimoNombramiento}
            />

            {/* Red de seguridad: si algo no valida, se dice. Con el error en
                cada campo bastaría, pero esto cubre también lo que valide el
                esquema mañana y quede fuera de la vista —un campo del paso
                anterior, o uno oculto por la clase elegida—. */}
            {Object.keys(errors).length > 0 && (
              <Alert color="red" variant="light" icon={<IconInfoCircle size={16} />}>
                Revise los campos marcados: hay {plural(Object.keys(errors).length, 'dato', 'datos')} que
                el formulario no puede enviar todavía.
              </Alert>
            )}

            <ModalFooter
              onCancel={handleClose}
              leftSection={!sinPasoDeTipo && (
                <Button variant="default" onClick={() => setPaso(0)}>Atrás</Button>
              )}
              submitLabel={edicion ? 'Guardar cambios' : 'Registrar en borrador'}
              submitting={guardar.isPending}
            />
          </Stack>
        </Stepper.Step>
      </Stepper>
      </CamposObligatorios>
    </form>
  )
}
