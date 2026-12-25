'use client'

import { useState } from 'react'
import { Stack, Text } from '@mantine/core'
import { IconFileExport } from '@tabler/icons-react'
import { DataState, PAGINACION_ES, SgthTable, confirmar } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import type { EnvioDeclaraciones } from '@/types/api'
import { useEnvioMutations, useEnviosDeDeclaraciones } from '../hooks/useEnviosDeDeclaraciones'
import { MarcarEnvioSubidoModal } from './MarcarEnvioSubidoModal'
import { getEnviosDeDeclaracionesColumns } from './enviosDeDeclaraciones.columns'

const rango = (e: EnvioDeclaraciones) => `${formatFecha(e.desde)} al ${formatFecha(e.hasta)}`

/**
 * «Envíos»: qué archivos se generaron para la Contraloría y cuáles ya se
 * subieron (docs/diseno-declaraciones-juramentadas.md, 4.4).
 */
export function EnviosDeDeclaraciones({ generar }: { generar: React.ReactNode }) {
  const [page, setPage] = useState(1)
  const [porMarcar, setPorMarcar] = useState<EnvioDeclaraciones | null>(null)
  const { data, isLoading, error, refetch } = useEnviosDeDeclaraciones(page)
  const { descargar, quitarSubido, descartar } = useEnvioMutations()
  const envios = data?.data ?? []

  const columnas = getEnviosDeDeclaracionesColumns({
    onDescargar: (e) => descargar.mutate(e.id),
    onMarcarSubido: setPorMarcar,
    onQuitarSubido: (e) => confirmar({
      title: 'Quitar la marca de subido',
      message: `El archivo del ${rango(e)} vuelve a estar por subir, y sus declaraciones dejan de figurar como informadas.`,
      confirmLabel: 'Quitar la marca',
      onConfirm: () => quitarSubido.mutateAsync(e.id),
    }),
    onDescartar: (e) => confirmar({
      title: 'Descartar el archivo',
      message: `Las declaraciones del archivo del ${rango(e)} vuelven a estar por informar y entrarán en el siguiente que genere. Descártelo solo si no lo subió a la Contraloría.`,
      confirmLabel: 'Descartar',
      destructiva: true,
      onConfirm: () => descartar.mutateAsync(e.id),
    }),
  })

  return (
    <Stack gap="md">
      <Text size="sm" c="dimmed">
        Cuando la Contraloría acepte un archivo, márquelo como subido. Si rechaza alguna fila, corrija esa
        declaración, descarte el archivo y genere otro.
      </Text>

      <DataState
        loading={isLoading}
        error={error}
        empty={envios.length === 0}
        page={page}
        errorTitle="No se pudieron cargar los archivos"
        onRetry={() => void refetch()}
        emptyProps={{
          icon: IconFileExport,
          title: 'Todavía no se ha generado ningún archivo',
          description: 'Aquí queda una copia de cada archivo para la Contraloría, con las declaraciones que llevó.',
          action: generar,
        }}
      >
        <SgthTable
          records={envios}
          columns={columnas}
          totalRecords={data?.total ?? 0}
          recordsPerPage={15}
          page={page}
          onPageChange={setPage}
          {...PAGINACION_ES}
          minHeight={160}
        />
      </DataState>

      {porMarcar && <MarcarEnvioSubidoModal envio={porMarcar} onClose={() => setPorMarcar(null)} />}
    </Stack>
  )
}
