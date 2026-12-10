'use client'

import { useState } from 'react'
import { SimpleGrid, Stack } from '@mantine/core'
import { DataState, MotivoModal, PageHeader, PageShell, SectionCard, StatusBadge } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { AccionesPasantia } from '@/features/pasantias/components/AccionesPasantia'
import { AmpliarPlazoModal } from '@/features/pasantias/components/AmpliarPlazoModal'
import { AsistenciaMensual } from '@/features/pasantias/components/AsistenciaMensual'
import { AvisosPasantia } from '@/features/pasantias/components/AvisosPasantia'
import { CertificadoPasantia } from '@/features/pasantias/components/CertificadoPasantia'
import { ConvenioOficioPasantia } from '@/features/pasantias/components/ConvenioOficioPasantia'
import { CerrarPasantiaModal } from '@/features/pasantias/components/CerrarPasantiaModal'
import { CorregirEstudianteModal } from '@/features/pasantias/components/CorregirEstudianteModal'
import { CorregirPracticaModal } from '@/features/pasantias/components/CorregirPracticaModal'
import { DesignarTutorModal } from '@/features/pasantias/components/DesignarTutorModal'
import { DocumentosPasantia } from '@/features/pasantias/components/DocumentosPasantia'
import { EnlaceEstudiante } from '@/features/pasantias/components/EnlaceEstudiante'
import { EvaluacionFinal } from '@/features/pasantias/components/EvaluacionFinal'
import { FichaEstudiante } from '@/features/pasantias/components/FichaEstudiante'
import { FichaJornada } from '@/features/pasantias/components/FichaJornada'
import { FichaPractica } from '@/features/pasantias/components/FichaPractica'
import { SalidaIessModal } from '@/features/pasantias/components/SalidaIessModal'
import { TerminarPasantiaModal } from '@/features/pasantias/components/TerminarPasantiaModal'
import { TONO_SITUACION_PASANTIA } from '@/features/pasantias/constants/pasantias'
import { useAnularPasantia } from '@/features/pasantias/hooks/useAccionesPasantia'
import { usePasantia } from '@/features/pasantias/hooks/usePasantias'
import { usePuedeGestionarPasantias } from '@/features/pasantias/hooks/usePuedeGestionarPasantias'

type Abierto = 'estudiante' | 'practica' | 'tutor' | 'ampliar' | 'anular' | 'cerrar' | 'terminar' | 'iess' | null

/**
 * La ficha de una pasantía (docs/diseno-pasantias.md, 6.4 a 6.7): el
 * estudiante, de dónde viene, su práctica en el GADPE, los documentos, la
 * asistencia, la evaluación final y el certificado. Talento Humano la corrige
 * mientras está registrada, la cierra o la termina y emite el certificado; el
 * auditor la consulta.
 */
export function PasantiaView({ id }: { id: number }) {
  const { data: pasantia, isLoading, error, refetch } = usePasantia(id)
  const puedeGestionar = usePuedeGestionarPasantias()
  const anular = useAnularPasantia(id)
  const [abierto, setAbierto] = useState<Abierto>(null)
  const cerrar = () => setAbierto(null)

  const editable = puedeGestionar && pasantia?.estado === 'registrada'
  const abrir = (cual: Exclude<Abierto, null>) => (editable ? () => setAbierto(cual) : undefined)
  // Cerrada o terminada ya no se corrige, pero la salida del IESS se avisa
  // después del último día y se anota aparte.
  const anotaSalidaIess = puedeGestionar && !!pasantia?.es_pagada
    && (pasantia.estado === 'finalizada' || pasantia.estado === 'terminada')

  return (
    <PageShell>
      <PageHeader
        title={pasantia?.pasante.nombre_completo ?? 'Pasantía'}
        description={pasantia ? `${pasantia.modalidad_etiqueta} · ${pasantia.institucion_siglas ?? pasantia.institucion}` : undefined}
        estado={pasantia && <StatusBadge tone={TONO_SITUACION_PASANTIA[pasantia.situacion]}>{pasantia.situacion_etiqueta}</StatusBadge>}
        backHref={ROUTES.SGTH.PASANTIAS}
        backLabel="Pasantías"
        actions={editable && <AccionesPasantia onAccion={setAbierto} />}
      />

      <DataState loading={isLoading} error={error} onRetry={refetch} empty={!pasantia}>
        {pasantia && (
          <Stack gap="md">
            <AvisosPasantia pasantia={pasantia} />

            <SimpleGrid cols={{ base: 1, lg: 2 }} spacing="md">
              <Stack gap="md">
                <FichaEstudiante pasante={pasantia.pasante} onCorregir={puedeGestionar ? () => setAbierto('estudiante') : undefined} />
                <FichaPractica pasantia={pasantia} onCorregir={abrir('practica')} />
              </Stack>
              <Stack gap="md">
                <FichaJornada
                  pasantia={pasantia}
                  onCambiarTutor={abrir('tutor')}
                  onAnotarSalidaIess={anotaSalidaIess ? () => setAbierto('iess') : undefined}
                />
                <DocumentosPasantia pasantia={pasantia} puedeGestionar={puedeGestionar} />
              </Stack>
            </SimpleGrid>

            <SectionCard title="Asistencia" description="Se confirma cada mes con la hoja de firmas de la institución educativa. Lo hace el tutor o Talento Humano.">
              <AsistenciaMensual pasantiaId={pasantia.id} />
            </SectionCard>

            <SectionCard title="Evaluación final" description="La del tutor, desde diez días antes del fin. Sin ella no se cierra; el formato de la institución educativa se sube aparte.">
              <EvaluacionFinal pasantiaId={pasantia.id} registrada={pasantia.estado === 'registrada'} />
            </SectionCard>

            {pasantia.estado !== 'anulada' && (
              <SectionCard title="Certificado" description="Con el 80 % de asistencia, el certificado de culminación; con menos, o si terminó antes de tiempo, la constancia de horas. Lo firma quien dirige Talento Humano.">
                <CertificadoPasantia pasantiaId={pasantia.id} estado={pasantia.estado} puedeGestionar={puedeGestionar} />
              </SectionCard>
            )}

            {puedeGestionar && pasantia.estado !== 'anulada' && (
              <SectionCard title="Oficio y convenio" description="Con los modelos que aprobó la Procuraduría Síndica y los datos de esta ficha. Si corrige la ficha, el texto se rehace.">
                <ConvenioOficioPasantia pasantiaId={pasantia.id} />
              </SectionCard>
            )}

            {puedeGestionar && pasantia.estado !== 'anulada' && (
              <SectionCard title="Enlace del estudiante" description="Para que vea su asistencia confirmada y, al cerrar, baje su certificado o su constancia, sin usuario ni contraseña. Solo lo ve Talento Humano.">
                <EnlaceEstudiante pasantiaId={pasantia.id} />
              </SectionCard>
            )}

            {abierto === 'estudiante' && <CorregirEstudianteModal pasantia={pasantia} onClose={cerrar} />}
            {abierto === 'practica' && <CorregirPracticaModal pasantia={pasantia} onClose={cerrar} />}
            {abierto === 'tutor' && <DesignarTutorModal pasantia={pasantia} onClose={cerrar} />}
            {abierto === 'ampliar' && <AmpliarPlazoModal pasantia={pasantia} onClose={cerrar} />}
            {abierto === 'cerrar' && <CerrarPasantiaModal pasantia={pasantia} onClose={cerrar} />}
            {abierto === 'terminar' && <TerminarPasantiaModal pasantia={pasantia} onClose={cerrar} />}
            {abierto === 'iess' && <SalidaIessModal pasantia={pasantia} onClose={cerrar} />}
            <MotivoModal
              opened={abierto === 'anular'}
              onClose={cerrar}
              title="Anular la pasantía"
              descripcion="Para un registro con error. No se borra: queda anulada, con quién, cuándo y por qué."
              etiqueta="Motivo de la anulación"
              confirmLabel="Anular"
              destructiva
              cargando={anular.isPending}
              onConfirm={(motivo) => anular.mutate(motivo, { onSuccess: cerrar })}
            />
          </Stack>
        )}
      </DataState>
    </PageShell>
  )
}
