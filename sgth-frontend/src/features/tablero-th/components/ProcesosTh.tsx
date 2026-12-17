'use client'

import Link from 'next/link'
import { Anchor, Group, Progress, SimpleGrid, Stack, Text } from '@mantine/core'
import { SectionCard } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { ROUTES } from '@/config/routes'
import { usePuedeAbrir } from '../hooks/usePuedeAbrir'
import type { ProcesosTh as Datos } from '../services/inicioThService'

type Cifra = { etiqueta: string; valor: number; tono?: keyof typeof SEMANTIC_COLOR }

function Tarjeta({ titulo, href, cifras, children }: { titulo: string; href: string; cifras: Cifra[]; children?: React.ReactNode }) {
  const puedeAbrir = usePuedeAbrir()

  return (
    <SectionCard title={titulo}
      actions={puedeAbrir(href) ? <Anchor size="xs" component={Link} href={href}>Abrir</Anchor> : undefined}>
      <Stack gap="sm">
        {children}
        {cifras.map((c) => (
          <Group key={c.etiqueta} justify="space-between" gap="xs" wrap="nowrap">
            <Text size="sm">{c.etiqueta}</Text>
            <Text size="sm" fw={700} c={c.valor && c.tono ? SEMANTIC_COLOR[c.tono] : c.valor ? undefined : 'dimmed'}>{c.valor}</Text>
          </Group>
        ))}
      </Stack>
    </SectionCard>
  )
}

/**
 * «Procesos en curso» (docs/diseno-inicio-talento-humano.md, 4.3): hasta
 * cuatro tarjetas, cada una con su permiso.
 */
export function ProcesosTh({ datos }: { datos: Datos }) {
  const { reclutamiento: r, pasantias: p, disciplinario: d, certificaciones: c } = datos
  const tarjetas = [r, p, d, c].filter(Boolean).length

  return (
    <SimpleGrid cols={{ base: 1, sm: 2, lg: Math.min(4, Math.max(1, tarjetas)) }} spacing="md">
      {r && (
        <Tarjeta titulo="Reclutamiento" href={ROUTES.SGTH.CONVOCATORIAS} cifras={[
          { etiqueta: 'Convocatorias publicadas', valor: r.publicadas },
          { etiqueta: 'En evaluación', valor: r.en_evaluacion },
          { etiqueta: 'En evaluación médica', valor: r.en_evaluacion_medica },
        ]} />
      )}
      {p && (
        <Tarjeta titulo="Pasantías" href={ROUTES.SGTH.PASANTIAS} cifras={[
          { etiqueta: 'En curso', valor: p.en_curso },
          { etiqueta: 'Por iniciar', valor: p.por_iniciar },
          { etiqueta: 'Por cerrar', valor: p.por_cerrar, tono: 'warning' },
          { etiqueta: 'Sin tutor', valor: p.sin_tutor, tono: 'warning' },
        ]} />
      )}
      {d && (
        <Tarjeta titulo="Régimen disciplinario" href={ROUTES.SGTH.DISCIPLINARIO} cifras={[
          { etiqueta: 'Sumarios en trámite', valor: d.sumarios_en_tramite },
          { etiqueta: 'Con plazo vencido', valor: d.con_plazo_vencido, tono: 'danger' },
          { etiqueta: 'Vistos buenos en trámite', valor: d.vistos_buenos_en_tramite },
        ]} />
      )}
      {c && (
        <Tarjeta titulo="Certificaciones médicas" href={ROUTES.SGTH.CERTIFICACIONES_MEDICAS} cifras={[
          { etiqueta: 'Al día', valor: c.al_dia },
          { etiqueta: 'Por vencer', valor: c.por_vencer, tono: 'warning' },
          { etiqueta: 'Vencidas', valor: c.vencida, tono: 'danger' },
          { etiqueta: 'Sin evaluación', valor: c.sin_evaluacion },
        ]}>
          {c.total > 0 && (
            <Progress.Root size="md" radius="xl">
              <Progress.Section value={(c.al_dia / c.total) * 100} color={SEMANTIC_COLOR.success} />
              <Progress.Section value={(c.por_vencer / c.total) * 100} color={SEMANTIC_COLOR.warning} />
              <Progress.Section value={(c.vencida / c.total) * 100} color={SEMANTIC_COLOR.danger} />
              <Progress.Section value={(c.sin_evaluacion / c.total) * 100} color={SEMANTIC_COLOR.neutral} />
            </Progress.Root>
          )}
        </Tarjeta>
      )}
    </SimpleGrid>
  )
}
