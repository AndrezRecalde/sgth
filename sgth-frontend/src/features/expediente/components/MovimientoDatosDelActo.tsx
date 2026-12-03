'use client'

import { Alert, Grid, Switch, Text, Textarea, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useWatch, type UseFormReturn } from 'react-hook-form'
import { IconInfoCircle } from '@tabler/icons-react'
import { SectionHeading } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import {
  documentoQueLaDispone, esActoDeAutoridad, esDelContratoCivil, esDelRegistroInterno, esReintegroDelObrero,
  pideDocumentoDeOrigen, pideDocumentoFirmado, pideInformeUath, type MovimientoFormData,
} from '../schemas/movimiento.schema'
import type { ClaseDelCatalogo } from '@/types/api'
import { FirmantesPanel } from './FirmantesPanel'
import { MovimientoDatosJudiciales } from './MovimientoDatosJudiciales'
import { MovimientoPuestoDelReintegro } from './MovimientoPuestoDelReintegro'
import { MovimientoActaConcurso } from './MovimientoActaConcurso'
import { MovimientoDocumentoDelMinisterio } from './MovimientoDocumentoDelMinisterio'
import { fromDateValue, fromDateValueOrNull, toDateValue } from '@/lib/fecha'

/**
 * Lo que toda acción de personal declara, sea del tipo que sea: por qué, desde
 * cuándo rige, con qué resolución se respalda, si exige ficha de salud
 * ocupacional y si el puesto pide caución.
 *
 * El período aparte —«desde» y «hasta»— solo en la clase que lo pide —hoy las
 * comisiones de servicios, que es lo único que las define: el servidor no se
 * mueve de puesto—.
 */
export function MovimientoDatosDelActo({
  form,
  clase,
  tipoNombramiento,
  ultimoNombramiento,
}: {
  form: UseFormReturn<MovimientoFormData>
  /** La clase elegida: de su ficha del catálogo sale si pide período y su aviso. */
  clase?: ClaseDelCatalogo
  /** El nombramiento vigente: el traslado pide el informe de la UATH según él. */
  tipoNombramiento?: string | null
  /** El de su último vínculo, si no tiene uno: la restitución del obrero es su reintegro (fase 4.5b). */
  ultimoNombramiento?: string | null
}) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<MovimientoFormData>()
  const { control, register, formState: { errors } } = form

  const caucionado = useWatch({ control, name: 'caucionado' })
  const nombramiento = useWatch({ control, name: 'tipo_nombramiento_propuesto' })
  const causal = useWatch({ control, name: 'causal' })
  const rige = useWatch({ control, name: 'fecha_efectiva' })
  const renunciaPresentada = useWatch({ control, name: 'fecha_presentacion_renuncia' })

  // El desahucio con menos de 15 días de aviso se avisa, no se impide (fase 4.5).
  const desahucioSinElAviso = !!rige && !!renunciaPresentada
    && (new Date(rige).getTime() - new Date(renunciaPresentada).getTime()) / 86_400_000 < 15

  // El ingreso de un ocasional es el registro de su contrato (fase 2.7): el
  // contrato se firma aparte y aquí nadie firma.
  const esRegistroDeContrato = !!nombramiento
    && !!clase?.registro_de_contrato_para.some((n) => n === nombramiento)

  // Al Prefecto y al Viceprefecto no se les emite acción de personal: el acto
  // lleva su documento de origen y no lo firma nadie (fase 4.1).
  const actoDeAutoridad = esActoDeAutoridad(clase, tipoNombramiento)
  const conDocumentoDeOrigen = pideDocumentoDeOrigen(clase, tipoNombramiento)

  // Quien tiene Servicios Profesionales no es servidor (fase 4.2): su contrato,
  // sus adendas y su terminación los firman las partes.
  const contratoCivil = esDelContratoCivil(clase, tipoNombramiento, nombramiento)
  const conDocumentoFirmado = pideDocumentoFirmado(clase, tipoNombramiento, causal)

  // Al obrero lo rige el Código del Trabajo (fase 4.3): cada acto deja su hoja
  // de registro interno, y lo que cambia del contrato, el número de su adenda.
  // Y su reintegro por despido ineficaz, aunque ya no tenga vínculo (fase 4.5b).
  const reintegroDelObrero = esReintegroDelObrero(clase, ultimoNombramiento)
  const registroInterno = reintegroDelObrero || esDelRegistroInterno(clase, tipoNombramiento, nombramiento)
  const conAdenda = !!clase?.cambio_del_obrero
  // El despido intempestivo, el oficio o la resolución que lo dispone (O4); la
  // incapacidad, el documento que la declara (P6). Lo nombra el catálogo.
  const documento = documentoQueLaDispone(clase, causal)
  const ayudaDelDocumento = clase?.causales.find((c) => c.codigo === causal)?.ayuda_del_documento ?? undefined
  // Si el documento es obligatorio no se calcula aquí: lo dice el esquema,
  // que tiene las mismas cuatro reglas (observación O1).

  const muestraFechas = !!clase?.pide_periodo
  const pideInstitucion = !!clase?.pide_institucion_destino

  // El formato del Ministerio es el de la acción de personal (fase 6.1): la
  // hoja del obrero, la constancia de la autoridad y el contrato civil no lo
  // usan. La base que propone es la de la causal, si la tiene.
  const conFormatoDelMinisterio = !esRegistroDeContrato && !actoDeAutoridad && !contratoCivil && !registroInterno
  const baseDeLaClase = clase?.causales.find((c) => c.codigo === causal)?.base_legal ?? clase?.base_legal ?? null

  // La cesación pide la ficha, no la aptitud: la evaluación de retiro dice cómo
  // sale el servidor, y quien se jubila no deja de jubilarse por no ser apto.
  const queExigeLaFicha = clase?.familia === 'cesacion'
    ? 'no podrá registrarse hasta que el dispensario cierre la evaluación de retiro.'
    : 'no podrá registrarse sin dictamen de aptitud del dispensario.'

  return (
    <>
      {/* El bloque central iba de corrido: explicación, fechas, resolución, base
          legal, acto de origen y ficha de salud, sin un solo título, y los campos
          del documento no se distinguían de los del acto (regla 07, formularios
          largos; revisión de diseño, 2026-12-02). */}
      <SectionHeading title="Datos del acto" mt={4} mb={4} />
      <Textarea
        label="Explicación"
        withAsterisk={obligatorio('descripcion')}
        description="El detalle y la justificación de la acción de personal."
        autosize
        minRows={3}
        {...contained}
        {...register('descripcion')}
        error={errors.descripcion?.message}
      />

      <Controller
        name="fecha_efectiva"
        control={control}
        render={({ field }) => (
          <DatePickerInput
            label="Rige a partir de"
            withAsterisk={obligatorio('fecha_efectiva')}
            placeholder="Seleccionar fecha"
            valueFormat="DD/MM/YYYY"
            value={toDateValue(field.value)}
            onChange={(d) => field.onChange(fromDateValue(d))}
            error={errors.fecha_efectiva?.message}
            {...contained}
          />
        )}
      />

      {/* El desahucio del obrero: cuándo presentó la renuncia, con 15 días de
          aviso (Código del Trabajo, Art. 184; fase 4.5). */}
      {causal === 'desahucio' && (
        <>
          <Controller
            name="fecha_presentacion_renuncia"
            control={control}
            render={({ field }) => (
              <DatePickerInput
                label="Presentó la renuncia el"
                withAsterisk={obligatorio('fecha_presentacion_renuncia')}
                valueFormat="DD/MM/YYYY"
                maxDate={new Date()}
                value={toDateValue(field.value)}
                onChange={(d) => field.onChange(fromDateValueOrNull(d))}
                error={errors.fecha_presentacion_renuncia?.message}
                {...contained}
              />
            )}
          />
          {desahucioSinElAviso && (
            <Alert icon={<IconInfoCircle size={16} />} color="amber" variant="light">
              Rige antes de los 15 días de aviso del desahucio (Código del Trabajo,
              Art. 184). Procede si el empleador aceptó la renuncia antes.
            </Alert>
          )}
        </>
      )}

      {muestraFechas && (
        <>
          {clase?.aviso && (
            <Alert icon={<IconInfoCircle size={16} />} color="ocean" variant="light">
              {clase.aviso}
            </Alert>
          )}
          {/* Una rejilla y no un `Group grow`, que no baja de línea: en un
              teléfono quedaban dos casillas de unos 165 px (regla 07, rejilla). */}
          <Grid>
            <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="fecha_inicio"
              control={control}
              render={({ field }) => (
                <DatePickerInput
                  label="Desde"
                  withAsterisk={obligatorio('fecha_inicio')}
                  valueFormat="DD/MM/YYYY"
                  value={toDateValue(field.value)}
                  onChange={(d) => field.onChange(fromDateValueOrNull(d))}
                  error={errors.fecha_inicio?.message}
                  {...contained}
                />
              )}
            />
            </Grid.Col>
            <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="fecha_fin"
              control={control}
              render={({ field }) => (
                <DatePickerInput
                  label="Hasta"
                  withAsterisk={obligatorio('fecha_fin')}
                  valueFormat="DD/MM/YYYY"
                  value={toDateValue(field.value)}
                  onChange={(d) => field.onChange(fromDateValueOrNull(d))}
                  error={errors.fecha_fin?.message}
                  {...contained}
                />
              )}
            />
            </Grid.Col>
          </Grid>
        </>
      )}

      {pideInstitucion && (
        <TextInput
          label="Institución de destino"
          withAsterisk={obligatorio('institucion_destino')}
          description="La entidad del Estado a la que va el servidor."
          placeholder="Ej. Ministerio de Salud Pública"
          error={errors.institucion_destino?.message}
          {...contained}
          {...register('institucion_destino')}
        />
      )}

      {pideInformeUath(clase, tipoNombramiento) && (
        <TextInput
          label="Informe técnico de la UATH N.º"
          withAsterisk={obligatorio('informe_uath_numero')}
          placeholder="Ej. INF-UATH-2026-010"
          description="El traslado se hace previo informe de la UATH, donde consta que el servidor cumple el perfil del puesto (LOSEP Arts. 35 y 36)."
          error={errors.informe_uath_numero?.message}
          {...contained}
          {...register('informe_uath_numero')}
        />
      )}

      {clase?.pide_datos_judiciales && <MovimientoDatosJudiciales form={form} obrero={reintegroDelObrero} />}
      {reintegroDelObrero && <MovimientoPuestoDelReintegro form={form} />}

      {/* El ascenso se gana en concurso, y entra de prueba por seis meses con
          su puesto reservado (fase 3.3). */}
      {clase?.pide_acta_concurso && (
        <>
          {clase.aviso && (
            <Alert icon={<IconInfoCircle size={16} />} color="ocean" variant="light">
              {clase.aviso}
            </Alert>
          )}
          <MovimientoActaConcurso form={form} />
        </>
      )}

      {clase?.admite_para_estudios_o_eventos && (
        <Controller
          name="para_estudios_o_eventos"
          control={control}
          render={({ field }) => (
            <Switch
              label="Para estudios o eventos"
              description="Al volver, el servidor debe servir en la institución un tiempo igual al de la comisión (LOSEP Art. 30)."
              checked={!!field.value}
              onChange={(e) => field.onChange(e.currentTarget.checked)}
            />
          )}
        />
      )}

      <SectionHeading title="Documento" mt={4} mb={4} />

      {/* En el cese de una autoridad es su documento de origen (fase 4.1); en
          el contrato civil, el documento firmado por las partes (fase 4.2); y
          en el despido intempestivo y la incapacidad, el que la dispone o la
          declara (observación O4 y P6). */}
      <TextInput
        label={conDocumentoDeOrigen
          ? 'Documento de origen N.º'
          : conDocumentoFirmado ? 'Documento firmado N.º'
          : conAdenda ? 'Adenda N.º'
          : documento ? `${documento.charAt(0).toUpperCase()}${documento.slice(1)} N.º`
          : 'Número de resolución'}
        description={documento
          ? ayudaDelDocumento
          : conAdenda
          ? 'El número de la adenda que firmaron el empleador y el trabajador.'
          : conDocumentoFirmado
          ? (clase?.pide_adenda
            ? 'El número de la adenda que firmaron las partes.'
            : 'El acta de terminación que firmaron las partes, o la partida de defunción.')
          : !conDocumentoDeOrigen
            ? undefined
            : clase?.causales.length
              ? 'El resultado del CNE, la resolución del Consejo Provincial, la renuncia aceptada o la partida de defunción.'
              : 'La resolución del Consejo Provincial o el oficio que lo origina.'}
        placeholder={obligatorio('resolucion_numero') ? undefined : 'Opcional'}
        withAsterisk={obligatorio('resolucion_numero')}
        error={errors.resolucion_numero?.message}
        {...contained}
        {...register('resolucion_numero')}
      />

      {conFormatoDelMinisterio && <MovimientoDocumentoDelMinisterio form={form} baseDeLaClase={baseDeLaClase} />}

      {/* Las autoridades electas no pasan por la ficha médica [TH 5; fase 4.1]. */}
      {!actoDeAutoridad && (
        <Controller
          name="requiere_dictamen_medico"
          control={control}
          render={({ field }) => (
            <Switch
              label="Requiere ficha de salud ocupacional"
              description={contratoCivil
                ? `Opcional en el contrato civil. Si se marca, ${queExigeLaFicha}`
                : `Si se marca, ${queExigeLaFicha}`}
              checked={!!field.value}
              onChange={(e) => field.onChange(e.currentTarget.checked)}
            />
          )}
        />
      )}

      {esRegistroDeContrato ? (
        <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />}>
          El ingreso de un ocasional no lleva acción de personal (LOSEP Art. 18;
          Reglamento Art. 19): es el registro de su contrato, con su número. El
          contrato se firma aparte, así que aquí no hay firmantes ni documento.
        </Alert>
      ) : actoDeAutoridad ? (
        <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />}>
          A una autoridad electa no se le emite acción de personal: ninguno de sus
          actos nace de una autoridad nominadora. Se registra con su documento de
          origen y su propia numeración (AU), sin firmantes.
        </Alert>
      ) : registroInterno ? (
        <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />}>
          A los obreros los rige el Código del Trabajo, no la LOSEP: no se les
          emite acción de personal. Su contrato y sus adendas los firman el
          empleador y el trabajador; aquí cada acto deja una hoja de registro
          interno, con su número RI, que firma solo Talento Humano.
        </Alert>
      ) : contratoCivil ? (
        <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />}>
          Quien tiene Servicios Profesionales no es servidor ni tiene relación de
          dependencia (Reglamento a la LOSEP, Art. 148): no se le emite acción de
          personal. El contrato, sus adendas y su terminación los firman las
          partes; aquí se registran, con el número del contrato o el correlativo
          CC, y sin firmantes.
        </Alert>
      ) : (
        <>
          <SectionHeading title="Firmarán este documento" mt={4} mb={4} />

          <Text size="xs" c="dimmed">
            Se toman del organigrama y quedan sellados al suscribir la acción.
          </Text>
          <FirmantesPanel compacto />
        </>
      )}

      <SectionHeading title="Caución" mt={4} mb={4} />

      <Controller
        name="caucionado"
        control={control}
        render={({ field }) => (
          <Switch
            label="El puesto exige caución"
            checked={!!field.value}
            onChange={(e) => field.onChange(e.currentTarget.checked)}
          />
        )}
      />

      {caucionado && (
        <Grid>
          <Grid.Col span={{ base: 12, sm: 6 }}>
          <TextInput
            label="Caución registrada con N.º"
            withAsterisk={obligatorio('caucion_numero')}
            {...contained}
            {...register('caucion_numero')}
            error={errors.caucion_numero?.message}
          />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
          <Controller
            name="caucion_fecha"
            control={control}
            render={({ field }) => (
              <DatePickerInput
                label="Fecha"
                valueFormat="DD/MM/YYYY"
                value={toDateValue(field.value)}
                onChange={(d) => field.onChange(fromDateValueOrNull(d))}
                error={errors.caucion_fecha?.message}
                {...contained}
              />
            )}
          />
          </Grid.Col>
        </Grid>
      )}

      <Textarea
        label="Observación"
        withAsterisk={obligatorio('observacion')}
        placeholder="Opcional"
        autosize
        minRows={2}
        error={errors.observacion?.message}
        {...contained}
        {...register('observacion')}
      />
    </>
  )
}
