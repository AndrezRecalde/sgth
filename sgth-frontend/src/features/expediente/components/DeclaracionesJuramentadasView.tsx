'use client'

import { useState } from 'react'
import { Button, Tabs } from '@mantine/core'
import { IconFileCertificate, IconFileDownload, IconFileExport, IconPlus } from '@tabler/icons-react'
import { PageHeader, PageShell } from '@/components/ui'
import type { DeclaracionInformada } from '@/types/api'
import { ArchivoContraloriaModal } from './ArchivoContraloriaModal'
import { DeclaracionModal } from './DeclaracionModal'
import { DeclaracionesRegistradas } from './DeclaracionesRegistradas'
import { EnviosDeDeclaraciones } from './EnviosDeDeclaraciones'

/**
 * Las declaraciones de todos los servidores y los archivos que se suben cada
 * mes a la Contraloría (docs/diseno-declaraciones-juramentadas.md).
 */
export function DeclaracionesJuramentadasView() {
  const [pestana, setPestana] = useState('registradas')
  // `null` cerrado; `'nueva'` para registrar; una declaración para editarla.
  const [formulario, setFormulario] = useState<DeclaracionInformada | 'nueva' | null>(null)
  // Cambia en cada apertura: el archivo empieza siempre en el mes anterior.
  const [archivo, setArchivo] = useState({ abierto: false, vez: 0 })
  const enEdicion = formulario === 'nueva' ? null : formulario
  const cerrarArchivo = () => setArchivo((a) => ({ ...a, abierto: false }))

  const registrar = (
    <Button variant="light" leftSection={<IconPlus size={16} />} onClick={() => setFormulario('nueva')}>
      Registrar declaración
    </Button>
  )
  const generar = (
    <Button
      variant="default"
      leftSection={<IconFileDownload size={16} />}
      onClick={() => setArchivo(({ vez }) => ({ abierto: true, vez: vez + 1 }))}
    >
      Generar archivo
    </Button>
  )

  return (
    <PageShell>
      <PageHeader
        title="Declaraciones juramentadas"
        description="Las de todos los servidores, y el archivo que se sube a la Contraloría en los diez primeros días de cada mes."
        actions={<>{generar}{registrar}</>}
      />

      <Tabs value={pestana} onChange={(v) => { if (v) setPestana(v) }}>
        <Tabs.List mb="md">
          <Tabs.Tab value="registradas" leftSection={<IconFileCertificate size={16} />}>Registradas</Tabs.Tab>
          <Tabs.Tab value="envios" leftSection={<IconFileExport size={16} />}>Envíos</Tabs.Tab>
        </Tabs.List>
        {/* `keepMounted`: el tema desmonta la pestaña que no se ve, y al volver
            de «Envíos» se habrían perdido los filtros. */}
        <Tabs.Panel value="registradas" keepMounted>
          <DeclaracionesRegistradas onEditar={setFormulario} registrar={registrar} />
        </Tabs.Panel>
        <Tabs.Panel value="envios">
          <EnviosDeDeclaraciones generar={generar} />
        </Tabs.Panel>
      </Tabs>

      <ArchivoContraloriaModal
        key={`archivo-${archivo.vez}`}
        opened={archivo.abierto}
        onClose={cerrarArchivo}
        onGenerado={() => { cerrarArchivo(); setPestana('envios') }}
        onEditar={setFormulario}
      />
      {/* Después del archivo: se abre encima al corregir una de sus filas. */}
      <DeclaracionModal
        key={enEdicion?.id ?? 'nueva'}
        opened={formulario !== null}
        onClose={() => setFormulario(null)}
        initialValues={enEdicion}
        titular={enEdicion?.servidor}
      />
    </PageShell>
  )
}
