<?php

namespace Tests\Feature\Pasantias;

use App\Enums\RegimenLaboral;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Models\Pasantias\InstitucionEducativa;
use App\Models\Pasantias\Pasante;
use App\Models\Pasantias\Pasantia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Pasantías: los reportes (docs/diseno-pasantias.md, 6.10 y anexo C). Las
| tarjetas del listado, su Excel, el Excel para el Ministerio del Trabajo y
| los indicadores de equidad. Ninguno cuenta las anuladas.
|
| Hoy es el 10 de diciembre de 2026. María (dos prácticas: una cerrada en
| octubre y otra en curso), Pedro (pasantía del Ministerio, por iniciar, sin
| tutor, con discapacidad) y una pasantía anulada de Pedro, que no cuenta.
*/
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 09:00'));
    foreach (['admin-uath', 'asistente-uath', 'auditor', 'servidor'] as $rol) {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'sanctum']);
    }
    (require database_path('migrations/2027_01_08_000000_crear_permisos_de_pasantias.php'))->up();

    $unidad = unidadDePrueba(['nombre' => 'Dirección de Planificación']);
    $servidor = Servidor::create([
        'cedula' => '1700000601', 'nombre' => 'Ana', 'apellido' => 'Tutora', 'regimen_laboral' => RegimenLaboral::LOSEP,
        'estado' => true, 'puesto_id' => puestoDePrueba($unidad)->id, 'unidad_administrativa_id' => $unidad->id,
    ]);
    ContratoServidor::create([
        'servidor_id' => $servidor->id, 'tipo_nombramiento' => 'nombramiento_permanente', 'unidad_administrativa_id' => $unidad->id,
        'puesto_id' => $servidor->puesto_id, 'fecha_inicio' => '2024-01-02', 'estado' => 'vigente', 'remuneracion' => 1000,
    ]);
    $this->th = User::factory()->create(['servidor_id' => $servidor->id]);
    $this->th->assignRole('asistente-uath');
    $this->auditor = User::factory()->create();
    $this->auditor->assignRole('auditor');
    $this->sinPermiso = User::factory()->create();
    $this->sinPermiso->assignRole('servidor');

    $inst = InstitucionEducativa::create(['nombre' => 'Universidad Técnica de Prueba', 'siglas' => 'UTP', 'tipo' => 'universidad']);
    $marco = ConvenioInstitucionEducativa::create([
        'institucion_educativa_id' => $inst->id, 'numero' => 'GADPE-UTP-01', 'modalidades' => ['pasantia', 'practica_laboral'],
        'fecha_suscripcion' => '2025-01-10', 'vigente_desde' => '2025-01-10', 'vigente_hasta' => '2027-01-09',
    ]);
    $maria = Pasante::create([
        'tipo_documento' => 'cedula', 'numero_documento' => '0801234567', 'nombres' => 'María José', 'apellidos' => 'Andrade Cortez',
        'genero' => 'femenino', 'fecha_nacimiento' => '2003-05-20', 'tiene_discapacidad' => false, 'autoidentificacion_etnica' => 'afroecuatoriano',
    ]);
    $pedro = Pasante::create([
        'tipo_documento' => 'cedula', 'numero_documento' => '0807654321', 'nombres' => 'Pedro', 'apellidos' => 'Zambrano Mina',
        'genero' => 'masculino', 'fecha_nacimiento' => '2002-01-15', 'tiene_discapacidad' => true, 'tipo_discapacidad' => 'fisica',
        'porcentaje_discapacidad' => 40, 'autoidentificacion_etnica' => 'mestizo',
    ]);
    $comun = [
        'institucion_educativa_id' => $inst->id, 'oficio_institucion_numero' => 'UTP-450', 'oficio_institucion_fecha' => '2026-07-25',
        'oficio_institucion_firmante' => 'Carlos Mina', 'oficio_institucion_cargo' => 'Decano', 'carrera' => 'Ingeniería en Sistemas',
        'unidad_administrativa_id' => $unidad->id, 'tutor_servidor_id' => $servidor->id, 'dias_jornada' => [1, 2, 3, 4, 5],
        'hora_entrada' => '08:00', 'hora_salida' => '14:00', 'actividades_planificadas' => 'Apoyo.', 'estado' => 'registrada',
    ];
    $this->cerrada = Pasantia::create([...$comun, 'pasante_id' => $maria->id, 'modalidad' => 'practica_laboral',
        'fecha_inicio' => '2026-08-03', 'fecha_fin_prevista' => '2026-10-30', 'estado' => 'finalizada',
        'fecha_fin_real' => '2026-10-30', 'cerrada_en' => '2026-11-02 10:00']);
    $this->enCurso = Pasantia::create([...$comun, 'pasante_id' => $maria->id, 'modalidad' => 'practica_laboral',
        'nivel' => 'octavo semestre', 'fecha_inicio' => '2026-12-07', 'fecha_fin_prevista' => '2027-02-26', 'convenio_id' => $marco->id]);
    $this->pagada = Pasantia::create([...$comun, 'pasante_id' => $pedro->id, 'modalidad' => 'pasantia', 'tutor_servidor_id' => null,
        'fecha_inicio' => '2027-01-04', 'fecha_fin_prevista' => '2027-04-30', 'reconocimiento_mensual' => 160.67, 'iess_entrada' => '2027-01-04']);
    Pasantia::create([...$comun, 'pasante_id' => $pedro->id, 'modalidad' => 'practica_laboral',
        'fecha_inicio' => '2026-12-01', 'fecha_fin_prevista' => '2027-01-29', 'estado' => 'anulada', 'motivo_anulacion' => 'Duplicada.',
        'anulada_por' => $this->th->id, 'anulada_en' => '2026-12-02 09:00']);

    // Lo descargado, abierto con PhpSpreadsheet.
    $this->libro = function (string $url) {
        $respuesta = $this->actingAs($this->th, 'sanctum')->get($url)->assertOk();

        return [$respuesta, IOFactory::load($respuesta->baseResponse->getFile()->getPathname())];
    };
});

it('las tarjetas del listado: situaciones, sin tutor y convenios por vencer', function () {
    $this->actingAs($this->auditor, 'sanctum')->getJson('/api/v1/pasantias/reportes/tarjetas')->assertOk()
        ->assertJsonPath('datos', [
            'en_curso' => 1, 'por_iniciar' => 1, 'por_cerrar' => 0, 'sin_tutor' => 1, 'convenios_por_vencer' => 1,
        ]);
});

it('los indicadores cuentan a cada estudiante una vez por grupo, sin las anuladas', function () {
    $datos = $this->actingAs($this->th, 'sanctum')
        ->getJson('/api/v1/pasantias/reportes/indicadores?desde=2026-08-01&hasta=2027-04-30')->assertOk()->json('datos');
    $grupo = fn (string $clave) => collect($datos['grupos'])->firstWhere('clave', $clave)['filas'];

    expect($datos['pasantias'])->toBe(3)
        ->and($datos['estudiantes'])->toBe(2)
        ->and(collect($datos['grupos'])->pluck('clave')->all())
            ->toBe(['modalidad', 'institucion', 'unidad', 'carrera', 'genero', 'discapacidad', 'etnia'])
        ->and($grupo('modalidad'))->toBe([
            ['etiqueta' => 'Pasantía (Ministerio del Trabajo)', 'total' => 1],
            ['etiqueta' => 'Práctica preprofesional laboral', 'total' => 1],
        ])
        ->and($grupo('institucion'))->toBe([['etiqueta' => 'Universidad Técnica de Prueba', 'total' => 2]])
        ->and($grupo('genero'))->toBe([['etiqueta' => 'Femenino', 'total' => 1], ['etiqueta' => 'Masculino', 'total' => 1]])
        ->and($grupo('discapacidad'))->toBe([['etiqueta' => 'Con discapacidad', 'total' => 1], ['etiqueta' => 'Sin discapacidad', 'total' => 1]])
        ->and($grupo('etnia'))->toBe([['etiqueta' => 'Afroecuatoriano/a', 'total' => 1], ['etiqueta' => 'Mestizo/a', 'total' => 1]]);

    // Solo enero: la cerrada de octubre no se cruza.
    $this->actingAs($this->th, 'sanctum')
        ->getJson('/api/v1/pasantias/reportes/indicadores?desde=2027-01-01&hasta=2027-01-31&modalidades[]=practica_laboral')
        ->assertOk()->assertJsonPath('datos.pasantias', 1)->assertJsonPath('datos.estudiantes', 1);

    $this->actingAs($this->th, 'sanctum')->getJson('/api/v1/pasantias/reportes/indicadores?desde=2027-01-31&hasta=2027-01-01')
        ->assertStatus(422)->assertJsonValidationErrors(['hasta'], 'errores');
});

it('el Excel del Ministerio sigue el anexo C, sin anuladas, con el resumen', function () {
    [$respuesta, $libro] = ($this->libro)('/api/v1/pasantias/reportes/ministerio?desde=2026-12-01&hasta=2027-04-30');
    /** @var Spreadsheet $libro */
    $hoja = $libro->getSheetByName('Pasantes');

    expect($respuesta->headers->get('content-disposition'))->toContain('pasantes_2026-12-01_2027-04-30.xlsx')
        ->and($libro->getSheetNames())->toBe(['Pasantes', 'Resumen'])
        ->and($hoja->getCell('A1')->getValue())->toBe('Listado de pasantes y practicantes')
        ->and($hoja->getCell('A4')->getValue())->toBe('Período: del 01/12/2026 al 30/04/2027 · Modalidades: todas')
        ->and($hoja->getCell('A5')->getValue())->toBe('Generado el 10/12/2026 09:00 por Tutora Ana')
        ->and($hoja->getCell('A7')->getValue())->toBe('N.º')
        ->and($hoja->getCell('AB7')->getValue())->toBe('Asistencia (%)')
        // Por apellidos: Andrade antes que Zambrano. La anulada no sale.
        ->and($hoja->getCell('D8')->getValue())->toBe('Andrade Cortez')
        ->and($hoja->getCell('D9')->getValue())->toBe('Zambrano Mina')
        ->and($hoja->getCell('A10')->getValue())->toBeNull()
        // La cédula como texto, con su cero.
        ->and($hoja->getCell('C8')->getValue())->toBe('0801234567')
        ->and($hoja->getCell('C8')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($hoja->getCell('P8')->getValue())->toBe('GADPE-UTP-01')
        ->and($hoja->getCell('S8')->getFormattedValue())->toBe('07/12/2026')
        ->and($hoja->getCell('V8')->getValue())->toBe('De lunes a viernes, de 08:00 a 14:00')
        ->and($hoja->getCell('W8')->getValue())->toBeIn([null, ''])
        ->and($hoja->getCell('Z8')->getValue())->toBe('En curso')
        // La pasantía del Ministerio: el reconocimiento y el aviso al IESS; sin tutor.
        ->and($hoja->getCell('I9')->getValue())->toBe('Discapacidad Física, 40 %')
        ->and($hoja->getCell('R9')->getValue())->toBeIn([null, ''])
        ->and($hoja->getCell('W9')->getValue())->toBe(160.67)
        ->and($hoja->getCell('X9')->getFormattedValue())->toBe('04/01/2027')
        ->and($hoja->getCell('Z9')->getValue())->toBe('Por iniciar');

    $resumen = $libro->getSheetByName('Resumen')->rangeToArray('A7:C20', null, false, false);
    expect(array_values(array_filter($resumen, fn ($f) => $f[0] !== null)))->toContain(
        ['Modalidad', 'Pasantía (Ministerio del Trabajo)', 1],
        ['Discapacidad', 'Con discapacidad', 1],
        ['Total', 'Estudiantes distintos', 2],
    );

    // Con una modalidad elegida, solo esa.
    [, $soloPasantia] = ($this->libro)('/api/v1/pasantias/reportes/ministerio?desde=2026-12-01&hasta=2027-04-30&modalidades[]=pasantia');
    expect($soloPasantia->getSheetByName('Pasantes')->getCell('D8')->getValue())->toBe('Zambrano Mina')
        ->and($soloPasantia->getSheetByName('Pasantes')->getCell('A9')->getValue())->toBeNull()
        ->and($soloPasantia->getSheetByName('Pasantes')->getCell('A4')->getValue())
            ->toEndWith('Modalidades: Pasantía (Ministerio del Trabajo)');
});

it('el Excel del listado trae lo mismo que la pantalla con esos filtros', function () {
    [$respuesta, $libro] = ($this->libro)('/api/v1/pasantias/reportes/listado?modalidad=practica_laboral');
    $hoja = $libro->getActiveSheet();

    // Las más nuevas primero, como el listado; la anulada sí sale, como en la pantalla.
    expect($respuesta->headers->get('content-disposition'))->toContain('pasantias_2026-12-10.xlsx')
        ->and($hoja->getCell('A2')->getValue())->toBe('Filtros: Modalidad: Práctica preprofesional laboral')
        ->and($hoja->getCell('B6')->getValue())->toBe('0801234567')
        ->and($hoja->getCell('L6')->getValue())->toBe('En curso')
        ->and($hoja->getCell('L7')->getValue())->toBe('Anulada')
        ->and($hoja->getCell('L8')->getValue())->toBe('Finalizada')
        ->and($hoja->getCell('A9')->getValue())->toBeNull();

    $this->actingAs($this->th, 'sanctum')->getJson('/api/v1/pasantias/reportes/listado?situacion=otra')
        ->assertStatus(422)->assertJsonValidationErrors(['situacion'], 'errores');
});

it('los reportes piden ver-pasantias', function () {
    foreach (['tarjetas', 'listado', 'ministerio?desde=2026-12-01&hasta=2026-12-31', 'indicadores?desde=2026-12-01&hasta=2026-12-31'] as $ruta) {
        $this->actingAs($this->sinPermiso, 'sanctum')->getJson("/api/v1/pasantias/reportes/{$ruta}")->assertForbidden();
        $this->actingAs($this->auditor, 'sanctum')->get("/api/v1/pasantias/reportes/{$ruta}")->assertOk();
    }
});
