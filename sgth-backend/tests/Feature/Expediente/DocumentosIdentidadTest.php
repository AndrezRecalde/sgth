<?php

/*
| La cédula y la papeleta que el servidor entrega desde el Portal cuando
| Talento Humano las pide con una campaña, y su validación
| (docs/diseno-actualizacion-documentos-identidad.md, v2, 2026-12-09).
|
| El servidor entrega; Talento Humano archiva (regla del 2026-09-27). Nada de
| lo entregado está en el expediente hasta que se valida.
*/

use App\Enums\RegimenLaboral;
use App\Models\Expediente\CampanaDocumentos;
use App\Models\Expediente\DocumentoServidor;
use App\Models\Expediente\EntregaDocumento;
use App\Models\Expediente\Servidor;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    User::unguard();
    UnidadAdministrativa::unguard();
    Servidor::unguard();

    $this->seed(\Database\Seeders\RolPermisoSeeder::class);
    Storage::fake('local');
    $this->travelTo(Carbon::parse('2027-02-01 09:00'));

    $this->direccion = unidadDePrueba(['nombre' => 'Dirección de Obras']);
    $this->jefatura = unidadDePrueba(['nombre' => 'Jefatura de Vías', 'unidad_padre_id' => $this->direccion->id, 'nivel' => 2]);
    $this->planificacion = unidadDePrueba(['nombre' => 'Dirección de Planificación']);

    $cedula = 800007100;
    $this->nuevoServidor = function (string $apellido, UnidadAdministrativa $unidad, RegimenLaboral $regimen = RegimenLaboral::LOSEP, bool $activo = true) use (&$cedula) {
        return Servidor::create([
            'cedula'                    => '0'.(++$cedula),
            'nombre'                    => 'Rosa',
            'apellido'                  => $apellido,
            'unidad_administrativa_id'  => $unidad->id,
            'regimen_laboral'           => $regimen,
            'fecha_ingreso_institucion' => '2019-03-01',
            'estado'                    => $activo,
            'estado_civil'              => 'soltero',
        ]);
    };

    $this->usuarioDe = function (Servidor $servidor, string $rol) {
        $usuario = User::create([
            'email'        => uniqid('docid').'@example.com',
            'usuario_ti'   => uniqid('docid'),
            'password'     => bcrypt('123456'),
            'primer_login' => false,
            'servidor_id'  => $servidor->id,
        ]);
        $usuario->assignRole($rol);

        return $usuario;
    };

    // En la jefatura, que depende de la Dirección de Obras.
    $this->titular = ($this->nuevoServidor)('Titular', $this->jefatura);
    $this->obrero = ($this->nuevoServidor)('Obrero', $this->planificacion, RegimenLaboral::CODIGO_TRABAJO);
    $this->deTalentoHumano = ($this->nuevoServidor)('Directora', $this->planificacion);
    $this->deAsistencia = ($this->nuevoServidor)('Asistente', $this->planificacion);

    $this->usuarioTitular = ($this->usuarioDe)($this->titular, 'servidor');
    $this->usuarioObrero = ($this->usuarioDe)($this->obrero, 'servidor');
    $this->talentoHumano = ($this->usuarioDe)($this->deTalentoHumano, 'admin-uath');
    $this->asistente = ($this->usuarioDe)($this->deAsistencia, 'asistente-uath');

    $this->campana = fn (array $datos = []) => CampanaDocumentos::create([
        'nombre'          => 'Actualización 2027',
        'tipos_documento' => ['cedula_identidad', 'papeleta_votacion'],
        'alcance'         => ['unidades' => [], 'regimenes' => []],
        'abre_el'         => '2027-02-01',
        'cierra_el'       => '2027-03-02',
        'creada_por'      => $this->talentoHumano->id,
        ...$datos,
    ]);

    $this->foto = fn (int $ancho = 1200, int $alto = 760, string $nombre = 'foto.jpg') => UploadedFile::fake()->image($nombre, $ancho, $alto);

    $this->cedula = fn (array $cambios = []) => [
        'tipo_documento'    => 'cedula_identidad',
        'archivo'           => ($this->foto)(),
        'reverso'           => ($this->foto)(),
        'fecha_vencimiento' => '2031-05-20',
        ...$cambios,
    ];

    $this->papeleta = fn (array $cambios = []) => [
        'tipo_documento'   => 'papeleta_votacion',
        'archivo'          => ($this->foto)(1300, 900),
        'tipo_certificado' => 'votacion',
        'numero_documento' => 'CNE-778812',
        ...$cambios,
    ];

    $this->entregar = fn (User $usuario, array $datos) => $this->actingAs($usuario, 'sanctum')
        ->postJson('/api/v1/autoservicio/mis-documentos-identidad/entregas', $datos);

    $this->miPortal = fn (User $usuario) => $this->actingAs($usuario, 'sanctum')
        ->getJson('/api/v1/autoservicio/mis-documentos-identidad');

    $this->validar = fn (int $id, ?User $quien = null) => $this->actingAs($quien ?? $this->talentoHumano, 'sanctum')
        ->postJson("/api/v1/expediente/documentos-por-validar/{$id}/validar");

    $this->rechazar = fn (int $id, string $motivo = 'No se lee', ?User $quien = null) => $this->actingAs($quien ?? $this->talentoHumano, 'sanctum')
        ->postJson("/api/v1/expediente/documentos-por-validar/{$id}/rechazar", ['motivo' => $motivo]);

    $this->guardarCampana = fn (array $datos = []) => $this->actingAs($this->talentoHumano, 'sanctum')
        ->postJson('/api/v1/expediente/campanas-documentos', [
            'nombre'          => 'Papeleta 2027',
            'tipos_documento' => ['papeleta_votacion'],
            'alcance'         => ['unidades' => [], 'regimenes' => []],
            'abre_el'         => '2027-02-01',
            'cierra_el'       => '2027-03-02',
            ...$datos,
        ]);
});

// ── Las campañas ────────────────────────────────────────────────

it('abre una campaña desde hoy y fija la lista con la unidad, sus dependencias y el régimen', function () {
    ($this->nuevoServidor)('Inactiva', $this->jefatura, activo: false);
    $obreroDeObras = ($this->nuevoServidor)('ObreroObras', $this->direccion, RegimenLaboral::CODIGO_TRABAJO);

    $respuesta = ($this->guardarCampana)([
        'alcance' => ['unidades' => [$this->direccion->id], 'regimenes' => ['losep']],
    ])->assertCreated()
        ->assertJsonPath('datos.estado', 'abierta')
        ->assertJsonPath('datos.alcance.unidades.0.nombre', 'Dirección de Obras');

    $campana = CampanaDocumentos::findOrFail($respuesta->json('datos.id'));

    // La titular está en la jefatura, que depende de la dirección; el obrero
    // de Obras no es LOSEP y la inactiva no cuenta.
    expect($campana->alcance_fijado_en)->not->toBeNull()
        ->and($campana->alcanzados()->pluck('servidores.id')->all())->toBe([$this->titular->id])
        ->and($campana->alcanzados()->whereKey($obreroDeObras->id)->exists())->toBeFalse();
});

it('una programada no deja entregar ni fija la lista hasta el día que abre', function () {
    $campana = ($this->campana)(['abre_el' => '2027-02-10', 'cierra_el' => '2027-03-10']);

    // La papeleta: la cédula se ofrece aunque no haya campaña (D2).
    ($this->entregar)($this->usuarioTitular, ($this->papeleta)())
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Talento Humano no tiene abierto un pedido de papeleta de votación.');
    expect($campana->fresh()->alcance_fijado_en)->toBeNull();

    $this->travelTo(Carbon::parse('2027-02-10 08:00'));

    ($this->entregar)($this->usuarioTitular, ($this->papeleta)())->assertCreated();
    expect($campana->fresh()->alcance_fijado_en)->not->toBeNull()
        ->and($campana->alcanzados()->count())->toBe(4);
});

it('no abre una campaña en el pasado', function () {
    ($this->guardarCampana)(['abre_el' => '2027-01-31'])
        ->assertStatus(422)
        ->assertJsonPath('errores.abre_el.0', 'La fecha de apertura no puede ser anterior a hoy.');
});

it('no deja dos campañas del mismo documento sobre las mismas personas a la vez (T2)', function () {
    ($this->campana)(['nombre' => 'Papeleta de Obras', 'tipos_documento' => ['papeleta_votacion'], 'alcance' => ['unidades' => [$this->direccion->id], 'regimenes' => []]]);

    // La jefatura cuelga de Obras: se cruzan.
    ($this->guardarCampana)(['alcance' => ['unidades' => [$this->jefatura->id], 'regimenes' => []]])
        ->assertStatus(422)
        ->assertJsonPath('mensaje', fn (string $m) => str_contains($m, '«Papeleta de Obras»'));

    // Otra dirección, u otro documento, o después del cierre: no se cruzan.
    ($this->guardarCampana)(['alcance' => ['unidades' => [$this->planificacion->id], 'regimenes' => []]])->assertCreated();
    ($this->guardarCampana)(['tipos_documento' => ['cedula_identidad']])->assertCreated();
    ($this->guardarCampana)(['abre_el' => '2027-03-03', 'cierra_el' => '2027-03-20'])->assertCreated();
});

it('de una abierta solo cambian el nombre y las instrucciones', function () {
    $campana = ($this->campana)();
    $datos = [
        'nombre'          => 'Actualización de documentos 2027',
        'instrucciones'   => 'La papeleta de la consulta popular.',
        'tipos_documento' => ['papeleta_votacion', 'cedula_identidad'],
        'alcance'         => ['unidades' => [], 'regimenes' => []],
        'abre_el'         => '2027-02-01',
        'cierra_el'       => '2027-03-02',
    ];
    $ruta = "/api/v1/expediente/campanas-documentos/{$campana->id}";

    $this->actingAs($this->talentoHumano, 'sanctum')->putJson($ruta, $datos)
        ->assertOk()
        ->assertJsonPath('datos.nombre', 'Actualización de documentos 2027');

    $this->actingAs($this->talentoHumano, 'sanctum')
        ->putJson($ruta, [...$datos, 'alcance' => ['unidades' => [$this->direccion->id], 'regimenes' => []]])
        ->assertStatus(422)
        ->assertJsonPath('mensaje', fn (string $m) => str_contains($m, 'solo se cambian el nombre y las instrucciones'));
});

it('se prorroga y se cierra solo abierta, y se elimina solo programada', function () {
    $abierta = ($this->campana)();
    $programada = ($this->campana)(['tipos_documento' => ['cedula_identidad'], 'abre_el' => '2027-04-01', 'cierra_el' => '2027-04-30']);
    $base = '/api/v1/expediente/campanas-documentos';
    $this->actingAs($this->talentoHumano, 'sanctum');

    $this->postJson("{$base}/{$abierta->id}/prorrogar", ['cierra_el' => '2027-03-01'])
        ->assertStatus(422)
        ->assertJsonPath('errores.cierra_el.0', 'La nueva fecha de cierre tiene que ser posterior al 02/03/2027.');
    $this->postJson("{$base}/{$abierta->id}/prorrogar", ['cierra_el' => '2027-03-15'])
        ->assertOk()
        ->assertJsonPath('datos.cierra_el', '2027-03-15');

    $this->deleteJson("{$base}/{$abierta->id}")->assertStatus(422);
    $this->postJson("{$base}/{$programada->id}/cerrar")->assertStatus(422);

    $this->postJson("{$base}/{$abierta->id}/cerrar")
        ->assertOk()
        ->assertJsonPath('datos.estado', 'cerrada');
    $this->deleteJson("{$base}/{$programada->id}")->assertOk();
    expect(CampanaDocumentos::find($programada->id))->toBeNull();

    // Cerrada, ya no se entrega.
    ($this->entregar)($this->usuarioTitular, ($this->papeleta)())->assertStatus(422);
});

it('la vista previa dice a cuántos alcanzaría, cuántos no tienen cuenta y con qué se cruza', function () {
    ($this->nuevoServidor)('SinCuenta', $this->jefatura);
    ($this->campana)(['nombre' => 'Cédula 2027', 'tipos_documento' => ['cedula_identidad']]);

    $this->actingAs($this->talentoHumano, 'sanctum')
        ->postJson('/api/v1/expediente/campanas-documentos/vista-previa', [
            'tipos_documento' => ['cedula_identidad'],
            'alcance'         => ['unidades' => [$this->direccion->id]],
            'abre_el'         => '2027-02-15',
            'cierra_el'       => '2027-02-28',
        ])
        ->assertOk()
        ->assertJsonPath('datos.alcanzaria', 2)
        ->assertJsonPath('datos.sin_cuenta', 1)
        ->assertJsonPath('datos.cruces.0.nombre', 'Cédula 2027');
});

it('las campañas son solo de admin-uath; el asistente valida', function () {
    $this->actingAs($this->asistente, 'sanctum')
        ->getJson('/api/v1/expediente/campanas-documentos')
        ->assertForbidden();

    $this->actingAs($this->asistente, 'sanctum')
        ->getJson('/api/v1/expediente/documentos-por-validar')
        ->assertOk();

    $this->actingAs($this->usuarioTitular, 'sanctum')
        ->getJson('/api/v1/expediente/documentos-por-validar')
        ->assertForbidden();
});

// ── El Portal ───────────────────────────────────────────────────

it('sin campaña abierta, la papeleta no se pide ni se entrega', function () {
    // Solo la cédula que le falta, fuera de campaña (D2).
    ($this->miPortal)($this->usuarioTitular)
        ->assertOk()
        ->assertJsonCount(1, 'datos.pedidos')
        ->assertJsonPath('datos.pedidos.0.tipo_documento', 'cedula_identidad')
        ->assertJsonPath('datos.pedidos.0.campana', null);

    ($this->entregar)($this->usuarioTitular, ($this->papeleta)())
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Talento Humano no tiene abierto un pedido de papeleta de votación.');
});

it('entrega la cédula en dos fotos y queda por validar, una a la vez', function () {
    ($this->campana)();

    $id = ($this->entregar)($this->usuarioTitular, ($this->cedula)([
        'medidas_captura' => [
            'archivo' => ['ancho' => 1200, 'alto' => 760, 'nitidez' => 41.5, 'advertida' => 1],
            'reverso' => ['ancho' => 1200, 'alto' => 760, 'nitidez' => 180.2, 'advertida' => 0],
        ],
    ]))
        ->assertCreated()
        ->assertJsonPath('datos.estado', 'por_validar')
        ->assertJsonPath('datos.tiene_reverso', true)
        ->assertJsonPath('datos.advertida_por_nitidez', true)
        ->json('datos.id');

    $entrega = EntregaDocumento::findOrFail($id);
    Storage::disk('local')->assertExists([$entrega->archivo_ruta, $entrega->reverso_ruta]);
    // Por FormData llegan como texto; se guardan con su tipo para el piloto (T7).
    expect($entrega->medidas_captura['archivo'])->toBe(['ancho' => 1200, 'alto' => 760, 'nitidez' => 41.5, 'advertida' => true])
        ->and($entrega->medidas_captura['reverso']['advertida'])->toBeFalse();
    expect($entrega->archivo_ruta)->toStartWith("expedientes/{$this->titular->cedula}/entregas/")
        // Nada entra al expediente hasta que se valida.
        ->and(DocumentoServidor::where('servidor_id', $this->titular->id)->exists())->toBeFalse();

    ($this->miPortal)($this->usuarioTitular)
        ->assertJsonPath('datos.pedidos.0.tipo_documento', 'cedula_identidad')
        ->assertJsonPath('datos.pedidos.0.estado', 'por_validar')
        ->assertJsonPath('datos.pedidos.0.puede_entregar', false)
        ->assertJsonPath('datos.pedidos.1.estado', 'pendiente');

    ($this->entregar)($this->usuarioTitular, ($this->cedula)())
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Ya tiene una cédula por validar. Retírela si quiere cambiarla.');

    $this->actingAs($this->usuarioTitular, 'sanctum')
        ->postJson("/api/v1/autoservicio/mis-documentos-identidad/entregas/{$id}/retirar")
        ->assertOk()
        ->assertJsonPath('datos.estado', 'retirada');

    ($this->entregar)($this->usuarioTitular, ($this->cedula)())->assertCreated();
});

it('pide lo que corresponde a cada documento', function () {
    ($this->campana)();

    // La cédula en fotos lleva reverso.
    ($this->entregar)($this->usuarioTitular, ($this->cedula)(['reverso' => null]))
        ->assertStatus(422)
        ->assertJsonPath('errores.reverso.0', 'Falta la foto del reverso de la cédula.');

    // La papeleta va en un solo archivo.
    ($this->entregar)($this->usuarioTitular, ($this->papeleta)(['reverso' => ($this->foto)()]))
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['reverso']]);

    // Sin decir qué presenta, no.
    ($this->entregar)($this->usuarioTitular, ($this->papeleta)(['tipo_certificado' => null]))
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['tipo_certificado']]);

    // Una cédula ya caducada, no (regla 7).
    ($this->entregar)($this->usuarioTitular, ($this->cedula)(['fecha_vencimiento' => '2027-01-31']))
        ->assertStatus(422)
        ->assertJsonPath('errores.fecha_vencimiento.0', 'La cédula ya caducó: renuévela en el Registro Civil y suba la nueva.');

    // Una foto muy pequeña no se lee (regla 12).
    ($this->entregar)($this->usuarioTitular, ($this->cedula)(['archivo' => ($this->foto)(800, 500)]))
        ->assertStatus(422)
        ->assertJsonPath('errores.archivo.0', fn (string $m) => str_contains($m, 'muy pequeña para leerse'));

    // Un PDF con las dos caras, sin reverso aparte.
    ($this->entregar)($this->usuarioTitular, ($this->cedula)([
        'archivo' => UploadedFile::fake()->create('cedula.pdf', 300, 'application/pdf'),
        'reverso' => null,
    ]))->assertCreated()
        ->assertJsonPath('datos.es_pdf', true);
});

it('pide solo a quien alcanza la campaña, y también a quien ingresa después', function () {
    ($this->campana)(['alcance' => ['unidades' => [$this->direccion->id], 'regimenes' => []]]);

    // Al obrero no le llega la campaña: si algo se le ofrece, es su cédula
    // fuera de campaña (D2).
    $pedidos = collect(($this->miPortal)($this->usuarioObrero)->json('datos.pedidos'));
    expect($pedidos->pluck('campana')->filter())->toBeEmpty();
    ($this->entregar)($this->usuarioObrero, ($this->papeleta)())->assertStatus(422);

    // Ingresa a la jefatura con la campaña ya abierta.
    $nueva = ($this->nuevoServidor)('Nueva', $this->jefatura);
    ($this->entregar)(($this->usuarioDe)($nueva, 'servidor'), ($this->papeleta)())->assertCreated();
});

it('solo lo propio: lo ajeno responde 404', function () {
    ($this->campana)();
    $id = ($this->entregar)($this->usuarioTitular, ($this->cedula)())->json('datos.id');
    $documento = DocumentoServidor::create([
        'servidor_id' => $this->titular->id, 'tipo_documento' => 'cedula_identidad', 'nombre_archivo' => 'c.pdf',
        'ruta_archivo' => 'x/c.pdf', 'tamanio_bytes' => 1, 'mime_type' => 'application/pdf', 'estado' => true, 'subido_por' => $this->talentoHumano->id,
    ]);
    $base = '/api/v1/autoservicio/mis-documentos-identidad';

    $this->actingAs($this->usuarioObrero, 'sanctum')->postJson("{$base}/entregas/{$id}/retirar")->assertNotFound();
    $this->actingAs($this->usuarioObrero, 'sanctum')->getJson("{$base}/entregas/{$id}/archivo")->assertNotFound();
    $this->actingAs($this->usuarioObrero, 'sanctum')->getJson("{$base}/documentos/{$documento->id}/descargar")->assertNotFound();

    // Del expediente, solo la cédula y la papeleta.
    $contrato = DocumentoServidor::create([
        'servidor_id' => $this->titular->id, 'tipo_documento' => 'contrato_laboral', 'nombre_archivo' => 'k.pdf',
        'ruta_archivo' => 'x/k.pdf', 'tamanio_bytes' => 1, 'mime_type' => 'application/pdf', 'estado' => true, 'subido_por' => $this->talentoHumano->id,
    ]);
    $this->actingAs($this->usuarioTitular, 'sanctum')->getJson("{$base}/documentos/{$contrato->id}/descargar")->assertNotFound();
});

// ── La validación ───────────────────────────────────────────────

it('validar la cédula en fotos la archiva en un PDF y borra las fotos', function () {
    ($this->campana)();
    $id = ($this->entregar)($this->usuarioTitular, ($this->cedula)())->json('datos.id');
    $fotos = [EntregaDocumento::find($id)->archivo_ruta, EntregaDocumento::find($id)->reverso_ruta];

    ($this->validar)($id)
        ->assertOk()
        ->assertJsonPath('datos.estado', 'validada')
        ->assertJsonPath('datos.archivos_disponibles', false);

    $documento = DocumentoServidor::where('servidor_id', $this->titular->id)->sole();
    expect($documento->tipo_documento)->toBe('cedula_identidad')
        ->and($documento->mime_type)->toBe('application/pdf')
        ->and($documento->nombre_archivo)->toBe("cedula-{$this->titular->cedula}.pdf")
        ->and($documento->fecha_vencimiento->toDateString())->toBe('2031-05-20')
        ->and($documento->subido_por)->toBe($this->talentoHumano->id)
        ->and($documento->ruta_archivo)->toStartWith("expedientes/{$this->titular->cedula}/documentos/")
        ->and(Storage::disk('local')->get($documento->ruta_archivo))->toStartWith('%PDF');
    Storage::disk('local')->assertMissing($fotos);

    // Ya entregó: no vuelve a subirla en esta campaña.
    ($this->miPortal)($this->usuarioTitular)
        ->assertJsonPath('datos.pedidos.0.estado', 'entregado')
        ->assertJsonPath('datos.vigentes.0.id', $documento->id);
    ($this->entregar)($this->usuarioTitular, ($this->cedula)())
        ->assertStatus(422)
        ->assertJsonPath('mensaje', fn (string $m) => str_contains($m, 'ya consta en su expediente'));

    // Validar dos veces, no.
    ($this->validar)($id)->assertStatus(422);

    // El expediente lo borra de forma suave; de verdad, no mientras exista la
    // entrega que lo dejó (la validada siempre apunta a su documento).
    $documento->delete();
    expect(EntregaDocumento::find($id)->documento_servidor_id)->toBe($documento->id);
    expect(fn () => $documento->forceDelete())->toThrow(\Illuminate\Database\QueryException::class);
});

it('validar la papeleta deja su número en la ficha y su tipo en el expediente', function () {
    ($this->campana)();
    $id = ($this->entregar)($this->usuarioTitular, ($this->papeleta)(['tipo_certificado' => 'multa']))->json('datos.id');

    ($this->validar)($id, $this->asistente)->assertOk();

    expect($this->titular->fresh()->numero_papeleta_votacion)->toBe('CNE-778812')
        ->and(DocumentoServidor::where('servidor_id', $this->titular->id)->sole()->descripcion)
        ->toBe('Entregada desde el Portal el 01/02/2027. Comprobante de pago de la multa');
});

it('un PDF entra al expediente tal como llegó', function () {
    ($this->campana)();
    $pdf = UploadedFile::fake()->createWithContent('mi-cedula.pdf', '%PDF-1.4 las dos caras');
    $id = ($this->entregar)($this->usuarioTitular, ($this->cedula)(['archivo' => $pdf, 'reverso' => null]))->json('datos.id');

    ($this->validar)($id)->assertOk();

    $documento = DocumentoServidor::where('servidor_id', $this->titular->id)->sole();
    expect(Storage::disk('local')->get($documento->ruta_archivo))->toBe('%PDF-1.4 las dos caras');
});

it('nadie valida ni rechaza lo suyo', function () {
    ($this->campana)();
    $id = ($this->entregar)($this->talentoHumano, ($this->papeleta)())->assertCreated()->json('datos.id');

    ($this->validar)($id)
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'No puede validar ni rechazar sus propios documentos: los revisa otra persona de Talento Humano.');
    ($this->rechazar)($id)->assertStatus(422);

    ($this->validar)($id, $this->asistente)->assertOk();
});

it('el rechazo lleva motivo, el servidor lo ve y puede volver a subir', function () {
    ($this->campana)();
    $id = ($this->entregar)($this->usuarioTitular, ($this->cedula)())->json('datos.id');

    ($this->rechazar)($id, '')->assertStatus(422)->assertJsonStructure(['errores' => ['motivo']]);
    ($this->rechazar)($id, 'Falta el reverso')->assertOk()->assertJsonPath('datos.estado', 'rechazada');

    ($this->miPortal)($this->usuarioTitular)
        ->assertJsonPath('datos.pedidos.0.estado', 'rechazado')
        ->assertJsonPath('datos.pedidos.0.puede_entregar', true)
        ->assertJsonPath('datos.pedidos.0.entrega.motivo_rechazo', 'Falta el reverso');

    ($this->entregar)($this->usuarioTitular, ($this->cedula)())->assertCreated();
});

it('lo que sube Talento Humano directo cuenta como entregado (regla 9)', function () {
    ($this->campana)();

    $this->actingAs($this->talentoHumano, 'sanctum')
        ->postJson("/api/v1/expediente/servidores/{$this->titular->id}/documentos", [
            'tipo_documento'    => 'cedula_identidad',
            'archivo'           => UploadedFile::fake()->create('cedula.pdf', 100, 'application/pdf'),
            'fecha_vencimiento' => '2030-01-01',
        ])->assertCreated();

    ($this->miPortal)($this->usuarioTitular)->assertJsonPath('datos.pedidos.0.estado', 'entregado');
});

it('la bandeja muestra lo de la ficha y queda en la bitácora quién abre un archivo', function () {
    ($this->campana)();
    $this->titular->forceFill(['numero_papeleta_votacion' => 'VIEJA-1'])->save();
    $id = ($this->entregar)($this->usuarioTitular, ($this->papeleta)())->json('datos.id');

    $this->actingAs($this->talentoHumano, 'sanctum')
        ->getJson('/api/v1/expediente/documentos-por-validar?unidad_id='.$this->direccion->id)
        ->assertOk()
        ->assertJsonPath('datos.0.id', $id)
        ->assertJsonPath('datos.0.ficha.numero_papeleta_votacion', 'VIEJA-1')
        ->assertJsonPath('datos.0.tipo_certificado_etiqueta', 'Certificado de votación');

    $this->actingAs($this->talentoHumano, 'sanctum')
        ->get("/api/v1/expediente/documentos-por-validar/{$id}/archivo")
        ->assertOk();

    $abierto = Activity::where('subject_type', EntregaDocumento::class)->where('event', 'archivo-abierto')->sole();
    expect($abierto->causer_id)->toBe($this->talentoHumano->id);

    // Validada, sus fotos ya están en el expediente.
    ($this->validar)($id)->assertOk();
    $this->actingAs($this->talentoHumano, 'sanctum')
        ->getJson("/api/v1/expediente/documentos-por-validar/{$id}/archivo")
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Esta entrega ya está en el expediente: descárguela desde ahí.');
});

it('el avance cuenta por documento, por unidad, los rechazos por motivo y los tipos de papeleta', function () {
    $sinCuenta = ($this->nuevoServidor)('SinCuenta', $this->jefatura);
    $campana = ($this->campana)();

    $cedulaTitular = ($this->entregar)($this->usuarioTitular, ($this->cedula)())->json('datos.id');
    ($this->validar)($cedulaTitular)->assertOk();
    $papeletaTitular = ($this->entregar)($this->usuarioTitular, ($this->papeleta)(['tipo_certificado' => 'exencion']))->json('datos.id');
    ($this->validar)($papeletaTitular)->assertOk();
    $cedulaObrero = ($this->entregar)($this->usuarioObrero, ($this->cedula)())->json('datos.id');
    ($this->rechazar)($cedulaObrero, 'No se lee')->assertOk();
    ($this->entregar)($this->usuarioObrero, ($this->papeleta)())->assertCreated();

    $respuesta = $this->actingAs($this->talentoHumano, 'sanctum')
        ->getJson("/api/v1/expediente/campanas-documentos/{$campana->id}/avance")
        ->assertOk()
        ->assertJsonPath('datos.avance.alcanzados', 5)
        ->assertJsonPath('datos.avance.completos', 1)
        ->assertJsonPath('datos.avance.sin_cuenta', 1)
        ->assertJsonPath('datos.avance.por_documento.0', [
            'tipo_documento' => 'cedula_identidad', 'etiqueta' => 'Cédula de identidad',
            'entregados' => 1, 'por_validar' => 0, 'rechazados' => 1, 'pendientes' => 3,
        ])
        ->assertJsonPath('datos.avance.por_documento.1.entregados', 1)
        ->assertJsonPath('datos.avance.por_documento.1.por_validar', 1)
        ->assertJsonPath('datos.avance.rechazos_por_motivo.0', [
            'tipo_documento' => 'cedula_identidad', 'motivo' => 'No se lee', 'cantidad' => 1,
        ]);

    $papeletas = collect($respuesta->json('datos.avance.papeletas_por_tipo'))->pluck('cantidad', 'tipo_certificado');
    expect($papeletas->all())->toBe(['votacion' => 0, 'exencion' => 1, 'multa' => 0]);

    $vias = collect($respuesta->json('datos.avance.por_unidad'))->firstWhere('unidad', 'Jefatura de Vías');
    expect($vias['alcanzados'])->toBe(2)
        ->and($vias['por_documento'][0]['entregados'])->toBe(1)
        ->and($vias['por_documento'][0]['pendientes'])->toBe(1);

    // La lista dice cuántos entregaron todo.
    $this->actingAs($this->talentoHumano, 'sanctum')
        ->getJson('/api/v1/expediente/campanas-documentos')
        ->assertJsonPath('datos.0.resumen', ['alcanzados' => 5, 'completos' => 1]);

    expect($sinCuenta->usuario)->toBeNull();
});

it('el Excel lista a quienes no entregaron, por unidad, con el motivo del último rechazo', function () {
    \Maatwebsite\Excel\Facades\Excel::fake();
    $campana = ($this->campana)(['tipos_documento' => ['cedula_identidad']]);

    $cedulaTitular = ($this->entregar)($this->usuarioTitular, ($this->cedula)())->json('datos.id');
    ($this->validar)($cedulaTitular)->assertOk();
    $cedulaObrero = ($this->entregar)($this->usuarioObrero, ($this->cedula)())->json('datos.id');
    ($this->rechazar)($cedulaObrero, 'Falta el reverso')->assertOk();

    $this->actingAs($this->talentoHumano, 'sanctum')
        ->get("/api/v1/expediente/campanas-documentos/{$campana->id}/excel")
        ->assertOk();

    \Maatwebsite\Excel\Facades\Excel::assertDownloaded(
        "campana_documentos_{$campana->id}_sin_entregar_20270201_090000.xlsx",
        function (\App\Exports\IncumplidosCampanaDocumentosExport $libro) {
            $filas = $libro->collection();
            $obrero = $filas->firstWhere(0, $this->obrero->cedula);

            // La titular entregó; quedan el obrero (rechazado) y las dos de
            // Talento Humano. Planificación va antes que nada más.
            return $filas->count() === 3
                && $filas->pluck(0)->doesntContain($this->titular->cedula)
                && $obrero[2] === 'Dirección de Planificación'
                && $obrero[3] === 'Código del Trabajo'
                && $obrero[5] === 'Rechazado'
                && $obrero[6] === 'Falta el reverso'
                && $obrero[7] === 'Sí';
        },
    );
});

it('una campaña programada no tiene Excel', function () {
    $campana = ($this->campana)(['abre_el' => '2027-02-10', 'cierra_el' => '2027-03-10']);

    $this->actingAs($this->talentoHumano, 'sanctum')
        ->getJson("/api/v1/expediente/campanas-documentos/{$campana->id}/excel")
        ->assertStatus(422);
});

// ── El expediente y la limpieza (PR 5) ─────────────────────────

it('en el expediente, la cédula y la papeleta anteriores quedan como reemplazadas', function () {
    $documento = fn (string $tipo, string $creado) => tap(DocumentoServidor::create([
        'servidor_id' => $this->titular->id, 'tipo_documento' => $tipo, 'nombre_archivo' => "{$tipo}.pdf",
        'ruta_archivo' => "x/{$tipo}-{$creado}.pdf", 'tamanio_bytes' => 1, 'mime_type' => 'application/pdf',
        'estado' => true, 'subido_por' => $this->talentoHumano->id,
    ]), function (DocumentoServidor $d) use ($creado) {
        $d->forceFill(['created_at' => $creado])->saveQuietly();
    });

    $cedulaVieja = $documento('cedula_identidad', '2020-03-01 10:00');
    $cedulaNueva = $documento('cedula_identidad', '2027-02-01 10:00');
    $papeleta = $documento('papeleta_votacion', '2025-04-01 10:00');
    $contratoViejo = $documento('contrato_laboral', '2019-01-01 10:00');
    $contratoNuevo = $documento('contrato_laboral', '2024-01-01 10:00');

    $reemplazados = collect($this->actingAs($this->talentoHumano, 'sanctum')
        ->getJson("/api/v1/expediente/servidores/{$this->titular->id}/documentos")
        ->assertOk()
        ->json('datos'))
        ->pluck('reemplazado', 'id');

    // De un contrato pueden quedar varios: solo se marcan la cédula y la papeleta.
    expect($reemplazados[$cedulaVieja->id])->toBeTrue()
        ->and($reemplazados[$cedulaNueva->id])->toBeFalse()
        ->and($reemplazados[$papeleta->id])->toBeFalse()
        ->and($reemplazados[$contratoViejo->id])->toBeFalse()
        ->and($reemplazados[$contratoNuevo->id])->toBeFalse();
});

it('la bandeja filtra por servidor, para el aviso de su expediente', function () {
    ($this->campana)();
    $deLaTitular = ($this->entregar)($this->usuarioTitular, ($this->papeleta)())->json('datos.id');
    ($this->entregar)($this->usuarioObrero, ($this->papeleta)())->assertCreated();

    $this->actingAs($this->talentoHumano, 'sanctum')
        ->getJson('/api/v1/expediente/documentos-por-validar?servidor_id='.$this->titular->id)
        ->assertOk()
        ->assertJsonCount(1, 'datos')
        ->assertJsonPath('datos.0.id', $deLaTitular);
});

it('borra las fotos de lo rechazado y lo retirado 30 días después del cierre, y deja el registro', function () {
    ($this->campana)(['cierra_el' => '2027-02-10']);
    $rechazada = ($this->entregar)($this->usuarioTitular, ($this->cedula)())->json('datos.id');
    ($this->rechazar)($rechazada, 'No se lee')->assertOk();
    $retirada = ($this->entregar)($this->usuarioObrero, ($this->papeleta)())->json('datos.id');
    $this->actingAs($this->usuarioObrero, 'sanctum')
        ->postJson("/api/v1/autoservicio/mis-documentos-identidad/entregas/{$retirada}/retirar")->assertOk();
    $porValidar = ($this->entregar)($this->talentoHumano, ($this->papeleta)())->json('datos.id');

    $rutas = fn (int $id) => array_filter([EntregaDocumento::find($id)->archivo_ruta, EntregaDocumento::find($id)->reverso_ruta]);
    $fotosRechazada = $rutas($rechazada);

    // A los 30 días del cierre todavía se guardan.
    $this->artisan('sgth:documentos:limpiar-entregas', ['--fecha' => '2027-03-12'])->assertSuccessful();
    Storage::disk('local')->assertExists($fotosRechazada);

    $this->artisan('sgth:documentos:limpiar-entregas', ['--fecha' => '2027-03-13'])
        ->expectsOutputToContain('2 entrega(s)')
        ->assertSuccessful();

    Storage::disk('local')->assertMissing($fotosRechazada);
    Storage::disk('local')->assertMissing($rutas($retirada));
    expect(EntregaDocumento::find($rechazada))
        ->archivos_borrados_en->not->toBeNull()
        ->motivo_rechazo->toBe('No se lee');

    // Lo que espera validación se sigue revisando aunque la campaña cerró (D6).
    Storage::disk('local')->assertExists($rutas($porValidar));
    expect(EntregaDocumento::find($porValidar)->archivos_borrados_en)->toBeNull();

    // El servidor y Talento Humano ya no pueden abrirlas.
    $this->actingAs($this->talentoHumano, 'sanctum')
        ->getJson("/api/v1/expediente/documentos-por-validar/{$rechazada}/archivo")
        ->assertStatus(422);
});

it('una campaña cerrada antes de tiempo cuenta los 30 días desde ese día', function () {
    $campana = ($this->campana)(['cierra_el' => '2027-03-30']);
    $rechazada = ($this->entregar)($this->usuarioTitular, ($this->papeleta)())->json('datos.id');
    ($this->rechazar)($rechazada, 'No se lee')->assertOk();
    $campana->forceFill(['cerrada_en' => '2027-02-05 12:00'])->save();

    $this->artisan('sgth:documentos:limpiar-entregas', ['--fecha' => '2027-03-08'])->assertSuccessful();

    expect(EntregaDocumento::find($rechazada)->archivos_borrados_en)->not->toBeNull();
});

// ── La cédula fuera de campaña (D2, PR 6) ─────────────────────

it('sin campaña, la cédula que falta se entrega igual y queda sin campaña', function () {
    ($this->miPortal)($this->usuarioTitular)
        ->assertJsonPath('datos.pedidos.0.fuera_de_campana.motivo', 'falta')
        ->assertJsonPath('datos.pedidos.0.fuera_de_campana.mensaje', 'Su expediente no tiene una copia de su cédula.')
        ->assertJsonPath('datos.pedidos.0.puede_entregar', true);

    $id = ($this->entregar)($this->usuarioTitular, ($this->cedula)())->assertCreated()->json('datos.id');
    expect(EntregaDocumento::find($id)->campana_id)->toBeNull();

    ($this->miPortal)($this->usuarioTitular)->assertJsonPath('datos.pedidos.0.estado', 'por_validar');

    // La bandeja la muestra como fuera de campaña; validada, ya no se ofrece.
    $this->actingAs($this->talentoHumano, 'sanctum')
        ->getJson('/api/v1/expediente/documentos-por-validar')
        ->assertJsonPath('datos.0.campana', null);
    ($this->validar)($id)->assertOk();

    ($this->miPortal)($this->usuarioTitular)->assertJsonCount(0, 'datos.pedidos');
    ($this->entregar)($this->usuarioTitular, ($this->cedula)())
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Talento Humano no tiene abierto un pedido de cédula.');
});

it('se ofrece cuando la cédula del expediente no tiene fecha, caducó o caduca en 60 días', function () {
    $cedula = DocumentoServidor::create([
        'servidor_id' => $this->titular->id, 'tipo_documento' => 'cedula_identidad', 'nombre_archivo' => 'c.pdf',
        'ruta_archivo' => 'x/c.pdf', 'tamanio_bytes' => 1, 'mime_type' => 'application/pdf', 'estado' => true,
        'fecha_vencimiento' => '2031-01-01', 'subido_por' => $this->talentoHumano->id,
    ]);
    $cedula->forceFill(['created_at' => '2021-01-10 10:00'])->saveQuietly();
    $pedido = fn () => ($this->miPortal)($this->usuarioTitular)->json('datos.pedidos.0');

    // Al día: no se ofrece.
    expect($pedido())->toBeNull();

    $cedula->forceFill(['fecha_vencimiento' => '2027-03-15'])->saveQuietly();
    expect($pedido())->toMatchArray([
        'fuera_de_campana' => ['motivo' => 'por_caducar', 'mensaje' => 'La cédula de su expediente caduca pronto.', 'caduca_el' => '2027-03-15'],
    ]);

    $cedula->forceFill(['fecha_vencimiento' => '2027-04-10'])->saveQuietly();
    expect($pedido())->toBeNull();

    $cedula->forceFill(['fecha_vencimiento' => '2027-01-20'])->saveQuietly();
    expect($pedido()['fuera_de_campana']['motivo'])->toBe('caducada');

    $cedula->forceFill(['fecha_vencimiento' => null])->saveQuietly();
    expect($pedido()['fuera_de_campana']['motivo'])->toBe('sin_fecha');
});

it('si ya la actualizó dentro de los 60 días, no se le vuelve a ofrecer', function () {
    // Archivada hace una semana, cuando ya le faltaban menos de 60 días.
    $cedula = DocumentoServidor::create([
        'servidor_id' => $this->titular->id, 'tipo_documento' => 'cedula_identidad', 'nombre_archivo' => 'c.pdf',
        'ruta_archivo' => 'x/c.pdf', 'tamanio_bytes' => 1, 'mime_type' => 'application/pdf', 'estado' => true,
        'fecha_vencimiento' => '2027-03-01', 'subido_por' => $this->talentoHumano->id,
    ]);
    $cedula->forceFill(['created_at' => '2027-01-25 10:00'])->saveQuietly();

    ($this->miPortal)($this->usuarioTitular)->assertJsonCount(0, 'datos.pedidos');
});

it('con una campaña de cédula abierta, manda la campaña', function () {
    ($this->campana)(['tipos_documento' => ['cedula_identidad']]);

    ($this->miPortal)($this->usuarioTitular)
        ->assertJsonCount(1, 'datos.pedidos')
        ->assertJsonPath('datos.pedidos.0.campana.nombre', 'Actualización 2027')
        ->assertJsonPath('datos.pedidos.0.fuera_de_campana', null);
});

it('fuera de campaña, el rechazo también deja volver a subirla', function () {
    $id = ($this->entregar)($this->usuarioTitular, ($this->cedula)())->json('datos.id');
    ($this->rechazar)($id, 'No se lee')->assertOk();

    ($this->miPortal)($this->usuarioTitular)
        ->assertJsonPath('datos.pedidos.0.estado', 'rechazado')
        ->assertJsonPath('datos.pedidos.0.entrega.motivo_rechazo', 'No se lee')
        ->assertJsonPath('datos.pedidos.0.puede_entregar', true);

    ($this->entregar)($this->usuarioTitular, ($this->cedula)())->assertCreated();
});
