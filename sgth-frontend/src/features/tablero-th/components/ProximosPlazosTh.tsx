'use client'

import { useState } from 'react'
import Link from 'next/link'
import { Anchor, Button, Divider, Group, Stack, Text } from '@mantine/core'
import { SectionCard } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFechaMes } from '@/lib/fecha'
import { PLAZOS, SEGUIMIENTO, hrefDelPlazo, hrefDelTipoDePlazo } from '../constants/etiquetas'
import { usePuedeAbrir } from '../hooks/usePuedeAbrir'
import type { Plazo, PlazosTh } from '../services/inicioThService'

/** Cuántas filas se ven antes de «Ver todos». */
const VISIBLES = 10

/** Varios plazos del mismo tipo el mismo día van en una fila: «9 contratos terminan». */
type Renglon = { clave: string; plazos: Plazo[] }

function agrupar(proximos: Plazo[]): Renglon[] {
  return proximos.reduce<Renglon[]>((renglones, plazo) => {
    const anterior = renglones.at(-1)
    if (anterior && anterior.plazos[0].fecha === plazo.fecha && anterior.plazos[0].tipo === plazo.tipo) {
      anterior.plazos.push(plazo)
    } else {
      renglones.push({ clave: `${plazo.tipo}-${plazo.referencia_id}`, plazos: [plazo] })
    }
    return renglones
  }, [])
}

/** Rojo si ya venció, ámbar si faltan 7 días o menos, gris si faltan más. */
function cuandoVence(dias: number): { texto: string; color: string } {
  if (dias < 0) return { texto: `Venció hace ${-dias} ${dias === -1 ? 'día' : 'días'}`, color: SEMANTIC_COLOR.danger }
  if (dias === 0) return { texto: 'Vence hoy', color: SEMANTIC_COLOR.warning }
  const texto = `En ${dias} ${dias === 1 ? 'día' : 'días'}`
  return { texto, color: dias <= 7 ? SEMANTIC_COLOR.warning : 'dimmed' }
}

function RenglonPlazo({ renglon }: { renglon: Renglon }) {
  const puedeAbrir = usePuedeAbrir()
  const [primero] = renglon.plazos
  const varios = renglon.plazos.length > 1
  const vence = cuandoVence(primero.dias_restantes)

  const titulo = varios
    ? `${renglon.plazos.length} ${PLAZOS[primero.tipo].varios}`
    : primero.servidor?.nombre ?? primero.detalle ?? PLAZOS[primero.tipo].uno
  const href = varios ? hrefDelTipoDePlazo(primero.tipo) : hrefDelPlazo(primero)
  const detalle = varios
    ? renglon.plazos.map((p) => p.servidor?.nombre ?? p.detalle).filter(Boolean).join(', ')
    : [PLAZOS[primero.tipo].uno, primero.servidor ? primero.detalle : null, primero.unidad].filter(Boolean).join(' · ')

  return (
    <Group justify="space-between" gap="sm" wrap="nowrap" align="flex-start">
      <Stack gap={0} style={{ minWidth: 0 }}>
        {puedeAbrir(href)
          ? <Anchor size="sm" fw={500} component={Link} href={href} lineClamp={1}>{titulo}</Anchor>
          : <Text size="sm" fw={500} lineClamp={1}>{titulo}</Text>}
        <Text size="xs" c="dimmed" lineClamp={2}>{detalle}</Text>
      </Stack>
      <Stack gap={0} align="flex-end" style={{ whiteSpace: 'nowrap' }}>
        <Text size="sm" fw={600}>{formatFechaMes(primero.fecha)}</Text>
        <Text size="xs" c={vence.color}>{vence.texto}</Text>
      </Stack>
    </Group>
  )
}

/**
 * «Próximos plazos» (docs/diseno-inicio-talento-humano.md, 4.3): lo que vence
 * en 30 días, por fecha, con las diez primeras a la vista; y al final lo que
 * se sigue sin fecha propia.
 */
export function ProximosPlazosTh({ datos }: { datos: PlazosTh }) {
  const puedeAbrir = usePuedeAbrir()
  const [todos, setTodos] = useState(false)
  const renglones = agrupar(datos.proximos)
  const visibles = todos ? renglones : renglones.slice(0, VISIBLES)

  return (
    <SectionCard title="Próximos plazos" description="Lo que vence en los próximos 30 días.">
      <Stack gap="md">
        {renglones.length === 0
          ? <Text size="sm" c="dimmed">Nada vence en los próximos 30 días.</Text>
          : visibles.map((r) => <RenglonPlazo key={r.clave} renglon={r} />)}

        {renglones.length > VISIBLES && (
          <Button variant="subtle" size="xs" onClick={() => setTodos((t) => !t)} style={{ alignSelf: 'flex-start' }}>
            {todos ? 'Ver menos' : `Ver los ${renglones.length}`}
          </Button>
        )}

        {datos.en_seguimiento.length > 0 && (
          <Stack gap="sm">
            <Divider />
            <Text size="xs" fw={700} tt="uppercase" c="dimmed">En seguimiento</Text>
            {datos.en_seguimiento.map((s) => {
              const config = SEGUIMIENTO[s.tipo]
              const texto = config.etiqueta(s.total)
              return (
                <Group key={s.tipo} justify="space-between" gap="sm" wrap="nowrap">
                  {s.total > 0 && puedeAbrir(config.href)
                    ? <Anchor size="sm" component={Link} href={config.href}>{texto}</Anchor>
                    : <Text size="sm" c={s.total === 0 ? 'dimmed' : undefined}>{texto}</Text>}
                </Group>
              )
            })}
          </Stack>
        )}
      </Stack>
    </SectionCard>
  )
}
