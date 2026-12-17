'use client'

import { useState } from 'react'
import { Select, Tabs } from '@mantine/core'
import {
  IconBuildingBank, IconDoorExit, IconFileReport, IconFileText, IconHourglass, IconInbox, IconMailForward, IconSignature,
  IconStack2, IconUserMinus, IconUserOff, IconUserPlus, type Icon,
} from '@tabler/icons-react'
import { useContainedInput } from '@/hooks/useContainedInput'
import { SelectorServidorCategoria } from '@/features/expediente/components/SelectorServidorCategoria'
import { MovimientoModal } from '@/features/expediente/components/MovimientoModal'
import { BandejaAccionesPersonal } from '@/features/expediente/components/BandejaAccionesPersonal'
import { FirmantesPanel } from '@/features/expediente/components/FirmantesPanel'
import { AusenciasTemporalesPanel } from '@/features/expediente/components/AusenciasTemporalesPanel'
import { PeriodosDePruebaPanel } from '@/features/expediente/components/PeriodosDePruebaPanel'
import { AutoridadesElectasPanel } from '@/features/expediente/components/AutoridadesElectasPanel'
import { TerminacionesObrerosPanel } from '@/features/expediente/components/TerminacionesObrerosPanel'
import { ActosEnLotePanel } from '@/features/expediente/components/ActosEnLotePanel'
import { DesvinculacionesPanel } from '@/features/expediente/components/DesvinculacionesPanel'
import { ReporteSiithPanel } from '@/features/expediente/components/ReporteSiithPanel'
import { ContratoColectivoPanel } from '@/features/expediente/components/ContratoColectivoPanel'
import { SolicitudesDelPortalPanel } from '@/features/expediente/components/SolicitudesDelPortalPanel'
import { usePuedePrepararAccion } from '@/features/expediente/hooks/usePuedePrepararAccion'
import { usePuedeRegistrarActoDeAutoridad } from '@/features/expediente/hooks/usePuedeRegistrarActoDeAutoridad'
import type { FamiliaDelCatalogo } from '@/types/api'
import { useServidorDeBusqueda } from '@/features/expediente/hooks/useServidorDeBusqueda'
import { PageHeader, PageShell } from '@/components/ui'

interface Seccion {
  value: string
  label: string
  icono: Icon
  /** Quién la ve; sin esto, todos los que entran a la pantalla. */
  pide?: 'preparar' | 'actoDeAutoridad'
}

/**
 * Las pestañas de la pantalla, en una sola lista: de ella salen la cinta de
 * pestañas y el selector del teléfono, para que no ofrezcan cosas distintas.
 */
const SECCIONES: Seccion[] = [
  { value: 'bandeja', label: 'Bandeja de acciones', icono: IconInbox },
  // La pestaña de registrar es de quien prepara acciones (diseño, 6.3). A
  // quien solo suscribe o registra le queda la bandeja.
  { value: 'nueva', label: 'Nueva acción de personal', icono: IconUserPlus, pide: 'preparar' },
  // Renuncias, licencias y jubilaciones pedidas desde el portal (fase 6.3b).
  { value: 'solicitudes', label: 'Solicitudes del portal', icono: IconMailForward, pide: 'preparar' },
  { value: 'ausencias', label: 'Ausencias y reemplazos', icono: IconUserOff },
  { value: 'prueba', label: 'Períodos de prueba', icono: IconHourglass },
  // Toda la pestaña va con `registrar-acto-autoridad` (D3): quien no lo tiene
  // recibía un 403 del servidor y una pestaña con un error donde no tenía
  // nada que hacer.
  { value: 'autoridades', label: 'Autoridades electas', icono: IconBuildingBank, pide: 'actoDeAutoridad' },
  { value: 'terminaciones-obreros', label: 'Terminaciones de obreros', icono: IconUserMinus },
  { value: 'lotes', label: 'Actos en lote', icono: IconStack2 },
  { value: 'desvinculaciones', label: 'Desvinculaciones', icono: IconDoorExit },
  { value: 'reporte-siith', label: 'Reporte SIITH/SUT', icono: IconFileReport },
  { value: 'contrato-colectivo', label: 'Contrato colectivo', icono: IconFileText },
  { value: 'firmantes', label: 'Firmantes', icono: IconSignature },
]

export function seccionesVisibles(
  { puedePreparar, puedeActoAutoridad }: { puedePreparar: boolean; puedeActoAutoridad: boolean },
): Seccion[] {
  return SECCIONES.filter((s) => (s.pide === 'preparar' ? puedePreparar
    : s.pide === 'actoDeAutoridad' ? puedeActoAutoridad
      : true))
}

interface Props {
  /**
   * `?seccion=` y `?estado=` de la URL, tal cual: las filas del Inicio de
   * Talento Humano abren así una sección, o la bandeja en un estado.
   */
  seccion?: string
  estado?: string
}

export function AccionesPersonalView({ seccion: seccionDeLaUrl, estado }: Props = {}) {
  /*
  | Se guarda el id, no una copia del servidor.
  |
  | Con la copia, lo que decide qué acciones caben —si tiene vínculo vigente y
  | con qué nombramiento— se congelaba al elegirlo: anulada una cesación, que
  | devuelve el vínculo, el formulario seguía ofreciendo solo «Ingreso» y las
  | demás familias en gris, y solo se corrigía recargando la página entera.
  | Pasaba en las dos direcciones, también tras registrar la cesación
  | (hallazgo N11).
  |
  | Derivado de la consulta, el servidor se refresca solo cuando una acción de
  | personal invalida su clave, que es justo cuando puede haber cambiado.
  */
  const [servidorId, setServidorId] = useState<number | null>(null)
  const { data: servidor = null } = useServidorDeBusqueda(servidorId)

  const puedePreparar = usePuedePrepararAccion()
  const puedeActoAutoridad = usePuedeRegistrarActoDeAutoridad()
  const secciones = seccionesVisibles({ puedePreparar, puedeActoAutoridad })
  const [seccionElegida, setSeccion] = useState(seccionDeLaUrl ?? 'bandeja')
  // Una sección que no existe o que el permiso esconde —un enlace guardado por
  // otra persona— abre la bandeja, no una pantalla sin pestaña.
  const seccion = secciones.some((s) => s.value === seccionElegida) ? seccionElegida : 'bandeja'
  const contained = useContainedInput()

  /**
   * La familia elegida es lo que abre el formulario: no hace falta un
   * disclosure aparte, y así no puede quedar abierto sin familia ni con la de
   * la vez anterior.
   */
  const [familia, setFamilia] = useState<FamiliaDelCatalogo | null>(null)

  /**
   * Cerrar el formulario devuelve al grid con el servidor todavía elegido.
   * Limpiarlo obligaba a buscarlo de nuevo tras cancelar por error, y dejaba
   * el buscador mostrando un nombre que ya no estaba seleccionado.
   */
  const handleCerrar = () => setFamilia(null)

  return (
    <PageShell>
      <PageHeader
        title="Acciones de Personal"
        description="Registre nuevas acciones y revise las que esperan aprobación de Talento Humano"
      />

      {/* Sin esto Mantine monta las cuatro pestañas de golpe y la pantalla
          arranca pidiendo la bandeja, las ausencias y los firmantes aunque
          solo se vaya a mirar una. La ficha del servidor ya lo hacía así. */}
      <Tabs
        value={seccion}
        onChange={(v) => { if (v) setSeccion(v) }}
        keepMounted={false}
      >
        {/* En un teléfono, doce pestañas son una cinta que se recorre de lado
            sin ver dónde se está; ahí la lista cede su sitio a un selector con
            las mismas opciones (regla 06, «Pestañas»). Lo decide el CSS, no
            `useMediaQuery`, para que el servidor y el navegador pinten lo mismo. */}
        <Select
          label="Sección"
          hiddenFrom="sm"
          mb="md"
          data={secciones.map(({ value, label }) => ({ value, label }))}
          value={seccion}
          onChange={(v) => { if (v) setSeccion(v) }}
          allowDeselect={false}
          {...contained}
        />
        <Tabs.List mb="md" visibleFrom="sm">
          {secciones.map(({ value, label, icono: Icono }) => (
            <Tabs.Tab key={value} value={value} leftSection={<Icono size={16} />}>
              {label}
            </Tabs.Tab>
          ))}
        </Tabs.List>

        <Tabs.Panel value="bandeja">
          <BandejaAccionesPersonal estado={estado} />
        </Tabs.Panel>

        <Tabs.Panel value="solicitudes">
          <SolicitudesDelPortalPanel />
        </Tabs.Panel>

        <Tabs.Panel value="nueva">
          <SelectorServidorCategoria
            servidor={servidor}
            onServidorChange={(s) => setServidorId(s?.id ?? null)}
            onFamiliaSeleccionada={setFamilia}
          />

          {/* El mismo formulario de Registrar acción de personal, con la
              familia ya elegida: cualquier acción pide los mismos datos, y el
              ingreso suma los de la contratación. */}
          {servidor && familia && (
            <MovimientoModal
              opened
              onClose={handleCerrar}
              servidorId={servidor.id}
              tipoNombramiento={servidor.contrato_vigente?.tipo_nombramiento}
              sinVinculo={servidor.pendiente_vinculacion === true}
              ultimoNombramiento={servidor.ultimo_nombramiento}
              admiteRestitucion={servidor.admite_restitucion === true}
              supuestoProvisional={servidor.contrato_vigente?.supuesto_provisional}
              familia={familia.codigo}
              titulo={`${familia.etiqueta} — ${[servidor.apellido, servidor.nombre].filter(Boolean).join(' ')}`}
            />
          )}
        </Tabs.Panel>

        <Tabs.Panel value="ausencias">
          <AusenciasTemporalesPanel />
        </Tabs.Panel>

        <Tabs.Panel value="prueba">
          <PeriodosDePruebaPanel />
        </Tabs.Panel>

        <Tabs.Panel value="autoridades">
          <AutoridadesElectasPanel />
        </Tabs.Panel>

        <Tabs.Panel value="terminaciones-obreros">
          <TerminacionesObrerosPanel />
        </Tabs.Panel>

        {/* Los obreros: el incremento en lote y el contrato colectivo (fase 4.6). */}
        <Tabs.Panel value="lotes">
          <ActosEnLotePanel />
        </Tabs.Panel>

        <Tabs.Panel value="contrato-colectivo">
          <ContratoColectivoPanel />
        </Tabs.Panel>

        <Tabs.Panel value="desvinculaciones">
          <DesvinculacionesPanel />
        </Tabs.Panel>

        <Tabs.Panel value="reporte-siith">
          <ReporteSiithPanel />
        </Tabs.Panel>

        <Tabs.Panel value="firmantes">
          <FirmantesPanel />
        </Tabs.Panel>
      </Tabs>
    </PageShell>
  )
}
