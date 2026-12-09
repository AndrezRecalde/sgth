<?php

namespace App\Services\Expediente\DocumentosIdentidad;

use App\Enums\DocumentoDeIdentidad;
use App\Exceptions\ReglaNegocioException;
use App\Models\Expediente\EntregaDocumento;
use App\Models\Expediente\Servidor;
use Illuminate\Support\Facades\Storage;

/**
 * El PDF que entra al expediente cuando se valida una entrega en fotos
 * (docs/diseno-actualizacion-documentos-identidad.md, regla 11): la cédula,
 * con el frente y el reverso en una página, o la papeleta. Así el expediente
 * guarda siempre un PDF con la misma forma, sin pedirle al servidor que lo
 * arme.
 *
 * Las fotos se reducen a 2000 píxeles en el lado largo, que ya es lo que
 * manda la guía de captura; lo que llega por el API sin pasar por ella se
 * reduce aquí. Un PNG con transparencia queda sobre blanco.
 */
final class PdfDeDocumentoIdentidad
{
    private const DISCO = 'local';

    private const LADO_MAXIMO = 2000;

    /** Cuánto ocupa cada foto en la hoja, en centímetros (A4 con 2 cm de margen). */
    private const CAJA = [
        'cedula_identidad'  => ['ancho' => 15.0, 'alto' => 9.5],
        'papeleta_votacion' => ['ancho' => 17.0, 'alto' => 20.0],
    ];

    public function armar(EntregaDocumento $entrega, Servidor $servidor): string
    {
        $documento = $entrega->tipo_documento;
        $caja = self::CAJA[$documento->value];
        $esCedula = $documento === DocumentoDeIdentidad::CEDULA;

        $caras = [[
            'etiqueta' => $esCedula ? 'Anverso' : null,
            ...$this->preparar($entrega->archivo_ruta, $caja['ancho'], $caja['alto']),
        ]];

        if ($entrega->reverso_ruta) {
            $caras[] = [
                'etiqueta' => 'Reverso',
                ...$this->preparar($entrega->reverso_ruta, $caja['ancho'], $caja['alto']),
            ];
        }

        $pdf = app('dompdf.wrapper')
            ->setPaper('a4', 'portrait')
            ->loadView('pdf.expediente.documento-identidad', [
                'titulo' => $esCedula ? $documento->etiqueta() : ($entrega->tipo_certificado?->etiqueta() ?? $documento->etiqueta()),
                'nombre' => trim(implode(' ', array_filter([
                    $servidor->apellido, $servidor->segundo_apellido, $servidor->nombre, $servidor->segundo_nombre,
                ]))),
                'cedula' => $servidor->cedula,
                'caras'  => $caras,
                'nota'   => $this->nota($entrega),
            ]);

        // Sin esto, DejaVu entera pesa cerca de 1 MB por PDF (hallazgo del #665).
        $pdf->getDomPDF()->getOptions()->setIsFontSubsettingEnabled(true);

        return $pdf->output();
    }

    /**
     * La foto como JPEG en un data URI, con el tamaño que ocupa en la hoja.
     *
     * @return array{src: string, ancho_cm: float, alto_cm: float}
     */
    private function preparar(string $ruta, float $cajaAncho, float $cajaAlto): array
    {
        $original = @imagecreatefromstring((string) Storage::disk(self::DISCO)->get($ruta));
        if ($original === false) {
            throw new ReglaNegocioException('No se pudo leer la foto de esta entrega: recházela con el motivo «No se lee».');
        }

        $ancho = imagesx($original);
        $alto = imagesy($original);
        $escala = min(1, self::LADO_MAXIMO / max($ancho, $alto));
        $anchoFinal = max(1, (int) round($ancho * $escala));
        $altoFinal = max(1, (int) round($alto * $escala));

        $lienzo = imagecreatetruecolor($anchoFinal, $altoFinal);
        imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
        imagecopyresampled($lienzo, $original, 0, 0, 0, 0, $anchoFinal, $altoFinal, $ancho, $alto);

        ob_start();
        imagejpeg($lienzo, null, 88);
        $jpeg = (string) ob_get_clean();

        $proporcion = $anchoFinal / $altoFinal;
        $anchoCm = $cajaAncho;
        $altoCm = $anchoCm / $proporcion;
        if ($altoCm > $cajaAlto) {
            $altoCm = $cajaAlto;
            $anchoCm = $altoCm * $proporcion;
        }

        return [
            'src'      => 'data:image/jpeg;base64,'.base64_encode($jpeg),
            'ancho_cm' => round($anchoCm, 2),
            'alto_cm'  => round($altoCm, 2),
        ];
    }

    private function nota(EntregaDocumento $entrega): string
    {
        $nota = 'Entregada por el servidor desde el Portal del SGTH el '.$entrega->created_at->format('d/m/Y')
            .' y validada por Talento Humano el '.now()->format('d/m/Y').'.';

        if ($entrega->tipo_documento === DocumentoDeIdentidad::CEDULA && $entrega->fecha_vencimiento) {
            $nota .= ' Caduca el '.$entrega->fecha_vencimiento->format('d/m/Y').'.';
        }

        if (filled($entrega->numero_documento)) {
            $nota .= ' Número: '.$entrega->numero_documento.'.';
        }

        return $nota;
    }
}
