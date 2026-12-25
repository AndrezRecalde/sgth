'use client'

import { useState } from 'react'
import { Button, Tabs } from '@mantine/core'
import { IconFileCertificate, IconFileDownload, IconFileExport, IconPlus, IconUserQuestion } from '@tabler/icons-react'
import { PageHeader, PageShell } from '@/components/ui'
import type { DeclaracionInformada, DeclaracionPorPresentar } from '@/types/api'
import type { DestinoDeDeclaraciones } from '../utils/destinoDeDeclaraciones'
import { ArchivoContraloriaModal } from './ArchivoContraloriaModal'
import { DeclaracionModal } from './DeclaracionModal'
import { DeclaracionesPorPresentar } from './DeclaracionesPorPresentar'
import { DeclaracionesRegistradas } from './DeclaracionesRegistradas'
import { EnviosDeDeclaraciones } from './EnviosDeDeclaraciones'

/** Cerrado, o para corregir una, para registrar la que falta o para una nueva. */
type Formulario = { corrige?: DeclaracionInformada; falta?: DeclaracionPorPresentar } | null

/**
 * Las declaraciones de todos los servidores, quién falta por presentar la suya y
 * los archivos que se suben cada mes a la Contraloría
 * (docs/diseno-declaraciones-juramentadas.md).
 */
export function DeclaracionesJuramentadasView({ destino = {} }: { destino?: DestinoDeDeclaraciones }) {
  const [pestana, setPestana] = useState<string>(destino.pestana ?? 'registradas')
  const [formulario, setFormulario] = useState<Formulario>(null)
  // Cambia en cada apertura: el archivo empieza siempre en el mes anterior.
  const [archivo, setArchivo] = useState({ abierto: false, vez: 0 })
  const cerrarArchivo = () => setArchivo((a) => ({ ...a, abierto: false }))
  const corregir = (corrige: DeclaracionInformada) => setFormulario({ corrige })

  const registrar = (
    <Button variant="light" leftSection={<IconPlus size={16} />} onClick={() => setFormulario({})}>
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
          <Tabs.Tab value="por-presentar" leftSection={<IconUserQuestion size={16} />}>Por presentar</Tabs.Tab>
          <Tabs.Tab value="envios" leftSection={<IconFileExport size={16} />}>Envíos</Tabs.Tab>
        </Tabs.List>
        {/* `keepMounted`: el tema desmonta la pestaña que no se ve, y al volver
            de otra se habrían perdido los filtros. */}
        <Tabs.Panel value="registradas" keepMounted>
          <DeclaracionesRegistradas inicial={destino} onEditar={corregir} registrar={registrar} />
        </Tabs.Panel>
        <Tabs.Panel value="por-presentar" keepMounted>
          <DeclaracionesPorPresentar
            activa={pestana === 'por-presentar'}
            mesInicial={destino.mes}
            onRegistrar={(falta) => setFormulario({ falta })}
          />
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
        onEditar={corregir}
      />
      {/* Después del archivo: se abre encima al corregir una de sus filas. */}
      <DeclaracionModal
        key={formulario?.corrige?.id ?? formulario?.falta?.id ?? 'nueva'}
        opened={formulario !== null}
        onClose={() => setFormulario(null)}
        initialValues={formulario?.corrige}
        falta={formulario?.falta}
        titular={(formulario?.corrige ?? formulario?.falta)?.servidor}
      />
    </PageShell>
  )
}
