<?php

use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Calif\Application\ReportCardGenerator;
use App\Modules\Calif\Application\ReportCardRunService;
use App\Modules\Calif\Application\ReportCardTemplate;
use App\Modules\Calif\Infrastructure\Jobs\GenerateReportCard;
use App\Modules\Calif\Infrastructure\Jobs\PurgeOrphanReportCards;
use App\Modules\Core\Domain\CentreLogo;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Core\Infrastructure\TenantSettingsCache;
use App\Support\Files\PrivateObjectStore;
use App\Support\Pdf\FakePdfRenderer;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\PdfRenderer;
use App\Support\Pdf\PdfRendererUnavailable;
use App\Support\Pdf\PdfRenderingFailed;
use App\Support\Pdf\RenderedPdf;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\FamUnitTestHelpers as Fam;
use Tests\Support\ImageFixtures;

// REQ-CALIF-002 (1.17-a T2), funcional.md §4.7, RN-CALIF-09, -50 a -58, api.md §4, CA-CALIF-050 a -052, -055 a -060,
// -065, -090 a -092, P1 a P9, OPEN-CALIF-34 (A), INV-001, INV-002, INV-012, INV-015: emisión, trabajo en cola, comandos,
// listado, detalle y descarga de boletines, con `FakePdfRenderer`.

beforeEach(function (): void {
    Storage::fake(config('filesystems.default'));
    $this->renderer = new FakePdfRenderer;
    app()->instance(PdfRenderer::class, $this->renderer);
});

afterEach(function (): void {
    DB::table('jobs')->delete();
    DB::table('job_batches')->delete();
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Centro con las notas de prueba y las dos evaluaciones `cerrada`. */
function emissionWorld(string $slug, bool $closed = true): array
{
    $s = Calif::world($slug);
    Calif::grades($s);

    if ($closed) {
        emissionClose($s, 'A');
        emissionClose($s, 'B');
    }

    return $s;
}

/** `closed_at` queda un minuto atrás salvo que se diga otra cosa: la precisión es de segundos. */
function emissionClose(array $s, string $key, bool $published = false, int $minutesAgo = 1): void
{
    Calif::as($s, fn () => DB::table('group_evaluations')->where('id', $s['evaluations'][$key]->id)->update([
        'status' => 'cerrada', 'closed_at' => now()->subMinutes($minutesAgo), 'closed_by' => $s['admin']->id,
        'published_at' => $published ? now() : null, 'published_by' => $published ? $s['admin']->id : null,
    ]));
}

function emissionReopen(array $s, string $key = 'A'): void
{
    Calif::as($s, fn () => DB::table('group_evaluations')->where('id', $s['evaluations'][$key]->id)->update([
        'status' => 'abierta', 'closed_at' => null, 'closed_by' => null, 'published_at' => null, 'published_by' => null,
    ]));
}

function emit(array $s, string $key = 'A', $user = null)
{
    return Calif::send($s, 'POST', '/report-card-runs', ['group_evaluation' => $s['evaluations'][$key]->public_id], $user);
}

/** @return list<object> */
function emissionCards(array $s, array $where = []): array
{
    return Calif::as($s, fn (): array => DB::table('report_cards')->where($where)->orderBy('id')->get()->all());
}

function emissionRun(array $s): object
{
    return Calif::as($s, fn () => DB::table('report_card_runs')->orderByDesc('id')->first());
}

/** `$count` alumnos sintéticos más, matriculados en el grupo A. */
function emissionExtraEnrollments(array $s, int $count): void
{
    foreach (range(1, $count) as $n) {
        $s['students'][] = Alum::student($s['tenant'], $s['admin'], ['given_name' => 'Alumno', 'family_name_1' => "Extra{$n}"]);
        Calif::as($s, fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, count($s['students']) - 1)));
    }
}

/** Unidad familiar del alumno `$student`, creada una vez por centro. */
function emissionUnit(array $s, int $student): string
{
    static $units = [];
    $person = Alum::person($s['tenant'], $s['students'][$student]['person']['public_id']);

    return $units[$s['tenant']->id][$student] ??= tap(Fam::unitId($s['tenant'], $s['admin'], "U-{$student}"),
        fn (string $unit) => Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated());
}

/** Tutor legal del alumno `$student`, con cuenta e idioma. @return array{0: User, 1: string} usuario y vínculo */
function emissionGuardian(array $s, int $student, string $local, ?string $locale = null): array
{
    $unit = emissionUnit($s, $student);
    $person = Alum::person($s['tenant'], $s['students'][$student]['person']['public_id']);
    $user = Alum::userWithScopes($s['tenant'], $s['admin'], $local, ['boletin.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $user, $unit)->assertCreated()->json('public_id');
    $link = Fam::link($s['tenant'], $s['admin'], $guardian, $person, ['is_legal_guardian' => true])->assertCreated()->json('public_id');

    if ($locale !== null) {
        Calif::as($s, fn () => DB::table('people')->where('id', $user->person_id)->update(['locale' => $locale]));
    }

    return [$user, $link];
}

function emissionActiveLocales(array $s, array $locales): void
{
    Calif::as($s, function () use ($locales): void {
        $row = TenantSetting::query()->first() ?? new TenantSetting;
        $row->forceFill(['default_locale' => 'es-ES', 'active_locales' => $locales])->save();
        app(TenantSettingsCache::class)->forget();
    });
}

/** Ejecuta el trabajo de un boletín como lo haría el worker del centro. */
function runReportCardJob(array $s, int $cardId): void
{
    $job = new GenerateReportCard($s['tenant']->id, $cardId);
    Calif::as($s, fn () => $job->handle(app(ReportCardGenerator::class), app(TenantContext::class)));
}

function emissionRenderer(Closure $render): void
{
    app()->instance(PdfRenderer::class, new class($render) implements PdfRenderer
    {
        public function __construct(private readonly Closure $render) {}

        public function render(PdfDocument $document): RenderedPdf
        {
            return ($this->render)($document);
        }
    });
}

test('CA-CALIF-050 RN-CALIF-51 INV-012: 202 sin generar ningún PDF y un trabajo por boletín en la cola calif-pdf, que el worker ejecuta', function (): void {
    $s = emissionWorld('calif-em-queue');
    emissionExtraEnrollments($s, 23);
    config(['queue.default' => 'database']);

    $response = emit($s)->assertStatus(202)->assertJsonPath('data.0.status', 'pendiente')->assertJsonPath('data.0.total', 25);

    $jobs = DB::table('jobs')->get();
    expect($this->renderer->documents)->toBe([])
        ->and($jobs)->toHaveCount(25)
        ->and($jobs->pluck('queue')->unique()->all())->toBe(['calif-pdf'])
        ->and(json_decode($jobs[0]->payload, true)['tenant_id'])->toBe($s['tenant']->id)
        ->and($jobs[0]->payload)->not->toContain($s['students'][0]['person']['public_id']);

    Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'calif-pdf', '--stop-when-empty' => true, '--memory' => 2048]);

    $run = emissionRun($s);
    $cards = emissionCards($s);

    expect($this->renderer->documents)->toHaveCount(25)
        ->and($run->status)->toBe('completada')
        ->and($run->generated)->toBe(25)
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->batch_id)->not->toBeNull()
        ->and(array_unique(array_column($cards, 'status')))->toBe(['generado'])
        ->and($cards[0]->object_key)->toContain($s['tenant']->public_id.'/calif-report-cards/')
        ->and($response->json('data.0.public_id'))->toBe($run->public_id)
        ->and($this->renderer->documents[0]->profile->value)->toBe('archival')
        ->and($this->renderer->documents[0]->html)->toContain('Lengua')->not->toContain('calif.report_card');
});

test('CA-CALIF-051 RN-CALIF-50 P8: 409 con la evaluación abierta, con una emisión en curso o sin matrículas activas', function (): void {
    $s = emissionWorld('calif-em-409', closed: false);
    Bus::fake();

    emit($s)->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.not_closed');
    emissionClose($s, 'A');
    emit($s)->assertStatus(202);
    emit($s)->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.run_in_progress');

    emissionClose($s, 'B');
    Calif::as($s, fn () => DB::table('enrollments')->where('id', $s['enrollments'][2])->update(['deleted_at' => now()]));
    emit($s, 'B')->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.no_enrollments');

    Calif::send($s, 'POST', '/report-card-runs', ['group_evaluation' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'])->assertStatus(422);
    Calif::send($s, 'POST', '/report-card-runs', [])->assertStatus(422);
    Calif::send($s, 'POST', '/report-card-runs', ['group_evaluation' => 'x', 'evaluation_period' => 'y'])->assertStatus(422);
    Calif::send($s, 'POST', '/report-card-runs', ['group_evaluation' => $s['evaluations']['A']->public_id, 'academic_year' => 'x'])->assertStatus(422);
});

test('api.md §4 RN-CALIF-09: por período emite las cerradas del período y solo con ámbito todos', function (): void {
    $s = emissionWorld('calif-em-period', closed: false);
    Bus::fake();
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['boletin.crear' => 'grupo']);
    $body = ['evaluation_period' => $s['period']->public_id];

    Calif::send($s, 'POST', '/report-card-runs', $body)->assertStatus(409);
    emissionClose($s, 'A');
    Calif::send($s, 'POST', '/report-card-runs', $body, $tutor)->assertNotFound();
    Calif::send($s, 'POST', '/report-card-runs', $body)->assertStatus(202)->assertJsonCount(1, 'data');
});

test('CA-CALIF-052 RN-CALIF-52 P6: un boletín por idioma de los tutores legales activos más el del centro; el revocado no aporta', function (): void {
    $s = emissionWorld('calif-em-locales');
    emissionActiveLocales($s, ['es-ES', 'de', 'fr']);
    emissionGuardian($s, 0, 'de', 'de');
    emissionGuardian($s, 0, 'es', 'es-ES');
    [, $link] = emissionGuardian($s, 0, 'fr', 'fr');
    emissionGuardian($s, 0, 'it', 'en');
    Tt::send($s['tenant'], $s['admin'], 'POST', "/guardian-links/{$link}/revocation", ['reason' => 'resolucion_judicial'])->assertSuccessful();

    emit($s)->assertStatus(202)->assertJsonPath('data.0.total', 3);

    $locales = fn (int $enrollment): array => array_column(emissionCards($s, ['enrollment_id' => $enrollment]), 'locale');

    expect($locales($s['enrollments'][0]))->toEqualCanonicalizing(['es-ES', 'de'])
        ->and($locales($s['enrollments'][1]))->toBe(['es-ES'])
        ->and(collect($this->renderer->documents)->pluck('locale')->sort()->values()->all())->toBe(['de', 'es-ES', 'es-ES']);
});

test('CA-CALIF-055 RN-CALIF-56: ejecutar dos veces un trabajo deja un solo objeto y la misma huella', function (): void {
    $s = emissionWorld('calif-em-idem');
    Bus::fake();
    emit($s)->assertStatus(202);
    $card = emissionCards($s)[0];

    runReportCardJob($s, $card->id);
    $first = emissionCards($s)[0];
    runReportCardJob($s, $card->id);
    $second = emissionCards($s)[0];

    $keys = Calif::as($s, fn (): array => app(PrivateObjectStore::class)->keysIn('calif-report-cards'));
    expect($keys)->toBe([$first->object_key])
        ->and($second->sha256)->toBe($first->sha256)
        ->and($second->object_key)->toBe($first->object_key)
        ->and($this->renderer->documents)->toHaveCount(1);
});

test('CA-CALIF-056 RN-CALIF-55 P2 P3: servicio no disponible reintenta; render rechazado queda fallido y la emisión termina con errores', function (): void {
    $s = emissionWorld('calif-em-retry');
    Bus::fake();
    emit($s)->assertStatus(202);
    [$a, $b] = emissionCards($s);
    $job = new GenerateReportCard($s['tenant']->id, $a->id);

    expect($job->tries)->toBe(5)->and($job->timeout)->toBe(170)->and($job->backoff())->toBe([30, 60, 120, 300, 300])->and($job->queue)->toBe('calif-pdf');

    emissionRenderer(fn () => throw new PdfRendererUnavailable('unreachable'));
    expect(fn () => runReportCardJob($s, $a->id))->toThrow(PdfRendererUnavailable::class)
        ->and(emissionCards($s)[0]->status)->toBe('pendiente')
        ->and(emissionRun($s)->status)->toBe('en_curso');

    // Agotados los intentos.
    Calif::as($s, fn () => $job->failed(new PdfRendererUnavailable('unreachable')));
    expect(emissionCards($s)[0]->failure_code)->toBe('renderer_unavailable');

    emissionRenderer(fn () => throw new PdfRenderingFailed('render_failed'));
    runReportCardJob($s, $b->id);
    $run = emissionRun($s);

    expect(emissionCards($s)[1]->failure_code)->toBe('render_failed')
        ->and($run->status)->toBe('fallida')
        ->and($run->failed)->toBe(2);
});

test('CA-CALIF-056: con un boletín generado y otro rechazado la emisión termina completada_con_errores', function (): void {
    $s = emissionWorld('calif-em-partial');
    Bus::fake();
    emit($s)->assertStatus(202);
    [$a, $b] = emissionCards($s);

    runReportCardJob($s, $a->id);
    emissionRenderer(fn () => throw new PdfRenderingFailed('render_failed'));
    runReportCardJob($s, $b->id);
    $run = emissionRun($s);

    expect($run->status)->toBe('completada_con_errores')->and($run->generated)->toBe(1)->and($run->failed)->toBe(1);
});

test('CA-CALIF-057 INV-001: un trabajo con el boletín de otro centro no genera nada y uno con otro centro en curso se niega', function (): void {
    $a = emissionWorld('calif-em-tenant-a');
    $b = emissionWorld('calif-em-tenant-b');
    Bus::fake();
    emit($a)->assertStatus(202);
    $card = emissionCards($a)[0];

    runReportCardJob($b, $card->id);
    expect($this->renderer->documents)->toBe([])
        ->and(emissionCards($a)[0]->status)->toBe('pendiente');

    $job = new GenerateReportCard($a['tenant']->id, $card->id);
    expect(fn () => Calif::as($b, fn () => $job->handle(app(ReportCardGenerator::class), app(TenantContext::class))))->toThrow(LogicException::class);
});

test('CA-CALIF-090 P1: reabrir antes de generar o mientras se genera deja el boletín fallido sin ningún generado', function (): void {
    $s = emissionWorld('calif-em-reopen');
    Bus::fake();
    emit($s)->assertStatus(202);
    [$a, $b] = emissionCards($s);

    emissionReopen($s);
    runReportCardJob($s, $a->id);
    expect(emissionCards($s)[0]->failure_code)->toBe('evaluation_reopened');

    emissionClose($s, 'A');
    emissionRenderer(function (PdfDocument $document) use ($s): RenderedPdf {
        emissionReopen($s);
        emissionClose($s, 'A', minutesAgo: 0);

        return (new FakePdfRenderer)->render($document);
    });
    runReportCardJob($s, $b->id);

    expect(emissionCards($s)[1]->failure_code)->toBe('evaluation_reopened')
        ->and(array_column(emissionCards($s), 'status'))->toBe(['fallido', 'fallido'])
        ->and(emissionRun($s)->status)->toBe('fallida')
        ->and(Calif::as($s, fn (): array => app(PrivateObjectStore::class)->keysIn('calif-report-cards')))->toBe([]);
});

test('funcional.md §9: con calif descontratado, el trabajo encolado termina fallido sin generar', function (): void {
    $s = emissionWorld('calif-em-off');
    Bus::fake();
    emit($s)->assertStatus(202);
    Calif::as($s, fn () => DB::connection('pgsql_platform')->table('module_subscriptions')->where('tenant_id', $s['tenant']->id)->where('module_code', 'calif')->update(['enabled' => false]));
    Cache::flush();

    runReportCardJob($s, emissionCards($s)[0]->id);

    expect(emissionCards($s)[0]->failure_code)->toBe('module_disabled')->and($this->renderer->documents)->toBe([]);
});

test('CA-CALIF-058 RN-CALIF-05: el tutor de A lista y ve solo lo de A; el detalle y la descarga de B son 404', function (): void {
    $s = emissionWorld('calif-em-scope');
    emit($s, 'A')->assertStatus(202);
    emit($s, 'B')->assertStatus(202);
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['boletin.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();

    $all = emissionCards($s);
    $inB = collect($all)->firstWhere('group_evaluation_id', $s['evaluations']['B']->id);
    $listed = Calif::send($s, 'GET', '/report-cards', [], $tutor)->assertOk()->json('data');

    expect($listed)->toHaveCount(2)
        ->and(array_unique(array_column($listed, 'group_evaluation')))->toBe([$s['evaluations']['A']->public_id])
        ->and($listed[0])->not->toHaveKeys(['object_key', 'sha256']);
    Calif::send($s, 'GET', "/report-cards/{$inB->public_id}", [], $tutor)->assertNotFound();
    Calif::send($s, 'GET', "/report-cards/{$inB->public_id}/download", [], $tutor)->assertNotFound();
    Calif::send($s, 'GET', "/report-cards/{$inB->public_id}")->assertOk();
    Calif::send($s, 'GET', '/report-card-runs', [], $tutor)->assertOk()->assertJsonCount(1, 'data');
    $runB = Calif::as($s, fn () => DB::table('report_card_runs')->where('group_evaluation_id', $s['evaluations']['B']->id)->value('public_id'));
    Calif::send($s, 'GET', "/report-card-runs/{$runB}", [], $tutor)->assertNotFound();

    expect(Calif::send($s, 'GET', '/report-cards?locale=es-ES&status=generado&group_evaluation='.$s['evaluations']['B']->public_id)->assertOk()->json('data'))->toHaveCount(1);
});

test('CA-CALIF-059 RN-CALIF-57 RN-CALIF-08: la familia descarga solo lo publicado, con URL corta y fila read', function (): void {
    $s = emissionWorld('calif-em-dl');
    [$family] = emissionGuardian($s, 0, 'madre');
    [$other] = emissionGuardian($s, 1, 'otra');
    emit($s)->assertStatus(202);
    $card = emissionCards($s, ['enrollment_id' => $s['enrollments'][0]])[0];
    $path = "/report-cards/{$card->public_id}/download";

    Calif::send($s, 'GET', $path, [], $family)->assertNotFound();
    expect(Alum::audit($s['tenant'], 'report_card', 'read'))->toBe([]);

    emissionClose($s, 'A', published: true);
    $response = Calif::send($s, 'GET', $path, [], $family)->assertOk()->assertJsonStructure(['url', 'expires_at']);
    Calif::send($s, 'GET', $path, [], $other)->assertNotFound();

    expect(strtotime($response->json('expires_at')) - time())->toBeLessThanOrEqual(5 * 60)
        ->and(Alum::audit($s['tenant'], 'report_card', 'read'))->toHaveCount(1);

    Calif::as($s, fn () => DB::table('report_cards')->where('id', $card->id)->update(['status' => 'fallido']));
    Calif::send($s, 'GET', $path)->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.report_card_not_ready');
});

test('CA-CALIF-060 CA-CALIF-092 RN-CALIF-58 OPEN-CALIF-34: tras reabrir, el boletín viejo se oculta a la familia hasta reemitir', function (): void {
    $s = emissionWorld('calif-em-reissue');
    [$family] = emissionGuardian($s, 0, 'madre');
    emissionClose($s, 'A', published: true, minutesAgo: 10);
    emit($s)->assertStatus(202);
    $old = emissionCards($s, ['enrollment_id' => $s['enrollments'][0]])[0];
    Calif::as($s, fn () => DB::table('report_cards')->update(['generated_at' => now()->subMinutes(5)]));
    Calif::send($s, 'GET', "/report-cards/{$old->public_id}/download", [], $family)->assertOk();

    emissionReopen($s);
    emissionClose($s, 'A', published: true, minutesAgo: 1);

    Calif::send($s, 'GET', "/report-cards/{$old->public_id}", [], $family)->assertNotFound();
    Calif::send($s, 'GET', "/report-cards/{$old->public_id}/download", [], $family)->assertNotFound();
    Calif::send($s, 'GET', '/report-cards', [], $family)->assertOk()->assertJsonCount(0, 'data');
    Calif::send($s, 'GET', "/report-cards/{$old->public_id}")->assertOk();

    emit($s)->assertStatus(202);
    $new = emissionCards($s, ['enrollment_id' => $s['enrollments'][0], 'status' => 'generado'])[0];
    $listed = Calif::send($s, 'GET', '/report-cards', [], $family)->assertOk()->json('data');
    $stored = Calif::as($s, fn (): array => app(PrivateObjectStore::class)->keysIn('calif-report-cards'));

    expect(emissionCards($s, ['id' => $old->id])[0]->status)->toBe('sustituido')
        ->and($stored)->toContain($old->object_key, $new->object_key)
        ->and(array_column($listed, 'public_id'))->toBe([$new->public_id]);
    Calif::send($s, 'GET', "/report-cards/{$old->public_id}/download")->assertOk();
});

test('CA-CALIF-065 RN-CALIF-09: con boletin.crear en grupo, el tutor de A con asignación en B recibe 404 en B y 202 en A', function (): void {
    $s = emissionWorld('calif-em-tutored');
    Bus::fake();
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['boletin.crear' => 'grupo', 'boletin.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();
    Tt::postAssignment($s['tenant'], $s['admin'], $tutor, $s['groupB'], $s['api']['subject'])->assertCreated();

    emit($s, 'B', $tutor)->assertNotFound();
    Calif::send($s, 'POST', '/report-card-runs', ['group_evaluation' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'], $tutor)->assertNotFound();
    expect(emissionCards($s))->toBe([]);
    Bus::assertNothingBatched();

    emit($s, 'A', $tutor)->assertStatus(202);
});

test('P7 CA-CALIF-050: el comando anula la emisión sin progreso y deja emitir otra', function (): void {
    $s = emissionWorld('calif-em-stale');
    // Solo los trabajos de boletín: el del comando tiene que ejecutarse.
    Bus::fake([GenerateReportCard::class]);
    emit($s)->assertStatus(202);

    Artisan::call('calif:cancel-stale-report-card-runs');
    expect(emissionRun($s)->status)->toBe('pendiente');

    $this->travel(3)->hours();
    Artisan::call('calif:cancel-stale-report-card-runs');
    $run = emissionRun($s);

    expect($run->status)->toBe('fallida')
        ->and(array_unique(array_column(emissionCards($s), 'failure_code')))->toBe(['run_stale']);
    emit($s)->assertStatus(202);
});

test('#1061: la descarga tiene cupo por usuario, cuenta también los 404 y responde 429 con Retry-After', function (): void {
    $s = emissionWorld('calif-em-limit');
    config(['calif.report_cards.download_rate_limit.attempts' => 2]);
    $path = '/report-cards/01ARZ3NDEKTSV4RRFFQ69G5FAV/download';

    Calif::send($s, 'GET', $path)->assertNotFound();
    Calif::send($s, 'GET', $path)->assertNotFound();
    $response = Calif::send($s, 'GET', $path)->assertStatus(429);

    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0);
});

test('#1061: un logotipo WebP grande se reduce antes de pasarlo al motor', function (): void {
    $image = imagecreatetruecolor(3000, 1500);
    ob_start();
    imagewebp($image);
    $webp = (string) ob_get_clean();

    $document = app(ReportCardTemplate::class)->document('es-ES', [
        'centre' => 'Colegio Ficticio', 'student' => 'Alumno Ficticio', 'course' => 'Segundo', 'group' => '2A',
        'evaluation' => 'Final', 'rows' => [], 'tutors' => [], 'footer' => '',
    ], new CentreLogo($webp, 'image/webp'));

    expect(ImageFixtures::size($document->assets['logo.png']->content))->toBe([1000, 500]);
});

test('#1061 P7: el comando respeta la emisión con trabajos en la cola y la anula cuando ya no quedan', function (): void {
    $s = emissionWorld('calif-em-queued');
    config(['queue.default' => 'database']);
    emit($s)->assertStatus(202);
    DB::table('jobs')->where('queue', 'default')->delete();
    $this->travel(3)->hours();

    Calif::as($s, fn () => app(ReportCardRunService::class)->cancelStale(CarbonImmutable::now()->subHours(2)));
    expect(emissionRun($s)->status)->toBe('pendiente');

    DB::table('jobs')->delete();
    Calif::as($s, fn () => app(ReportCardRunService::class)->cancelStale(CarbonImmutable::now()->subHours(2)));
    expect(emissionRun($s)->status)->toBe('fallida');
});

test('#1061 P7: sin boletines pendientes, el comando cierra la emisión con su resultado y no la marca fallida', function (): void {
    $s = emissionWorld('calif-em-closed');
    Bus::fake([GenerateReportCard::class]);
    emit($s)->assertStatus(202);
    Calif::as($s, fn () => DB::table('report_cards')->update(['status' => 'fallido', 'failure_code' => 'render_failed']));
    $this->travel(3)->hours();

    $cancelled = Calif::as($s, fn () => app(ReportCardRunService::class)->cancelStale(CarbonImmutable::now()->subHours(2)));

    expect($cancelled)->toBe(0)
        ->and(emissionRun($s)->status)->toBe('fallida')
        ->and(emissionRun($s)->failed)->toBe(2)
        ->and(array_unique(array_column(emissionCards($s), 'failure_code')))->toBe(['render_failed']);
});

test('#1061: si el encolado falla, la emisión queda fallida y el grupo puede volver a emitir', function (): void {
    $s = emissionWorld('calif-em-enqueue');
    Bus::shouldReceive('batch')->once()->andThrow(new RuntimeException('cola caída'));

    emit($s)->assertStatus(500);

    expect(emissionRun($s)->status)->toBe('fallida')
        ->and(array_unique(array_column(emissionCards($s), 'failure_code')))->toBe(['enqueue_failed']);

    Bus::fake();
    emit($s)->assertStatus(202);
});

test('#1061: en el último intento, un logotipo que agota el tiempo del servicio se quita', function (int $threshold, bool $lastAttempt, bool $generated): void {
    $s = emissionWorld('calif-em-slowlogo');
    emissionLogo($s, ImageFixtures::svg(), 'svg');
    Bus::fake();
    emit($s)->assertStatus(202);
    config(['calif.report_cards.slow_logo_seconds' => $threshold]);
    $renderer = new class implements PdfRenderer
    {
        public function render(PdfDocument $document): RenderedPdf
        {
            return $document->assets === [] ? (new FakePdfRenderer)->render($document) : throw new PdfRendererUnavailable('unreachable');
        }
    };
    app()->instance(PdfRenderer::class, $renderer);
    $card = (int) emissionCards($s)[0]->id;
    $run = fn () => Calif::as($s, fn () => app(ReportCardGenerator::class)->generate($card, $lastAttempt));

    if ($generated) {
        $run();
        expect(emissionCards($s)[0]->status)->toBe('generado');
    } else {
        expect($run)->toThrow(PdfRendererUnavailable::class);
    }
})->with([
    'último intento y fallo lento' => [0, true, true],
    'intento intermedio' => [0, false, false],
    'servicio caído: falla enseguida' => [30, true, false],
]);

test('CA-CALIF-091 P4 INV-001: el barrido borra solo el PDF sin fila y con más de 24 horas, y solo en su centro', function (): void {
    $s = emissionWorld('calif-em-sweep');
    $other = emissionWorld('calif-em-sweep-b');
    emit($s)->assertStatus(202);
    $put = fn (array $w): string => Calif::as($w, fn (): string => app(PrivateObjectStore::class)->put('calif-report-cards', '%PDF-huerfano', 'pdf'));
    $age = fn (string $key) => touch(Storage::disk(config('filesystems.default'))->path($key), time() - 2 * 86400);
    $orphan = $put($s);
    $recent = $put($s);
    $foreign = $put($other);
    $superseded = emissionCards($s)[0]->object_key;
    Calif::as($s, fn () => DB::table('report_cards')->where('object_key', $superseded)->update(['status' => 'sustituido']));
    array_map($age, [$orphan, $foreign, $superseded]);

    Calif::as($s, fn () => dispatch_sync(new PurgeOrphanReportCards($s['tenant']->id)));
    $exists = fn (string $key): bool => Storage::disk(config('filesystems.default'))->exists($key);

    expect($exists($orphan))->toBeFalse()
        ->and($exists($recent))->toBeTrue()
        ->and($exists($superseded))->toBeTrue()
        ->and($exists($foreign))->toBeTrue();
});

// --- T3 «Documento»: CA-CALIF-053, -054 y -061 (RN-CALIF-52 a -54) --------------------------------------------------

/** Pone como logotipo del centro un objeto con ese contenido; `null` lo quita. */
function emissionLogo(array $s, ?string $contents, string $extension = 'png'): void
{
    Calif::as($s, function () use ($s, $contents, $extension): void {
        $key = $contents === null ? null : "tenants/{$s['tenant']->public_id}/branding/logo/01ARZ3NDEKTSV4RRFFQ69G5FAV.{$extension}";

        if ($key !== null) {
            Storage::disk(config('filesystems.default'))->put($key, $contents);
        }

        $row = TenantSetting::query()->first() ?? new TenantSetting;
        $row->forceFill(['logo_object_key' => $key, 'legal_name' => 'Centro Ficticio de Prueba'])->save();
        app(TenantSettingsCache::class)->forget();
    });
}

/** Emite la evaluación A, ejecuta el trabajo de la primera matrícula y devuelve el documento maquetado. */
function emissionDocument(array $s, string $locale = 'es-ES'): PdfDocument
{
    $renderer = new FakePdfRenderer;
    app()->instance(PdfRenderer::class, $renderer);
    Bus::fake();
    emit($s)->assertStatus(202);
    $card = emissionCards($s, ['enrollment_id' => $s['enrollments'][0], 'locale' => $locale, 'status' => 'pendiente'])[0];
    runReportCardJob($s, $card->id);

    expect(emissionCards($s, ['id' => $card->id])[0]->status)->toBe('generado');

    // Deja la emisión terminada para poder pedir otra.
    Calif::as($s, fn () => DB::table('report_card_runs')->update(['status' => 'completada']));

    return $renderer->documents[array_key_last($renderer->documents)];
}

test('CA-CALIF-053 RN-CALIF-52 RN-CALIF-54 INV-009: el boletín sale en cada uno de los cuatro idiomas, sin claves sin traducir ni recursos externos', function (): void {
    $s = emissionWorld('calif-em-i18n');
    emissionActiveLocales($s, ['es-ES', 'en', 'de', 'fr']);
    emissionGuardian($s, 0, 'de', 'de');
    emissionGuardian($s, 0, 'en', 'en');
    emissionGuardian($s, 0, 'fr', 'fr');
    Calif::as($s, fn () => DB::table('subjects')->where('id', $s['ids']['mat'])->update(['name_translations' => json_encode(['es-ES' => 'Matemáticas', 'de' => 'Mathematik'])]));
    Bus::fake();
    emit($s)->assertStatus(202);

    foreach (emissionCards($s, ['enrollment_id' => $s['enrollments'][0]]) as $card) {
        runReportCardJob($s, $card->id);
    }

    $documents = collect($this->renderer->documents)->keyBy('locale');
    expect($documents->keys()->sort()->values()->all())->toBe(['de', 'en', 'es-ES', 'fr']);

    foreach ($documents as $locale => $document) {
        $language = $locale === 'es-ES' ? 'es' : $locale;
        expect($document->profile->value)->toBe('archival')
            ->and($document->html)->toContain('<html lang="'.$locale.'">')
            ->toContain(e(__('calif.report_card.unofficial_notice', [], $language)))
            ->toContain(e(__('calif.report_card.title', [], $language)))
            // Cadena de reserva del contenido del centro (ADR-062): sin alemán en LEN, sale en el idioma del centro.
            ->toContain($locale === 'de' ? 'Mathematik' : 'Matemáticas')->toContain('Lengua')
            ->not->toContain('calif.')->not->toContain('pdf.page_of')
            ->not->toMatch('~(https?|file):~i')->not->toContain('<script');
    }

    foreach (['en', 'de', 'fr'] as $language) {
        expect(array_keys((require lang_path("{$language}/calif.php"))['report_card']))
            ->toBe(array_keys((require lang_path('es/calif.php'))['report_card']));
    }
});

test('CA-CALIF-054 RN-CALIF-54: el comentario del docente y el pie del centro con marcado llegan escapados como texto', function (): void {
    $s = emissionWorld('calif-em-escape');
    $hostile = '<img src="http://example.com/x.png"><script>x()</script>';
    Calif::as($s, fn () => DB::table('grades')->where('enrollment_id', $s['enrollments'][0])->update(['comment' => "comentario {$hostile}"]));
    Calif::send($s, 'PATCH', '/report-card-settings', ['footer_translations' => ['es-ES' => "pie {$hostile}"]])->assertOk();

    $document = emissionDocument($s);

    expect($document->html)->toContain('comentario &lt;img src=&quot;http://example.com/x.png&quot;&gt;&lt;script&gt;')
        ->toContain('pie &lt;img')->not->toContain('<script')->not->toContain('<img src="http');
});

test('CA-CALIF-061 RN-CALIF-53 OPEN-CALIF-32: el boletín lleva el logotipo como recurso, el nombre del centro, el curso, los tutores y el pie', function (): void {
    $s = emissionWorld('calif-em-brand');
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['boletin.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();
    Calif::send($s, 'PATCH', '/report-card-settings', ['footer_translations' => ['es-ES' => 'Pie del centro']])->assertOk();
    $tutorName = Calif::as($s, fn (): string => app(UserDirectory::class)->displayNamesByIds([$tutor->id])[$tutor->id]);

    emissionLogo($s, null);
    $bare = emissionDocument($s);
    expect($bare->assets)->toBe([])
        ->and($bare->html)->toContain('Centro Ficticio de Prueba')->toContain($tutorName)->toContain('Pie del centro')
        ->toContain(e(__('calif.report_card.course', [], 'es')).': ')->not->toContain('<img');

    foreach ([
        'svg' => [ImageFixtures::svg(), 'logo.svg', 'image/svg+xml'],
        'png' => [ImageFixtures::png(), 'logo.png', 'image/png'],
        // El motor no admite WebP: viaja convertido a PNG.
        'webp' => [ImageFixtures::webp(), 'logo.png', 'image/png'],
    ] as $extension => [$contents, $name, $type]) {
        emissionLogo($s, $contents, $extension);
        $document = emissionDocument($s);

        expect(array_keys($document->assets))->toBe([$name], $extension)
            ->and($document->assets[$name]->type)->toBe($type, $extension)
            ->and($document->html)->toContain('src="'.$name.'"')->not->toContain('<svg');

        if ($extension === 'webp') {
            expect(ImageFixtures::size($document->assets[$name]->content))->toBe([40, 20]);
        }
    }
});

test('CA-CALIF-061 ADR-078 §6.2: un logotipo que el motor rechaza o que no se puede convertir no impide el boletín', function (): void {
    $s = emissionWorld('calif-em-badlogo');
    $external = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><image href="http://example.com/a.png" width="10" height="10"/></svg>';

    foreach (['svg' => $external, 'png' => 'no es un png', 'webp' => 'no es un webp'] as $extension => $contents) {
        emissionLogo($s, $contents, $extension);
        $document = emissionDocument($s);

        expect($document->assets)->toBe([], $extension)
            ->and($document->html)->toContain('Centro Ficticio de Prueba')->not->toContain('<img');
    }
});

test('RN-CURSO: con el curso cerrado, el trabajo pendiente termina sin escribir ni fallar', function (): void {
    $s = emissionWorld('calif-em-ro');
    Bus::fake();
    emit($s)->assertStatus(202);
    $card = emissionCards($s)[0];
    Calif::as($s, fn (): int => DB::table('academic_years')->where('id', $s['year']->id)->update(['status' => 'cerrado']));

    runReportCardJob($s, (int) $card->id);
    Calif::as($s, fn () => app(ReportCardGenerator::class)->fail((int) $card->id, 'unexpected'));

    expect($this->renderer->documents)->toBe([])
        ->and(emissionCards($s)[0]->status)->toBe('pendiente')
        ->and(emissionRun($s)->status)->toBe('pendiente');
});

test('CA-CALIF-056 INV-001: desde otro centro no se ve ni se emite nada del primero', function (): void {
    $a = emissionWorld('calif-em-iso-a');
    Bus::fake();
    $run = emit($a)->assertStatus(202)->json('data.0.public_id');
    $card = emissionCards($a)[0]->public_id;
    $b = emissionWorld('calif-em-iso-b');

    Calif::send($b, 'GET', '/report-card-runs')->assertOk()->assertJsonCount(0, 'data');
    Calif::send($b, 'GET', '/report-card-runs/'.$run)->assertNotFound();
    Calif::send($b, 'GET', '/report-cards')->assertOk()->assertJsonCount(0, 'data');
    Calif::send($b, 'GET', '/report-cards/'.$card)->assertNotFound();
    Calif::send($b, 'GET', '/report-cards/'.$card.'/download')->assertNotFound();
    Calif::send($b, 'POST', '/report-card-runs', ['group_evaluation' => $a['evaluations']['A']->public_id])->assertStatus(422);

    expect(Calif::as($a, fn (): int => DB::table('report_card_runs')->count()))->toBe(1);
});
