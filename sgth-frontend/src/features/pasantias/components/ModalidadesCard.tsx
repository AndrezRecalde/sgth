'use client'

import { SimpleGrid, Skeleton, Switch } from '@mantine/core'
import { SectionCard } from '@/components/ui'
import { useCambiarModalidad, useModalidades } from '../hooks/useModalidades'

interface Props {
  /** Sin permiso de gestión, solo se consulta. */
  puedeCambiar: boolean
}

/**
 * Las modalidades que recibe la institución (docs/diseno-pasantias.md, 6.2;
 * D1). La que se apaga deja de ofrecerse al registrar a un estudiante; las
 * pasantías que ya la tienen siguen igual.
 */
export function ModalidadesCard({ puedeCambiar }: Props) {
  const { data: modalidades, isLoading } = useModalidades()
  const cambiar = useCambiarModalidad()

  return (
    <SectionCard
      title="Modalidades que recibe la institución"
      description="La que se apaga deja de ofrecerse al registrar a un estudiante."
    >
      {isLoading || !modalidades ? (
        <Skeleton height={60} radius="md" />
      ) : (
        <SimpleGrid cols={{ base: 1, sm: 2 }} spacing="md">
          {modalidades.map((m) => (
            <Switch
              key={m.id}
              label={m.etiqueta}
              description={m.descripcion}
              checked={m.activa}
              disabled={!puedeCambiar || cambiar.isPending}
              onChange={(e) => cambiar.mutate({ id: m.id, activa: e.currentTarget.checked })}
            />
          ))}
        </SimpleGrid>
      )}
    </SectionCard>
  )
}
