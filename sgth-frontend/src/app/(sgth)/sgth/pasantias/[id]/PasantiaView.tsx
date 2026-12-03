'use client'

import { useState } from 'react'
import { Alert, Button, Group, List, SimpleGrid, Stack } from '@mantine/core'
import { IconAlertTriangle, IconBan, IconCalendarPlus } from '@tabler/icons-react'
import { DataState, MotivoModal, PageHeader, PageShell, SectionCard, StatusBadge } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { ROUTES } from '@/config/routes'
import { AmpliarPlazoModal } from '@/features/pasantias/components/AmpliarPlazoModal'
import { CorregirEstudianteModal } from '@/features/pasantias/components/CorregirEstudianteModal'
import { CorregirPracticaModal } from '@/features/pasantias/components/CorregirPracticaModal'
import { DesignarTutorModal } from '@/features/pasantias/components/DesignarTutorModal'
import { DocumentosPasantia } from '@/features/pasantias/components/DocumentosPasantia'
import { FichaEstudiante } from '@/features/pasantias/components/FichaEstudiante'
import { FichaJornada } from '@/features/pasantias/components/FichaJornada'
import { FichaPractica } from '@/features/pasantias/components/FichaPractica'
import { TablaAsistencia } from '@/features/pasantias/components/TablaAsistencia'
import { TONO_SITUACION_PASANTIA } from '@/features/pasantias/constants/pasantias'
import { useAnularPasantia } from '@/features/pasantias/hooks/useAccionesPasantia'
import { usePasantia } from '@/features/pasantias/hooks/usePasantias'
import { usePuedeGestionarPasantias } from '@/features/pasantias/hooks/usePuedeGestionarPasantias'
import { formatFecha } from '@/lib/fecha'

type Abierto = 'estudiante' | 'practica' | 'tutor' | 'ampliar' | 'anular' | null

/**
 * La ficha de una pasantía (docs/diseno-pasantias.md, 6.4): el estudiante, de
 * dónde viene, su práctica en el GADPE y los documentos. Talento Humano la
 * corrige mientras está registrada; el auditor la consulta.
 */
export function PasantiaView({ id }: { id: number }) {
  const { data: pasantia, isLoading, error, refetch } = usePasantia(id)
  const puedeGestionar = usePuedeGestionarPasantias()
  const anular = useAnularPasantia(id)
  const [abierto, setAbierto] = useState<Abierto>(null)
  const cerrar = () => setAbierto(null)

  const editable = puedeGestionar && pasantia?.estado === 'registrada'
  const abrir = (cual: Exclude<Abierto, null>) => (editable ? () => setAbierto(cual) : undefined)

  return (
    <PageShell>
      <PageHeader
        title={pasantia?.pasante.nombre_completo ?? 'Pasantía'}
        description={pasantia ? `${pasantia.modalidad_etiqueta} · ${pasantia.institucion_siglas ?? pasantia.institucion}` : undefined}
        estado={pasantia && <StatusBadge tone={TONO_SITUACION_PASANTIA[pasantia.situacion]}>{pasantia.situacion_etiqueta}</StatusBadge>}
        backHref={ROUTES.SGTH.PASANTIAS}
        backLabel="Pasantías"
        actions={editable && (
          <Group gap="xs">
            <Button variant="light" leftSection={<IconCalendarPlus size={16} />} onClick={() => setAbierto('ampliar')}>Ampliar el plazo</Button>
            <Button variant="subtle" color="red" leftSection={<IconBan size={16} />} onClick={() => setAbierto('anular')}>Anular</Button>
          </Group>
        )}
      />

      <DataState loading={isLoading} error={error} onRetry={refetch} empty={!pasantia}>
        {pasantia && (
          <Stack gap="md">
            {pasantia.estado === 'anulada' && (
              <Alert color={SEMANTIC_COLOR.danger} icon={<IconBan size={18} />} title={`Anulada el ${formatFecha(pasantia.anulada_en?.slice(0, 10))}`}>
                {pasantia.motivo_anulacion}
              </Alert>
            )}
            {pasantia.advertencias.length > 0 && (
              <Alert color={SEMANTIC_COLOR.warning} icon={<IconAlertTriangle size={18} />} title="Conviene revisar">
                <List size="sm">{pasantia.advertencias.map((a) => <List.Item key={a}>{a}</List.Item>)}</List>
              </Alert>
            )}

            <SimpleGrid cols={{ base: 1, lg: 2 }} spacing="md">
              <Stack gap="md">
                <FichaEstudiante pasante={pasantia.pasante} onCorregir={puedeGestionar ? () => setAbierto('estudiante') : undefined} />
                <FichaPractica pasantia={pasantia} onCorregir={abrir('practica')} />
              </Stack>
              <Stack gap="md">
                <FichaJornada pasantia={pasantia} onCambiarTutor={abrir('tutor')} />
                <DocumentosPasantia pasantia={pasantia} puedeGestionar={puedeGestionar} />
              </Stack>
            </SimpleGrid>

            <SectionCard title="Asistencia" description="La hoja de firmas de la institución educativa, semana por semana. La pasa el tutor; Talento Humano también puede.">
              <TablaAsistencia pasantiaId={pasantia.id} horasDiarias={pasantia.horas_diarias} />
            </SectionCard>

            {abierto === 'estudiante' && <CorregirEstudianteModal pasantia={pasantia} onClose={cerrar} />}
            {abierto === 'practica' && <CorregirPracticaModal pasantia={pasantia} onClose={cerrar} />}
            {abierto === 'tutor' && <DesignarTutorModal pasantia={pasantia} onClose={cerrar} />}
            {abierto === 'ampliar' && <AmpliarPlazoModal pasantia={pasantia} onClose={cerrar} />}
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
