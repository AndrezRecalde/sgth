<?php

use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\DeclaracionJuramentada;
use App\Models\Expediente\Servidor;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/*
| Las declaraciones juramentadas para la Contraloría: las comparten las pruebas
| de la pantalla (DeclaracionesContraloriaTest) y las de los envíos
| (EnviosDeclaracionesTest).
*/

const RUTA_DECLARACIONES = '/api/v1/expediente/declaraciones-juramentadas';

/** La sesión de Talento Humano y lo que usan las demás funciones. Va en el `beforeEach`. */
function prepararDeclaraciones(object $prueba): void
{
    Storage::fake('local');
    Role::firstOrCreate(['name' => 'admin-uath', 'guard_name' => 'sanctum']);
    $prueba->uath = User::factory()->create();
    $prueba->uath->assignRole('admin-uath');
    $prueba->actingAs($prueba->uath, 'sanctum');

    $prueba->unidad = unidadDePrueba(['nombre' => 'Unidad de Declaraciones']);
    $prueba->cargos = [];
    $prueba->cedulas = 0;
}

/** Un servidor con una cédula que cumple el dígito verificador. */
function declaranteDePrueba(object $prueba, string $apellido, string $nombre = 'Ana', ?string $cedula = null): Servidor
{
    if ($cedula === null) {
        $nueve = '08'.str_pad((string) ++$prueba->cedulas, 7, '0', STR_PAD_LEFT);
        $suma = 0;
        foreach (str_split($nueve) as $i => $digito) {
            $producto = $digito * ($i % 2 === 0 ? 2 : 1);
            $suma += $producto > 9 ? $producto - 9 : $producto;
        }
        $cedula = $nueve.((10 - $suma % 10) % 10);
    }

    return Servidor::forceCreate([
        'cedula' => $cedula, 'nombre' => $nombre, 'apellido' => $apellido,
        'unidad_administrativa_id' => $prueba->unidad->id, 'regimen_laboral' => 'losep', 'estado' => true,
    ]);
}

function vinculoDeclaradoDePrueba(object $prueba, Servidor $servidor, string $modalidad, string $cargo, string $desde, ?string $hasta = null, ?string $estado = null): ContratoServidor
{
    return ContratoServidor::create([
        'servidor_id' => $servidor->id, 'tipo_nombramiento' => $modalidad,
        'unidad_administrativa_id' => $prueba->unidad->id,
        'puesto_id' => ($prueba->cargos[$cargo] ??= puestoDePrueba($prueba->unidad, $cargo))->id,
        'fecha_inicio' => $desde,
        // La base no admite estas tres sin fecha de término.
        'fecha_fin' => $hasta ?? (in_array($modalidad, ['servicios_ocasionales', 'servicios_profesionales', 'eleccion_popular'], true) ? '2026-12-31' : null),
        'estado' => $estado ?? ($hasta === null ? 'vigente' : 'terminado'),
    ]);
}

function declaracionDePrueba(Servidor $servidor, string $tipo, string $fecha, string $codigo, array $mas = []): DeclaracionJuramentada
{
    return DeclaracionJuramentada::create([
        'servidor_id' => $servidor->id, 'tipo_declaracion' => $tipo,
        'fecha_declaracion' => $fecha, 'codigo_barras' => $codigo, ...$mas,
    ]);
}

/** Tantas declaraciones como códigos, cada una de un servidor con su vínculo. */
function declaracionesDePrueba(object $prueba, string $fecha, string ...$codigos): array
{
    return array_map(function (string $codigo) use ($prueba, $fecha) {
        $servidor = declaranteDePrueba($prueba, "Apellido {$codigo}");
        vinculoDeclaradoDePrueba($prueba, $servidor, 'nombramiento_permanente', 'Analista', '2025-01-02');

        return declaracionDePrueba($servidor, 'periodica', $fecha, $codigo);
    }, $codigos);
}

/** Genera el archivo con todo lo que está por informar hasta ese día, y devuelve el id del envío. */
function generarEnvio(object $prueba, string $desde = '2026-01-01', string $hasta = '2026-01-31', ?array $ids = null): int
{
    $ids ??= array_column($prueba->getJson(RUTA_DECLARACIONES."/revision?hasta={$hasta}")->assertOk()->json('datos'), 'id');

    return $prueba->postJson(RUTA_DECLARACIONES.'/envios', ['desde' => $desde, 'hasta' => $hasta, 'declaraciones' => $ids])
        ->assertCreated()->json('datos.id');
}

/** El contenido del archivo guardado de un envío. */
function textoDelEnvio(object $prueba, int $envio): string
{
    return $prueba->get(RUTA_DECLARACIONES."/envios/{$envio}/archivo")->assertOk()->streamedContent();
}

/** Las líneas del archivo que se genera, cada una partida en sus ocho campos. */
function lineasDelArchivo(object $prueba, string $desde = '2026-01-01', string $hasta = '2026-01-31'): array
{
    return array_map(
        fn (string $l) => explode('|', $l),
        explode("\n", textoDelEnvio($prueba, generarEnvio($prueba, $desde, $hasta))),
    );
}

/** Deja una declaración ya informada, para que no entre en el archivo. */
function informarDePrueba(object $prueba, DeclaracionJuramentada $declaracion, string $fecha): int
{
    $dia = $declaracion->fecha_declaracion->toDateString();
    $envio = generarEnvio($prueba, $dia, $dia, [$declaracion->id]);
    $prueba->putJson(RUTA_DECLARACIONES."/envios/{$envio}/subido", ['subido_en' => $fecha])->assertOk();

    return $envio;
}
