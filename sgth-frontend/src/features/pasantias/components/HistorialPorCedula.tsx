'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { Button, Group, Stack, Text, TextInput } from '@mantine/core'
import { IconSearch } from '@tabler/icons-react'
import { SgthTable } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useBuscarPasante } from '../hooks/usePasantias'
import { COLUMNAS_PASANTIAS } from './pasantias.columns'

/**
 * Todas las pasantías de una persona, también las anuladas, que salen con su
 * situación (docs/diseno-pasantias.md, 6.10). Sirve también si después entró
 * como servidor o postulante: se busca por el documento.
 */
export function HistorialPorCedula() {
  const router = useRouter()
  const [numero, setNumero] = useState('')
  const buscar = useBuscarPasante()
  const encontrado = buscar.data

  return (
    <Stack gap="md">
      <form
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          if (numero.trim()) buscar.mutate(numero.trim())
        }}
      >
        <Group align="flex-end" gap="xs">
          <TextInput
            label="Cédula o pasaporte"
            placeholder="0801234567"
            value={numero}
            onChange={(e) => setNumero(e.currentTarget.value)}
            style={{ flex: 1, maxWidth: 280 }}
          />
          <Button type="submit" variant="light" leftSection={<IconSearch size={16} />} loading={buscar.isPending}>
            Buscar
          </Button>
        </Group>
      </form>

      {encontrado && !encontrado.pasante && (
        <Text size="sm" c="dimmed">
          Ese documento no tiene ninguna pasantía registrada.
          {encontrado.servidor ? ` Es de un servidor con vínculo vigente: ${encontrado.servidor}.` : ''}
        </Text>
      )}

      {encontrado?.pasante && (
        <Stack gap="xs">
          <Text size="sm">
            <Text span fw={600}>{encontrado.pasante.nombre_completo}</Text>
            {' · '}{encontrado.pasantias.length === 1 ? '1 pasantía' : `${encontrado.pasantias.length} pasantías`}
            {encontrado.servidor ? ' · hoy es servidor del GADPE' : ''}
          </Text>
          <SgthTable
            records={encontrado.pasantias}
            columns={COLUMNAS_PASANTIAS}
            idAccessor="id"
            onRowClick={({ record }) => router.push(ROUTES.SGTH.PASANTIA(record.id))}
          />
        </Stack>
      )}
    </Stack>
  )
}
