<?php

namespace App\Services\Pasantias;

use App\Contracts\Comunicacion\IdentidadInstitucionalServiceInterface;
use App\Enums\EstadoPasantia;
use App\Enums\RolFirmaAccionPersonal;
use App\Enums\TipoCertificadoPasantia;
use App\Exceptions\ReglaNegocioException;
use App\Models\Pasantias\AsistenciaMensualPasantia;
use App\Models\Pasantias\EmisionCertificadoPasantia;
use App\Models\Pasantias\Pasantia;
use App\Services\Estructura\DependenciaDelDocumento;
use App\Services\Estructura\FirmanteOrganigramaService;
use App\Services\Expediente\FirmanteAccionPersonalService;
use App\Support\CargoSegunGenero;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * El certificado de culminación y la constancia de horas cumplidas
 * (docs/diseno-pasantias.md, 6.7). Copia el molde de `CertificadoLaboralService`:
 * código aleatorio con QR a la verificación pública, firmado por quien dirige
 * Talento Humano según el organigrama (D8) y con los datos sellados al emitir.
 * A diferencia del laboral, no vence: certifica algo que ya terminó.
 *
 * | La pasantía                                        | Se emite                   |
 * |----------------------------------------------------|----------------------------|
 * | Finalizada con el 80 % de asistencia (D5)          | El certificado             |
 * | Finalizada con menos del 80 % (D14)                | La constancia              |
 * | Terminada antes de tiempo (D7)                     | La constancia              |
 * | Terminada por incumplimiento (D7)                  | Nada                       |
 * | Registrada o anulada                               | Nada                       |
 */
class CertificadoPasantiaService
{
    /** Dice en qué tabla buscar el código al verificarlo: el laboral usa CL-. */
    public const PREFIJO = 'PP-';

    public function __construct(
        private AsistenciaPasantia $asistencia,
        private FirmanteAccionPersonalService $firmantes,
        private FirmanteOrganigramaService $organigrama,
        private IdentidadInstitucionalServiceInterface $identidad,
        private DependenciaDelDocumento $dependencias,
    ) {
    }

    /**
     * Qué documento corresponde hoy y por qué; sin documento, por qué no.
     *
     * @return array{tipo: ?TipoCertificadoPasantia, motivo: string}
     */
    public function disponible(Pasantia $pasantia): array
    {
        $pasantia->loadMissing('meses');
        $ninguno = fn (string $motivo) => ['tipo' => null, 'motivo' => $motivo];

        if ($pasantia->estado === EstadoPasantia::REGISTRADA) {
            return $ninguno('Se emite cuando la pasantía se cierra o se termina antes de tiempo.');
        }
        if ($pasantia->estado === EstadoPasantia::ANULADA) {
            return $ninguno('Esta pasantía está anulada: no se emite nada.');
        }
        if ($pasantia->motivo_terminacion && ! $pasantia->motivo_terminacion->daConstancia()) {
            return $ninguno('Terminó por incumplimiento: no se entrega la constancia de horas.');
        }
        $sinConfirmar = $this->asistencia->mesesSinConfirmar($pasantia);
        if ($sinConfirmar) {
            return $ninguno('Falta confirmar la asistencia de '.CierrePasantiaService::lista($sinConfirmar).'.');
        }

        $resumen = $this->asistencia->resumen($pasantia);
        if ($resumen['horas'] <= 0) {
            return $ninguno('No cumplió ninguna hora: no hay nada que hacer constar.');
        }

        return match (true) {
            $pasantia->estado === EstadoPasantia::TERMINADA => [
                'tipo'   => TipoCertificadoPasantia::CONSTANCIA,
                'motivo' => 'Terminó antes de tiempo: se entrega la constancia de las horas que cumplió.',
            ],
            $resumen['alcanza_minimo'] === true => [
                'tipo'   => TipoCertificadoPasantia::CERTIFICADO,
                'motivo' => "Cumplió la pasantía con el {$resumen['porcentaje']} % de asistencia.",
            ],
            default => [
                'tipo'   => TipoCertificadoPasantia::CONSTANCIA,
                'motivo' => "La asistencia fue del {$resumen['porcentaje']} %: no llega al ".AsistenciaPasantia::MINIMO.' %, '
                    .'así que se entrega la constancia de horas y no el certificado.',
            ],
        };
    }

    /**
     * Las actividades que propone el formulario: las de la última emisión, si
     * ya hubo una; si no, las anotadas mes a mes, y si no hay, las del plan.
     * Talento Humano las revisa antes de emitir: van impresas.
     */
    public function actividadesSugeridas(Pasantia $pasantia): string
    {
        $ultima = $pasantia->emisiones()->first();
        if ($ultima) {
            return (string) ($ultima->datos['actividades'] ?? '');
        }

        $mensuales = $pasantia->meses
            ->map(fn (AsistenciaMensualPasantia $m) => trim((string) $m->actividades))
            ->filter()
            ->values();

        return $mensuales->isNotEmpty() ? $mensuales->implode("\n") : trim((string) $pasantia->actividades_planificadas);
    }

    /**
     * Quién firmaría si se emitiera hoy: quien dirige Talento Humano según el
     * organigrama, o quien lo subrogue. Sin nadie, `motivo` dice por qué.
     *
     * @return array{nombre: ?string, cargo: string, cedula: ?string, motivo: ?string}
     */
    public function firmanteDeHoy(): array
    {
        $rol = RolFirmaAccionPersonal::RESPONSABLE_TALENTO_HUMANO;
        $firma = $this->firmantes->resolver($rol, now()->toDateString());
        $servidor = $firma['servidor'];
        // El cargo del catálogo trae su «/a»: se escribe con el género de quien
        // firma, y sin género queda como está (revisión de los PDF, M3). Se
        // sella así en la emisión, como el nombre.
        $cargo = CargoSegunGenero::escribir($firma['cargo'], $servidor?->genero);

        return [
            'nombre' => $servidor ? $this->organigrama->nombreCompleto($servidor) : null,
            'cargo'  => $firma['subrogado'] ? $cargo.' (S)' : $cargo,
            'cedula' => $servidor?->cedula,
            'motivo' => $this->firmantes->motivoSinResolver($rol, $servidor),
        ];
    }

    /**
     * Emite el documento que corresponda y lo deja registrado. Se puede volver
     * a emitir —por ejemplo, tras corregir un nombre—: cada emisión lleva su
     * código, y las anteriores siguen verificando con lo que decían.
     *
     * Sin nadie al frente de Talento Humano no se emite (decidido con el
     * usuario, 2026-12-07): es un documento oficial que se entrega fuera, y
     * saldría con la línea de firma sin nombre y un código que verifica como
     * auténtico. Como un acto de personal, que no se suscribe sin autoridad.
     */
    public function emitir(Pasantia $pasantia, string $actividades, int $userId): EmisionCertificadoPasantia
    {
        $disponible = $this->disponible($pasantia);
        if (! $disponible['tipo']) {
            throw new ReglaNegocioException($disponible['motivo']);
        }

        $firmante = $this->firmanteDeHoy();
        if ($firmante['nombre'] === null) {
            throw new ReglaNegocioException(self::sinFirmante($firmante['motivo']));
        }

        return EmisionCertificadoPasantia::create([
            'codigo'          => $this->generarCodigo(),
            'pasantia_id'     => $pasantia->id,
            'tipo'            => $disponible['tipo'],
            'emitido_por'     => $userId,
            'emitido_en'      => now(),
            'firmante_nombre' => $firmante['nombre'],
            'firmante_cargo'  => $firmante['cargo'],
            'firmante_cedula' => $firmante['cedula'],
            'datos'           => $this->fotografiar($pasantia, trim($actividades)),
        ]);
    }

    /** El PDF de una emisión, compuesto a partir de su foto. */
    public function pdf(EmisionCertificadoPasantia $emision): string
    {
        $pdf = app('dompdf.wrapper')
            ->setPaper('a4', 'portrait')
            ->loadView('pdf.pasantias.certificado', [
                'emision' => $emision,
                'datos'   => $emision->datos,
                'tipo'    => $emision->tipo,
                'horario' => self::horario($emision->datos),
                // El logo de cuando se emitió: reimprimirlo da el mismo papel.
                ...$this->identidad->paraDocumento($emision->emitido_en),
                // Y la unidad que certifica, con el nombre que tenía al emitir.
                // Una emisión de antes de guardarlo toma el de hoy.
                'dependencia' => $emision->datos['dependencia'] ?? $this->dependencias->talentoHumano(),
                'qrSrc'   => $this->qrDeVerificacion($emision),
            ]);

        // Sin el subconjunto, DejaVu pesa cerca de 1 MB por PDF (hallazgo del #665).
        $pdf->getDomPDF()->getOptions()->setIsFontSubsettingEnabled(true);

        return $pdf->output();
    }

    /** Lo que se responde al intentar emitir sin nadie al frente de Talento Humano. */
    public static function sinFirmante(?string $motivo): string
    {
        return 'Hoy no hay quien firme por Talento Humano: '
            .($motivo ? "{$motivo} " : '')
            .'Registre en el organigrama a quien dirige la unidad o a quien la subroga.';
    }

    public function nombreArchivo(EmisionCertificadoPasantia $emision): string
    {
        $nombre = $emision->tipo === TipoCertificadoPasantia::CERTIFICADO ? 'certificado-culminacion' : 'constancia-horas';

        return "{$nombre}_{$emision->datos['numero_documento']}_{$emision->codigo}.pdf";
    }

    /**
     * «De lunes a viernes, de 08:00 a 14:00»; con días sueltos, «los lunes y
     * miércoles, de 08:00 a 12:00».
     *
     * @param array<string, mixed> $datos
     */
    public static function horario(array $datos): string
    {
        $cuando = self::diasDeLaJornada($datos['dias_jornada'] ?? []);

        return $cuando === '' ? '' : ucfirst($cuando).", de {$datos['hora_entrada']} a {$datos['hora_salida']}";
    }

    /**
     * «de lunes a viernes», o con días sueltos «los lunes y miércoles», en
     * minúscula: así lo usan también el convenio y el oficio de aceptación.
     *
     * @param array<int, int|string> $dias
     */
    public static function diasDeLaJornada(array $dias): string
    {
        $nombres = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];
        $dias = array_values(array_unique(array_map('intval', $dias)));
        sort($dias);
        if ($dias === []) {
            return '';
        }

        $seguidos = count($dias) >= 3 && $dias === range($dias[0], end($dias));

        return $seguidos
            ? 'de '.$nombres[$dias[0]].' a '.$nombres[end($dias)]
            : 'los '.CierrePasantiaService::lista(array_map(fn (int $d) => $d >= 6 ? $nombres[$d].'s' : $nombres[$d], $dias));
    }

    /**
     * Lo que el documento dice, congelado. Si después se corrige el nombre o la
     * unidad, el papel entregado sigue verificando con lo suyo. Sin la
     * evaluación: la verificación pública no la enseña (diseño, 6.7).
     *
     * @return array<string, mixed>
     */
    private function fotografiar(Pasantia $pasantia, string $actividades): array
    {
        $pasantia->loadMissing(['pasante', 'institucion', 'unidad', 'meses']);
        $pasante = $pasantia->pasante;

        return [
            'nombre_completo'  => $pasante->nombreCompleto(),
            'tipo_documento'   => $pasante->tipo_documento,
            'numero_documento' => $pasante->numero_documento,
            'carrera'          => $pasantia->carrera,
            'nivel'            => $pasantia->nivel,
            'institucion'      => $pasantia->institucion?->nombre,
            'modalidad'        => $pasantia->modalidad->value,
            'unidad'           => $pasantia->unidad?->nombre,
            'desde'            => $pasantia->fecha_inicio->toDateString(),
            'hasta'            => $pasantia->fechaFin()->toDateString(),
            'dias_jornada'     => $pasantia->dias_jornada,
            'hora_entrada'     => substr((string) $pasantia->hora_entrada, 0, 5),
            'hora_salida'      => substr((string) $pasantia->hora_salida, 0, 5),
            'horas'            => $this->asistencia->resumen($pasantia)['horas'],
            'actividades'      => $actividades,
            // La unidad de Talento Humano de Estructura, que certifica: si
            // después cambia de nombre, el papel ya emitido no cambia
            // (revisión de los PDF, 2026-12-08).
            'dependencia'      => $this->dependencias->talentoHumano(),
        ];
    }

    /**
     * El QR que lleva a la página de verificación. Si falla, el documento sale
     * igual: el código va también escrito.
     */
    private function qrDeVerificacion(EmisionCertificadoPasantia $emision): ?string
    {
        try {
            // `margin(1)`: la zona de silencio que piden los lectores de QR.
            $svg = QrCode::format('svg')->size(120)->margin(1)->generate($emision->urlVerificacion());

            return $svg ? 'data:image/svg+xml;base64,'.base64_encode($svg) : null;
        } catch (\Throwable $e) {
            Log::warning('No se pudo generar el QR del certificado de pasantía', [
                'codigo' => $emision->codigo,
                'motivo' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /** Aleatorio, no correlativo: con un número de serie cualquiera adivina el siguiente. */
    private function generarCodigo(): string
    {
        do {
            $codigo = self::PREFIJO.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4));
        } while (EmisionCertificadoPasantia::where('codigo', $codigo)->exists());

        return $codigo;
    }
}
