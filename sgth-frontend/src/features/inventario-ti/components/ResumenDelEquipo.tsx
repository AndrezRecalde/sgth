import Link from 'next/link'
import { Anchor, Stack, Text } from '@mantine/core'
import { DetailList, SectionCard } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { ROUTES } from '@/config/routes'
import { formatFechaMes } from '@/lib/fecha'
import type { ActividadDelEquipo, ConstatacionDelEquipo } from '../services/tiposHistorial'

const cuantos = (n: number, uno: string, varios: string) => `${n} ${n === 1 ? uno : varios}`

/** Dentro de una frase toma el tamaño del texto que la rodea. */
const enlace = (c: ConstatacionDelEquipo, enFrase = false) => (
  <Anchor component={Link} href={ROUTES.TIC.CONSTATACION(c.id)} {...(enFrase ? { inherit: true } : { size: 'sm' })}>{c.nombre}</Anchor>
)

/**
 * La última constatación en que se encontró el equipo y, si una posterior no
 * lo encontró, también esa: decir solo la primera haría creer que sigue a la vista.
 */
function UltimaConstatacion({ constatacion }: Pick<ActividadDelEquipo, 'constatacion'>) {
  const { encontrado, no_encontrado_despues: perdido } = constatacion

  if (!encontrado && !perdido) return <>No ha pasado por ninguna constatación.</>

  return (
    <Stack gap={2}>
      {encontrado ? (
        <>
          {enlace(encontrado)}
          <Text size="xs" c="dimmed">
            {formatFechaMes(encontrado.fecha)} · {encontrado.resultado_etiqueta}{encontrado.en_curso ? ' · en curso' : ''}
          </Text>
        </>
      ) : <Text size="sm">No se ha encontrado en ninguna.</Text>}
      {perdido && (
        <Text size="xs" c={SEMANTIC_COLOR.warning}>
          No se encontró en {enlace(perdido, true)}, del {formatFechaMes(perdido.fecha)}.
        </Text>
      )}
    </Stack>
  )
}

/** Lo que se ve de un vistazo antes de bajar a las listas del Historial (D15). */
export function ResumenDelEquipo({ resumen, constatacion }: Pick<ActividadDelEquipo, 'resumen' | 'constatacion'>) {
  return (
    <SectionCard title="Resumen">
      <DetailList
        items={[
          {
            label: 'En los últimos 12 meses',
            value: `${cuantos(resumen.tickets, 'ticket', 'tickets')} y ${cuantos(resumen.mantenimientos, 'mantenimiento', 'mantenimientos')}`,
          },
          { label: 'Última constatación en que se encontró', value: <UltimaConstatacion constatacion={constatacion} /> },
        ]}
      />
    </SectionCard>
  )
}
