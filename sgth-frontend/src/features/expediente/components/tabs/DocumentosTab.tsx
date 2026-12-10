'use client'

import Link from 'next/link'
import { Alert, Anchor, Button, Stack } from '@mantine/core'
import { useDisclosure } from '@mantine/hooks'
import { IconAlertTriangle, IconId, IconPaperclip, IconPlus } from '@tabler/icons-react'
import { DataState, SectionCard, SgthTable, notificar } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { guardarArchivo } from '@/lib/archivo'
import { plural } from '@/lib/plural'
import { useAuthStore } from '@/store/auth.store'
import { getApiErrorMessage } from '@/types/api'
import { useDocumentos } from '../../hooks/useDocumentos'
import { useDocumentoMutations } from '../../hooks/useDocumentoMutations'
import { useDocumentosPorValidar } from '../../hooks/useDocumentosPorValidar'
import { documentoService } from '../../services/documentoService'
import { getDocumentosColumns } from '../documentos.columns'
import { documentosQueFaltan } from '../../utils/documentosBasicos'
import { CertificadosEmitidosPanel } from '../CertificadosEmitidosPanel'
import { DocumentoModal } from '../DocumentoModal'
import type { DocumentoServidor } from '@/types/api'

interface Props { servidorId: number }

export function DocumentosTab({ servidorId }: Props) {
  const [opened, { open, close }] = useDisclosure(false)
  const { data: documentos = [], isLoading, error } = useDocumentos(servidorId)
  const { eliminar } = useDocumentoMutations(servidorId)
  // Subir, Talento Humano entero; borrar, solo admin-uath (decisión de TH del
  // 2026-10-03). Sin esto el asistente veía «Eliminar» y recibía 403. Subir va
  // con el permiso de la ruta desde el 2026-10-28, para que TI pueda quitárselo
  // a alguien desde Usuarios (docs/revision-permisos-sin-uso.md, D5).
  const puedeSubir = useAuthStore((s) => s.hasPermiso)('cargar-documentos')
  const puedeEliminar = useAuthStore((s) => s.hasRole)('admin-uath')
  // Lo que entregó desde el Portal y espera validación: solo para quien valida,
  // que es quien sube (docs/diseno-actualizacion-documentos-identidad.md, 7.4).
  const { data: porValidar = [] } = useDocumentosPorValidar({ servidor_id: servidorId }, puedeSubir)

  const descargar = async (doc: DocumentoServidor) => {
    try {
      guardarArchivo(
        await documentoService.descargar(servidorId, doc.id),
        doc.nombre_archivo,
      )
    } catch (e) {
      // El interceptor de axios solo atiende el 401: sin esto, un fallo
      // (archivo borrado del disco, sin permiso) no decía nada.
      notificar.error('No se pudo descargar el documento', getApiErrorMessage(e))
    }
  }

  const columns = getDocumentosColumns({
    onDescargar: descargar,
    onDelete: puedeEliminar ? (id) => eliminar.mutate(id) : undefined,
  })

  const faltan = documentosQueFaltan(documentos)

  return (
    <Stack gap="md">
      <SectionCard
        title="Documentos del expediente"
        actions={puedeSubir && (
          <Button size="xs" variant="light"
            leftSection={<IconPlus size={14} />} onClick={open}>
            Subir documento
          </Button>
        )}
      >
        {porValidar.length > 0 && (
          <Alert variant="light" color="ocean" icon={<IconId size={16} />} mb="md">
            {porValidar.length === 1
              ? 'Un documento que el servidor entregó desde el Portal espera validación. '
              : `${plural(porValidar.length, 'documento', 'documentos')} que el servidor entregó desde el Portal esperan validación. `}
            <Anchor component={Link} href={ROUTES.SGTH.DOCUMENTOS_POR_VALIDAR_DE(servidorId)} size="sm">
              Revisar
            </Anchor>
          </Alert>
        )}

        {/* Qué falta por anexar: revisarlo a ojo obligaba a conocer de memoria
            la lista de documentos básicos del expediente. */}
        {/* Con la consulta fallida la lista viene vacía: avisaba que faltaban
            los cuatro, encima del error. */}
        {!isLoading && !error && faltan.length > 0 && (
          <Alert
            variant="light"
            color="amber"
            icon={<IconAlertTriangle size={16} />}
            title={`Faltan ${faltan.length} de los documentos básicos`}
            mb="md"
          >
            Sin anexar: {faltan.join(', ')}.
          </Alert>
        )}

        <DataState
          loading={isLoading}
          error={error}
          empty={documentos.length === 0}
          skeletonRows={3}
          emptyProps={{
            icon: IconPaperclip,
            title: 'Sin documentos',
            description: 'Suba los documentos del expediente del servidor.',
            action: (
              <Button variant="light" leftSection={<IconPlus size={14} />} onClick={open}>
                Subir documento
              </Button>
            ),
          }}
        >
          <SgthTable records={documentos} columns={columns} minHeight={100} />
        </DataState>
      </SectionCard>

      <CertificadosEmitidosPanel servidorId={servidorId} />

      <DocumentoModal opened={opened} onClose={close} servidorId={servidorId} />
    </Stack>
  )
}
