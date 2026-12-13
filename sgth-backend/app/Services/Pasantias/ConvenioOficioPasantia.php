<?php

namespace App\Services\Pasantias;

use App\Enums\EstadoPasantia;
use App\Enums\ModalidadPasantia;
use App\Exceptions\ReglaNegocioException;
use App\Http\Resources\Pasantias\PasantiaResource;
use App\Models\Pasantias\Pasantia;
use App\Support\CargoSegunGenero;
use Carbon\CarbonInterface;

/**
 * El convenio individual y el oficio de aceptación (docs/diseno-pasantias.md,
 * 6.9; anexos A y B). La Procuraduría Síndica aprobó los dos modelos sin
 * cambios el 10 de diciembre de 2026: el texto de aquí es el de los anexos, y
 * un cambio de redacción se hace primero allá.
 *
 * Se arman al pedirlos, con los datos de ese día; no se emiten ni se guardan.
 * El convenio se imprime y se firma en papel, y Talento Humano sube el
 * firmado. El oficio se numera y firma en Quipux (DU6): aquí sale su texto y
 * un borrador en PDF.
 *
 * Un dato que falta no impide imprimir: deja una raya para llenarla a mano, y
 * `faltan` dice cuál es, para que Talento Humano lo complete antes si puede.
 */
class ConvenioOficioPasantia
{
    public const BLANCO = '__________';

    private const RELACIONES = [
        'pasante', 'institucion', 'convenio', 'unidad', 'tutor.puesto.cargo',
    ];

    public function __construct(private CertificadoPasantiaService $certificados)
    {
    }

    /**
     * Las cláusulas del convenio (anexo A), ya con los datos.
     *
     * @return array{
     *     titulo: string,
     *     clausulas: list<array{titulo: string, texto: ?string, items: list<string>, cierre: ?string}>,
     *     firmas: list<array{nombre: string, detalle: string, rotulo: string}>,
     *     faltan: list<string>,
     * }
     */
    public function convenio(Pasantia $pasantia, ?CarbonInterface $hoy = null): array
    {
        $this->comprobar($pasantia);
        $p = $pasantia;
        $pagada = $p->modalidad->esPagada();
        $faltan = [];
        $dato = function (?string $valor, string $falta) use (&$faltan): string {
            if (blank($valor)) {
                $faltan[] = $falta;

                return self::BLANCO;
            }

            return trim($valor);
        };

        $firmante = $this->certificados->firmanteDeHoy();
        $nombreFirmante = $dato($firmante['nombre'], 'Quien firma por el GADPE: '
            .($firmante['motivo'] ?? 'no hay nadie al frente de Talento Humano en el organigrama.'));
        $inst = $p->institucion->nombre;
        $estudiante = $p->pasante->nombreCompleto();

        $representante = '';
        $firmaRepresentante = null;
        if ($p->pasante->esMenorEn($p->fecha_inicio)) {
            $nombreRep = $dato($p->pasante->representante_nombre, 'Los datos del representante legal: el estudiante es menor de edad.');
            $docRep = $p->pasante->representante_documento ?: self::BLANCO;
            $representante = ", junto con su representante legal, {$nombreRep}, con cédula Nro. {$docRep}, por ser menor de edad";
            $firmaRepresentante = ['nombre' => $nombreRep, 'detalle' => "C.C. {$docRep}", 'rotulo' => 'Representante legal'];
        }

        $convenioMarco = $p->convenio
            ? "El GADPE y {$inst} suscribieron el convenio Nro. {$p->convenio->numero}"
                .($p->convenio->fecha_suscripcion ? ' el '.$this->fecha($p->convenio->fecha_suscripcion) : '').'. '
            : '';
        $quipux = $dato($p->oficio_aceptacion_quipux, 'El número de Quipux del oficio de aceptación: anótelo al corregir la práctica.');
        [$tutor, $cargoTutor] = $this->tutor($p, $dato);
        $tutorAcademico = $dato($p->tutor_academico_nombre, 'El nombre del tutor académico: corríjalo en la práctica.');

        $octava = $pagada
            ? 'El GADPE reconocerá al o la estudiante USD '.$this->monto($p->reconocimiento_mensual, $dato).' mensuales, valor no '
                .'menor a un tercio del salario básico unificado vigente, con cargo a la certificación presupuestaria Nro. '
                .$dato($p->certificacion_presupuestaria, 'El número de la certificación presupuestaria: corríjalo en la práctica.')
                .'. Además, lo o la afiliará al Instituto Ecuatoriano de Seguridad Social desde el primer día de la pasantía '
                .'y aportará la totalidad de lo correspondiente sobre un salario básico unificado, conforme a los artículos '
                .'11 y 12 del Instructivo General de Pasantías.'
            : 'Por su naturaleza académica, las prácticas no generan reconocimiento económico ni afiliación al Instituto '
                .'Ecuatoriano de Seguridad Social a cargo del GADPE.';

        $clausulas = [
            $this->clausula('Primera.- Comparecientes.',
                'Comparecen a la celebración del presente convenio, por una parte, el Gobierno Autónomo Descentralizado '
                ."Provincial de Esmeraldas, representado por {$nombreFirmante}, en su calidad de {$firmante['cargo']}, por "
                .'delegación de la máxima autoridad, a quien en adelante se denominará «el GADPE»; y, por otra parte, '
                ."{$estudiante}, con {$this->documento($p)}, {$this->estudianteDe($p)} de {$inst}, a quien en adelante se "
                ."denominará «el o la estudiante»{$representante}. Las partes, libre y voluntariamente, convienen en "
                .'celebrar el presente convenio al tenor de las siguientes cláusulas.'),
            $this->clausula('Segunda.- Antecedentes.', null, [
                'a) El artículo 59 de la Ley Orgánica del Servicio Público permite a las instituciones del Estado celebrar '
                .'convenios de pasantía y de práctica con estudiantes, y dispone que no generan relación de dependencia.',
                $pagada
                    ? 'b) El Instructivo General de Pasantías del Ministerio del Trabajo, expedido mediante Acuerdo '
                        .'Ministerial Nro. MDT-2017-0109 y sus reformas, regula las pasantías en el sector público.'
                    : ($p->institucion->esExtranjera()
                        // El reglamento del CES no rige a una extranjera: texto
                        // alterno, por confirmar con la Procuraduría (6.9).
                        ? "b) Las prácticas forman parte de la formación que el o la estudiante cursa en {$inst}, "
                            ."de {$p->institucion->pais}, y se rigen por la normativa de esa institución."
                        : 'b) Los artículos 42 y 44 del Reglamento de Régimen Académico del Consejo de Educación Superior '
                            .'regulan las prácticas preprofesionales.'),
                "c) {$convenioMarco}Mediante oficio Nro. {$p->oficio_institucion_numero} del "
                .$this->fecha($p->oficio_institucion_fecha).", {$inst} solicitó que el o la estudiante realice "
                .($pagada ? 'su pasantía' : 'sus prácticas').' en el GADPE, y la Dirección de Talento Humano lo aceptó '
                ."mediante oficio Nro. {$quipux}.",
            ]),
            $this->clausula('Tercera.- Objeto.',
                'El GADPE recibe al o la estudiante para que realice '.$this->objeto($p->modalidad).', con el fin de '
                .'aplicar los conocimientos de su formación y desarrollar las destrezas propias de su carrera.'),
            $this->clausula('Cuarta.- Lugar y unidad.',
                "Las actividades se realizarán en la unidad {$p->unidad->nombre} del GADPE, en la ciudad de Esmeraldas."),
            $this->clausula('Quinta.- Actividades.',
                'El o la estudiante realizará únicamente las siguientes actividades, afines a su formación:',
                array_map(fn (string $a) => "– {$a}", $this->actividades($p)),
                'Cualquier actividad distinta requerirá el acuerdo del tutor institucional y deberá ser afín a sus estudios.'),
            $this->clausula('Sexta.- Jornada y horario.',
                'El o la estudiante cumplirá una jornada de '.$this->horas($p->horasDiarias()).' horas diarias, '
                .$this->jornada($p).', sin superar treinta horas a la semana. Si las actividades lo requieren, el tutor '
                .'podrá planificar una jornada diferenciada en fines de semana o feriados, que se contará dentro de ese '
                .'límite.'),
            $this->clausula('Séptima.- Duración.',
                'El presente convenio rige desde el '.$this->fecha($p->fecha_inicio).' hasta el '
                .$this->fecha($p->fecha_fin_prevista)
                .($p->horas_requeridas
                    ? ", período en el que el o la estudiante deberá cumplir {$p->horas_requeridas} horas, según lo "
                        ."dispuesto por {$inst}"
                    : '')
                .'. Podrá ampliarse por acuerdo escrito de las partes'.($pagada ? ' sin superar seis meses en total' : '').'.'),
            $this->clausula('Octava.- Reconocimiento económico y afiliación.', $octava),
            $this->clausula('Novena.- Derechos y obligaciones.', null, [
                'Del GADPE: a) designar un tutor institucional; b) dar al o la estudiante, el primer día, la inducción '
                .'sobre la misión, la estructura y los procesos de la unidad; c) proveer los medios y las condiciones de '
                .'seguridad para sus actividades; d) llevar el registro de su asistencia; e) evaluarlo o evaluarla al '
                .'terminar; f) emitir el certificado de culminación o la constancia de horas que corresponda; y, g) darle '
                .'un trato respetuoso, sin discriminación ni acoso.',
                'Del o la estudiante: a) cumplir las actividades y el horario convenidos; b) firmar a diario la entrada y '
                .'la salida en la hoja de control de asistencia; c) avisar con anticipación a su tutor las faltas y '
                .'justificarlas con el respaldo correspondiente; d) sujetarse al reglamento interno, al código de ética y '
                .'a las políticas del GADPE, en lo que sea aplicable; e) guardar reserva sobre la información que conozca '
                .'por sus actividades; f) cuidar los bienes y medios que se le asignen; y, g) entregar a su tutor el '
                .'formato de evaluación de su institución educativa.',
            ]),
            $this->clausula('Décima.- Control y seguimiento.',
                "El tutor institucional es {$tutor}, {$cargoTutor}, designado por el jefe de la unidad. Registrará la "
                .'asistencia y las actividades del o la estudiante y lo o la evaluará al terminar. El tutor académico, '
                ."designado por {$inst}, es {$tutorAcademico}. La Dirección de Talento Humano supervisará el "
                .'cumplimiento de este convenio.'),
            $this->clausula('Undécima.- Inexistencia de relación laboral.',
                'El presente convenio no origina relación laboral ni de dependencia, no genera derechos ni obligaciones '
                .'laborales o administrativas, y no da derecho a indemnización alguna. El o la estudiante no ingresa al '
                .'servicio público.'),
            $this->clausula('Duodécima.- Terminación.',
                'El convenio termina por: a) cumplimiento del plazo; b) mutuo acuerdo; c) renuncia escrita del o la '
                .'estudiante; d) pedido de la institución educativa; e) abandono o faltas injustificadas reiteradas; f) '
                .'incumplimiento de las obligaciones de este convenio; o, g) terminación del convenio entre el GADPE y la '
                .'institución educativa. En los casos c a g, el GADPE lo comunicará por escrito a la institución '
                .'educativa.'),
            $this->clausula('Décima tercera.- Certificado.',
                'Al terminar, si el o la estudiante cuenta con la evaluación de su tutor y con al menos el ochenta por '
                .'ciento de asistencia, la Dirección de Talento Humano le entregará un certificado de culminación con el '
                .'período, la jornada, las horas cumplidas y las actividades ejecutadas. En los demás casos, salvo '
                .'terminación por incumplimiento, se le entregará una constancia de las horas cumplidas.'),
            $this->clausula('Décima cuarta.- Aceptación.',
                'Las partes aceptan el contenido del presente convenio y, para constancia, lo firman en dos ejemplares de '
                .'igual valor, en la ciudad de Esmeraldas, el '.$this->fecha($hoy ?? now()).'.'),
        ];

        return [
            'titulo'    => 'Convenio individual de '.($pagada ? 'pasantía' : 'prácticas preprofesionales')
                .' entre el Gobierno Autónomo Descentralizado Provincial de Esmeraldas y '.$estudiante,
            'clausulas' => $clausulas,
            'firmas'    => array_values(array_filter([
                ['nombre' => $nombreFirmante, 'detalle' => $firmante['cargo'], 'rotulo' => 'Por el GADPE'],
                ['nombre' => $estudiante, 'detalle' => $this->siglaDocumento($p).' '.$p->pasante->numero_documento, 'rotulo' => 'El o la estudiante'],
                $firmaRepresentante,
            ])),
            'faltan'    => array_values(array_unique($faltan)),
        ];
    }

    /**
     * El oficio de aceptación (anexo B). `texto` es lo que se pega en Quipux:
     * desde «De mi consideración» hasta la despedida. El número, la fecha, el
     * destinatario y la firma los pone Quipux.
     *
     * @return array{
     *     asunto: string,
     *     destinatario: array{nombre: string, cargo: string, institucion: string},
     *     saludo: string,
     *     parrafos: list<string>,
     *     condiciones: list<string>,
     *     cierre: string,
     *     despedida: string,
     *     texto: string,
     *     firmante: array{nombre: ?string, cargo: string},
     *     faltan: list<string>,
     * }
     */
    public function oficio(Pasantia $pasantia): array
    {
        $this->comprobar($pasantia);
        $p = $pasantia;
        $pagada = $p->modalidad->esPagada();
        $faltan = [];
        $dato = function (?string $valor, string $falta) use (&$faltan): string {
            if (blank($valor)) {
                $faltan[] = $falta;

                return self::BLANCO;
            }

            return trim($valor);
        };
        [$tutor, $cargoTutor] = $this->tutor($p, $dato);

        $parrafo = "En atención al oficio Nro. {$p->oficio_institucion_numero} del ".$this->fecha($p->oficio_institucion_fecha)
            .', comunico a usted que el Gobierno Autónomo Descentralizado Provincial de Esmeraldas acepta a '
            ."{$p->pasante->nombreCompleto()}, con {$this->documento($p)}, {$this->estudianteDe($p)}, para que realice "
            .($pagada ? 'su pasantía' : 'sus prácticas preprofesionales')
            ." en la unidad {$p->unidad->nombre}, en las siguientes condiciones:";
        $condiciones = array_values(array_filter([
            'Período: del '.$this->fecha($p->fecha_inicio).' al '.$this->fecha($p->fecha_fin_prevista)
                .($p->horas_requeridas ? ", para cumplir {$p->horas_requeridas} horas" : '').'.',
            'Horario: '.$this->jornada($p).'.',
            "Tutor institucional: {$tutor}, {$cargoTutor}.",
            $pagada
                ? 'Reconocimiento económico: USD '.$this->monto($p->reconocimiento_mensual, $dato).' mensuales, con '
                    .'afiliación al Instituto Ecuatoriano de Seguridad Social desde el primer día.'
                : null,
        ]));
        $cierre = 'El primer día, el o la estudiante deberá presentarse en la Dirección de Talento Humano con la hoja de '
            .'control de asistencia y el formato de evaluación de su institución. Al terminar, la Dirección de Talento '
            .'Humano emitirá el certificado de culminación, siempre que cumpla al menos el ochenta por ciento de '
            .'asistencia y cuente con la evaluación de su tutor institucional.';
        $saludo = 'De mi consideración:';
        $despedida = 'Con sentimientos de distinguida consideración.';
        $firmante = $this->certificados->firmanteDeHoy();

        return [
            'asunto'       => 'Aceptación de '.($pagada ? 'la pasantía' : 'las prácticas preprofesionales').' de '
                .$p->pasante->nombreCompleto(),
            'destinatario' => [
                'nombre'      => $p->oficio_institucion_firmante,
                'cargo'       => $p->oficio_institucion_cargo,
                'institucion' => $p->institucion->nombre,
            ],
            'saludo'       => $saludo,
            'parrafos'     => [$parrafo],
            'condiciones'  => $condiciones,
            'cierre'       => $cierre,
            'despedida'    => $despedida,
            'texto'        => implode("\n\n", [
                $saludo,
                $parrafo,
                implode("\n", array_map(fn (string $c) => "- {$c}", $condiciones)),
                $cierre,
                $despedida,
            ]),
            'firmante'     => ['nombre' => $firmante['nombre'], 'cargo' => $firmante['cargo']],
            'faltan'       => array_values(array_unique($faltan)),
        ];
    }

    public function cargar(Pasantia $pasantia): Pasantia
    {
        return $pasantia->loadMissing(self::RELACIONES);
    }

    private function comprobar(Pasantia $pasantia): void
    {
        if ($pasantia->estado === EstadoPasantia::ANULADA) {
            throw new ReglaNegocioException('Esta pasantía está anulada: no se generan su convenio ni su oficio de aceptación.');
        }
        $this->cargar($pasantia);
    }

    /** @return array{titulo: string, texto: ?string, items: list<string>, cierre: ?string} */
    private function clausula(string $titulo, ?string $texto, array $items = [], ?string $cierre = null): array
    {
        return ['titulo' => $titulo, 'texto' => $texto, 'items' => $items, 'cierre' => $cierre];
    }

    /** Nombre y cargo del tutor; sin tutor designado, rayas y el aviso. */
    private function tutor(Pasantia $p, \Closure $dato): array
    {
        $tutor = $p->tutor;
        $nombre = $dato(PasantiaResource::nombreDe($tutor), 'El tutor institucional: desígnelo en la ficha.');
        $cargo = $tutor
            ? (CargoSegunGenero::escribir($tutor->puesto?->cargo?->nombre, $tutor->genero) ?: self::BLANCO)
            : self::BLANCO;

        return [$nombre, $cargo];
    }

    /** «estudiante de quinto semestre de la carrera de Contabilidad», sin el nivel si no se anotó. */
    private function estudianteDe(Pasantia $p): string
    {
        return 'estudiante'.(filled($p->nivel) ? ' de '.trim($p->nivel) : '').' de la carrera de '.trim($p->carrera);
    }

    private function documento(Pasantia $p): string
    {
        return ($p->pasante->tipo_documento === 'cedula' ? 'cédula de ciudadanía' : 'pasaporte')
            .' Nro. '.$p->pasante->numero_documento;
    }

    private function siglaDocumento(Pasantia $p): string
    {
        return $p->pasante->tipo_documento === 'cedula' ? 'C.C.' : 'Pasaporte';
    }

    private function objeto(ModalidadPasantia $modalidad): string
    {
        return match ($modalidad) {
            ModalidadPasantia::PASANTIA              => 'su pasantía',
            ModalidadPasantia::PRACTICA_LABORAL      => 'sus prácticas preprofesionales laborales',
            ModalidadPasantia::SERVICIO_COMUNITARIO  => 'sus prácticas de servicio comunitario',
            ModalidadPasantia::PRACTICA_BACHILLERATO => 'sus prácticas de bachillerato',
        };
    }

    /** «de lunes a viernes, de 08:00 a 14:00». */
    private function jornada(Pasantia $p): string
    {
        return CertificadoPasantiaService::diasDeLaJornada($p->dias_jornada ?? [])
            .', de '.substr((string) $p->hora_entrada, 0, 5).' a '.substr((string) $p->hora_salida, 0, 5);
    }

    /**
     * Las actividades del plan, una por renglón. Se quitan las viñetas que
     * trae el texto, porque el documento pone las suyas.
     *
     * @return list<string>
     */
    private function actividades(Pasantia $p): array
    {
        return collect(preg_split('/\R/u', (string) $p->actividades_planificadas))
            ->map(fn (string $linea) => trim(preg_replace('/^\s*(?:[-–•*·]|\d+[.)])\s*/u', '', $linea)))
            ->filter()
            ->values()
            ->all();
    }

    private function horas(float $horas): string
    {
        return rtrim(rtrim(number_format($horas, 2, '.', ''), '0'), '.');
    }

    private function monto(mixed $valor, \Closure $dato): string
    {
        return $valor === null
            ? $dato(null, 'El reconocimiento económico mensual: corríjalo en la práctica.')
            : number_format((float) $valor, 2, '.', ',');
    }

    private function fecha(CarbonInterface|string $fecha): string
    {
        return AsistenciaPasantia::fechaEnLetras(\Illuminate\Support\Carbon::parse($fecha));
    }
}
