'use client'

import { useState } from 'react'
import { Button, Group, Input, Slider, Stack, Text } from '@mantine/core'
import { IconCrop, IconRotateClockwise } from '@tabler/icons-react'
import Cropper, { type Area, type Point } from 'react-easy-crop'
import { ladoLargoDelRecorte, type Rotacion } from '@/lib/recortarImagen'
import type { DocumentoDeIdentidad } from '@/types/api'
import { LADO_LARGO_MINIMO, PROPORCION_CEDULA } from '../constants/misDocumentosIdentidad'
import classes from './CapturaDocumento.module.css'

interface Props {
  url: string
  documento: DocumentoDeIdentidad
  procesando: boolean
  onListo: (area: Area, rotacion: Rotacion) => void
  onOtra: () => void
}

/** Un cuarto de vuelta a la derecha. */
const SIGUIENTE: Record<Rotacion, Rotacion> = { 0: 90, 90: 180, 180: 270, 270: 0 }

/**
 * El paso 2 de la guía de captura (diseño, 6.3): la foto detrás de un marco
 * que el servidor mueve, acerca y gira hasta que el documento lo llene.
 *
 * - Cédula: el marco tiene su proporción, 85,6 × 54 mm.
 * - Papeleta: la de la foto, porque su tamaño cambia de un proceso a otro.
 *
 * Si el recorte no alcanza el tamaño mínimo (regla 12), no deja seguir.
 */
export function EncuadreDocumento({ url, documento, procesando, onListo, onOtra }: Props) {
  const [encuadre, setEncuadre] = useState<Point>({ x: 0, y: 0 })
  const [zoom, setZoom] = useState(1)
  const [rotacion, setRotacion] = useState<Rotacion>(0)
  const [area, setArea] = useState<Area | null>(null)
  const [imagen, setImagen] = useState<{ ancho: number; alto: number } | null>(null)

  const esCedula = documento === 'cedula_identidad'
  const deLado = rotacion % 180 !== 0
  const proporcionFoto = imagen ? (deLado ? imagen.alto / imagen.ancho : imagen.ancho / imagen.alto) : 4 / 3
  const minimo = LADO_LARGO_MINIMO[documento]
  const ladoLargo = imagen && area ? ladoLargoDelRecorte(imagen, area) : null
  const chica = ladoLargo !== null && ladoLargo < minimo

  return (
    <Stack gap="sm">
      <Text size="sm">
        {esCedula
          ? 'Mueva y acerque la foto hasta que la cédula llene el marco. Si salió de lado, gírela.'
          : 'Acerque la foto hasta que el documento llene el marco, sin cortar sus bordes.'}
      </Text>

      <div className={classes.lienzo}>
        <Cropper
          image={url}
          crop={encuadre}
          zoom={zoom}
          rotation={rotacion}
          aspect={esCedula ? PROPORCION_CEDULA : proporcionFoto}
          onCropChange={setEncuadre}
          onZoomChange={setZoom}
          onCropComplete={(_, pixeles) => setArea(pixeles)}
          onMediaLoaded={(m) => setImagen({ ancho: m.naturalWidth, alto: m.naturalHeight })}
          showGrid
        />
      </div>

      <Input.Wrapper label="Acercar">
        <Slider value={zoom} onChange={setZoom} min={1} max={4} step={0.05} label={null} />
      </Input.Wrapper>

      {chica && (
        <Text size="sm" c="red">
          La foto es muy pequeña para leerse ({ladoLargo} píxeles; hacen falta {minimo}). Acerque menos la
          imagen, o tome la foto más cerca del documento.
        </Text>
      )}

      <Group justify="space-between" gap="sm">
        <Group gap="sm">
          <Button variant="default" leftSection={<IconRotateClockwise size={16} />}
            onClick={() => setRotacion(SIGUIENTE[rotacion])}>
            Girar
          </Button>
          <Button variant="subtle" onClick={onOtra}>Elegir otra</Button>
        </Group>
        <Button leftSection={<IconCrop size={16} />} loading={procesando}
          disabled={!area || chica} onClick={() => area && onListo(area, rotacion)}>
          Usar este encuadre
        </Button>
      </Group>
    </Stack>
  )
}
