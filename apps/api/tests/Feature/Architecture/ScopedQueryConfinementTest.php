<?php

use App\Models\AuditLog;
use App\Modules\Acad\Application\FacilityBookingService;
use App\Modules\Acad\Domain\Models\FacilityBooking;
use App\Modules\Alum\Application\GroupChangeService;
use App\Modules\Alum\Application\StudentPhotoService;
use App\Modules\Alum\Application\StudentService;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Alum\Domain\Models\GroupChangeRequest;
use App\Modules\Alum\Domain\Models\Student;
use App\Modules\Alum\Domain\Models\StudentPhoto;
use App\Modules\Asistencia\Application\AttendanceAlertService;
use App\Modules\Asistencia\Application\AttendanceReportService;
use App\Modules\Asistencia\Application\AttendanceRollService;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Modules\Calif\Application\AcademicRecordService;
use App\Modules\Calif\Application\ComponentService;
use App\Modules\Calif\Application\GradeService;
use App\Modules\Calif\Application\GroupEvaluationService;
use App\Modules\Calif\Application\GroupEvaluationTransitionService;
use App\Modules\Calif\Application\ReportCardGenerator;
use App\Modules\Calif\Application\ReportCardRunService;
use App\Modules\Calif\Application\ReportCardService;
use App\Modules\Calif\Application\ReportCardValidationService;
use App\Modules\Calif\Domain\Models\CompetencyResult;
use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingComponent;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\GroupEvaluationTransition;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardRun;
use App\Modules\Calif\Domain\Models\ReportCardValidation;
use App\Modules\Core\Infrastructure\EloquentAuditQuery;
use App\Modules\Core\Infrastructure\EloquentExportRequestService;
use App\Modules\Core\Infrastructure\Jobs\GenerateAuditLogExport;
use App\Modules\FamUnit\Application\FamilyUnitService;
use App\Modules\FamUnit\Application\FamilyUnitStudentService;
use App\Modules\FamUnit\Application\GuardianLinkService;
use App\Modules\FamUnit\Application\GuardianService;
use App\Modules\FamUnit\Application\ImageConsentService;
use App\Modules\FamUnit\Application\PickupListService;
use App\Modules\FamUnit\Domain\Models\FamilyUnit;
use App\Modules\FamUnit\Domain\Models\FamilyUnitStudent;
use App\Modules\FamUnit\Domain\Models\Guardian;
use App\Modules\FamUnit\Domain\Models\GuardianStudentLink;
use App\Modules\FamUnit\Domain\Models\ImageConsentDecision;
use App\Modules\FamUnit\Domain\Models\PickupAuthorization;
use App\Modules\FamUnit\Domain\Models\PickupPhoto;
use App\Modules\Inf\Application\AdaptationPlanService;
use App\Modules\Inf\Application\DailyLogService;
use App\Modules\Inf\Domain\Models\AdaptationPlan;
use App\Modules\Inf\Domain\Models\DailyLog;
use App\Modules\Inf\Domain\Models\DevelopmentReport;
use App\Support\Authorization\ScopedQuery;
use Tests\Support\ArchitectureModules;
use Tests\Support\PhpScanner;

pest()->group('arch');

// ADR-056 AR-10, CA-056-11, ADR-044 §8 (3), ADR-044 §4.2, INV-002, INV-015: la
// consulta de un recurso con ámbito restringido pasa por `ScopedQuery`.
// Todo permiso con `applicable_scopes` distinto de `['todos']` tiene su
// recurso en el mapa cerrado de abajo (recurso → modelo y ficheros
// sancionados), y ningún otro fichero de `app/` hace una llamada ESTÁTICA DE
// CONSULTA sobre ese modelo.
//
// Honestidad de la regla (ADR-056 §3.3): el escáner ve `AuditLog::query()`,
// no un acceso por relación (`$user->auditLogs()`) ni `DB::table(...)`: son
// falsos negativos, no positivos. La regla atrapa el error común y no da
// una garantía que no tiene. La tercera pieza —criterio de aceptación de
// acceso denegado en listado Y en detalle por recurso— sigue siendo
// obligatoria en cada especificación (ADR-044 §4.2).
//
// «Llamada estática de consulta» = una de esta lista cerrada. Quedan fuera a
// propósito `create`, `insert`, `upsert`, etc. (escrituras: `AuditRecorder`
// escribe con `AuditLog::create`) y `::class` (morph map).
const SCOPED_MODEL_QUERY_METHODS = [
    'query', 'on', 'onWriteConnection',
    'where', 'whereIn', 'whereKey', 'whereNull', 'whereNotNull', 'whereHas', 'whereDate', 'has',
    'find', 'findOrFail', 'findMany', 'findOr', 'all', 'first', 'firstOrFail', 'firstWhere', 'sole',
    'with', 'withTrashed', 'onlyTrashed', 'withoutGlobalScope', 'withoutGlobalScopes',
    'select', 'selectRaw', 'get', 'cursor', 'lazy', 'chunk', 'paginate', 'simplePaginate',
    'count', 'exists', 'doesntExist', 'pluck', 'value', 'max', 'min', 'sum', 'avg',
    'latest', 'oldest', 'orderBy',
];

/**
 * Mapa CERRADO recurso → modelo y ficheros sancionados (relativos a `app/`).
 * Solo puede reducirse; ampliarlo (un recurso o un fichero) exige
 * especificación aprobada por el usuario (OPEN-056-02), y un recurso nuevo
 * con ámbito restringido tiene que entrar aquí con su especificación.
 *
 * `models`: los modelos del recurso (uno solo salvo `familia`, que cubre tres, `permisos.md §3.1`). `files`: los
 * ficheros sancionados para consultar CUALQUIERA de ellos.
 *
 * @return array<string, array{models: list<class-string>, files: list<string>}>
 */
function scopedResourceMap(): array
{
    return [
        'auditoria' => [
            'models' => [AuditLog::class],
            'files' => [
                'Modules/Core/Infrastructure/EloquentAuditQuery.php',
                'Modules/Core/Infrastructure/Jobs/GenerateAuditLogExport.php',
                'Modules/Core/Infrastructure/EloquentExportRequestService.php',
            ],
        ],
        // 1.12-b (OPEN-ACAD-42, aprobada la ampliación del mapa): `reservas.eliminar` admite
        // `propios`. Toda consulta de `FacilityBooking` vive en un solo servicio.
        'reservas' => [
            'models' => [FacilityBooking::class],
            'files' => [
                'Modules/Acad/Application/FacilityBookingService.php',
            ],
        ],
        // 1.14-a (REQ-FAM-UNIT/permisos.md §3.1, aprobada la ampliación del mapa con la especificación): `familia.leer`
        // admite `unidad_familiar`. Tres modelos, un servicio sancionado por modelo (los tres del recurso, que se
        // piden entre sí unidad, tutores y alumnado dentro de la misma regla de dependencias de `Application`).
        'familia' => [
            'models' => [FamilyUnit::class, Guardian::class, FamilyUnitStudent::class],
            'files' => [
                'Modules/FamUnit/Application/FamilyUnitService.php',
                'Modules/FamUnit/Application/GuardianService.php',
                'Modules/FamUnit/Application/FamilyUnitStudentService.php',
            ],
        ],
        // `vinculo_tutor.leer` admite `unidad_familiar`: toda consulta de `GuardianStudentLink` vive en un solo servicio.
        'vinculo_tutor' => [
            'models' => [GuardianStudentLink::class],
            'files' => [
                'Modules/FamUnit/Application/GuardianLinkService.php',
            ],
        ],
        // 1.14-b (REQ-FAM-UNIT/permisos.md §3.1, `ADR-066 §9.25`, aprobada la ampliación del mapa con la especificación):
        // `consentimiento_imagen.leer` admite `unidad_familiar`. Solo `ImageConsentDecision` (`ImageConsent` no es modelo:
        // el estado se calcula) y un servicio sancionado, que además lee los vínculos para el cálculo del estado. El
        // listado de estados parte de `FamilyUnitStudent`, que se consulta en `FamilyUnitStudentService` (recurso `familia`).
        'consentimiento_imagen' => [
            'models' => [ImageConsentDecision::class],
            'files' => [
                'Modules/FamUnit/Application/ImageConsentService.php',
            ],
        ],
        // 1.14b-a (REQ-FAM-UNIT/permisos.md §8.3, `ADR-068 §6` `L1`, aprobada la ampliación del mapa el 2026-10-29):
        // `autorizado_recogida.leer` admite `unidad_familiar`. Dos modelos (`PickupAuthorization` y `PickupPhoto`) y **un
        // solo** servicio sancionado, el de la lista (patrón `consentimiento_imagen`), que además lee vínculos para la
        // composición de la lista y la exclusión por revocación.
        'autorizado_recogida' => [
            'models' => [PickupAuthorization::class, PickupPhoto::class],
            'files' => [
                'Modules/FamUnit/Application/PickupListService.php',
            ],
        ],
        // 1.15-a (REQ-ALUM/permisos.md §3.1, ampliación del mapa aprobada con la especificación, 2026-11-06): `alumno.leer`
        // admite `unidad_familiar`. Un solo modelo y un solo servicio sancionado (`StudentService`, T2 de 1.15-a: hasta
        // entonces el test de existencia de ficheros del mapa falla a propósito, `funcional.md §15`). 1.15-b y 1.15-c
        // añaden `matricula` (`Enrollment`, `GroupChangeRequest`).
        // 1.15-c (T2b, `OPEN-ALUM-08` = A): `StudentPhoto` y su servicio sancionado `StudentPhotoService` (AR-10: la lectura se
        // acota con `ScopedQuery` sobre `Student` y la foto se busca después por `student_id`).
        'alumno' => [
            'models' => [Student::class, StudentPhoto::class],
            'files' => [
                'Modules/Alum/Application/StudentService.php',
                'Modules/Alum/Application/StudentPhotoService.php',
            ],
        ],
        // 1.15-b (REQ-ALUM/permisos.md §3.1, ampliación del mapa con la especificación, funcional.md §15): `matricula.leer`
        // admite `grupo` y `unidad_familiar`. `Enrollment` y dos ficheros sancionados: `EnrollmentService` (T2, ya
        // construido: el test de existencia de ficheros del mapa lo comprueba) y el
        // veto de borrado de `acad` (RN-ALUM-26), que cuenta matrículas vivas del centro entero, sin ámbito de actor.
        // 1.15-c (T2a, ampliación del mapa con la especificación): `GroupChangeRequest` y sus dos ficheros sancionados,
        // `GroupChangeService` (listado y detalle con `ScopedQuery`, `RN-ALUM-46`) y el veto de grupos con solicitudes
        // pendientes (`RN-ALUM-47`, cuenta las del centro entero, sin ámbito de actor).
        'matricula' => [
            'models' => [Enrollment::class, GroupChangeRequest::class],
            'files' => [
                'Modules/Alum/Application/EnrollmentService.php',
                'Modules/Alum/Infrastructure/EnrollmentStructureDeletionVeto.php',
                'Modules/Alum/Application/GroupChangeService.php',
                'Modules/Alum/Infrastructure/GroupChangeRequestStructureDeletionVeto.php',
            ],
        ],
        // 1.18-b (REQ-INF/permisos.md §3.1, ampliación del mapa aprobada con funcional.md §13.3): `agenda_infantil.leer`,
        // `.crear`, `.actualizar` y `.publicar` admiten `grupo` (y `leer`, `unidad_familiar`). Solo `DailyLog`; las
        // anotaciones se alcanzan por su parte. Sancionados: el lector (vetos de grupo, resolutores y lista del día), el veto
        // de anulación y, desde el tramo 2, el servicio del personal (acota con `ScopedQuery`).
        'agenda_infantil' => [
            'models' => [DailyLog::class],
            'files' => [
                'Modules/Inf/Application/DailyLogReader.php',
                'Modules/Inf/Infrastructure/InfantDailyLogEnrollmentVeto.php',
                'Modules/Inf/Application/DailyLogService.php',
            ],
        ],
        // 1.18-c (funcional.md §13.4, ampliación del mapa aprobada): informe de desarrollo; valoraciones y observaciones se
        // alcanzan por su informe.
        'informe_desarrollo' => [
            'models' => [DevelopmentReport::class],
            'files' => [
                'Modules/Inf/Application/DevelopmentReportReader.php',
                'Modules/Inf/Application/DevelopmentReportService.php',
            ],
        ],
        // 1.18-d (funcional.md §13.5): plan de adaptación; los días se alcanzan por su plan.
        'adaptacion_infantil' => [
            'models' => [AdaptationPlan::class],
            'files' => [
                'Modules/Inf/Application/AdaptationPlanReader.php',
                'Modules/Inf/Application/AdaptationPlanService.php',
                'Modules/Inf/Infrastructure/InfantAdaptationEnrollmentVeto.php',
            ],
        ],
        // 1.13-a2 (REQ-ACAD/asistencia.md §7.2, `OPEN-ACAD-56` = A, la especificación pide la ampliación del mapa y la aprobó el
        // usuario el 2026-11-14): `asistencia.leer`, `.crear`, `.actualizar` y `.eliminar` admiten `grupo` y `clase`. Dos modelos
        // (`AttendanceRoll` y `AttendanceMark`, que hereda el alcance de su pase); `1.13-b` T1 añade `AttendanceAlert` (se alcanza por `grupo` y `todos`, `RN-ACAD-192`) y el ámbito `unidad_familiar` sobre marcas (`RN-ACAD-182`). Ficheros sancionados de T1: el servicio de
        // pertenencia docente que consultan los resolutores y los dos vetos (cuentan pases y marcas del centro entero, sin
        // ámbito de actor). El servicio único de pases de T2 se añade aquí con su `arch()`.
        'asistencia' => [
            'models' => [AttendanceRoll::class, AttendanceMark::class, AttendanceAlert::class],
            'files' => [
                'Modules/Asistencia/Application/AttendanceScopeService.php',
                'Modules/Asistencia/Application/AttendanceRollService.php',
                // 1.13-b T2: informes (marcas y resumen) y alertas (umbral dentro de la transacción del pase, bandeja y atención).
                'Modules/Asistencia/Application/AttendanceReportService.php',
                'Modules/Asistencia/Application/AttendanceAlertService.php',
                'Modules/Asistencia/Infrastructure/AttendanceMarkEnrollmentVeto.php',
                'Modules/Asistencia/Infrastructure/AttendanceRollGroupDeletionVeto.php',
            ],
        ],
        // 1.16-a (REQ-CALIF/permisos.md §3.1, ampliación del mapa aprobada con la especificación, `OPEN-CALIF-05`):
        // `evaluacion.leer` admite `grupo` y `clase` (decisión del usuario, 2026-12-22); `calificacion.leer` y `.actualizar`, `grupo`, `clase` y `unidad_familiar`.
        // Sancionados: el servicio de ámbito que consultan los resolutores y los vetos (cuentan filas del centro entero,
        // sin ámbito de actor). Los servicios de T3 y los elementos de `1.16-b` se añaden aquí con su `arch()`.
        'evaluacion' => [
            'models' => [GroupEvaluation::class, GroupEvaluationTransition::class],
            'files' => [
                'Modules/Calif/Application/CalifScopeService.php',
                'Modules/Calif/Infrastructure/GroupEvaluationStructureDeletionVeto.php',
                // 1.16-a T3a: apertura de evaluaciones de grupo (y el recuento del borrado de su período, `RN-CALIF-13`).
                'Modules/Calif/Application/GroupEvaluationService.php',
                // 1.16-b T2 (ampliación del mapa aprobada, funcional.md §14.3): transiciones y validación de cierre del curso
                // (esta cuenta el centro entero, sin actor, como un veto).
                'Modules/Calif/Application/GroupEvaluationTransitionService.php',
                'Modules/Calif/Infrastructure/UnpublishedEvaluationsClosureCheck.php',
            ],
        ],
        'calificacion' => [
            'models' => [Grade::class, GradingComponent::class, ComponentGrade::class],
            'files' => [
                'Modules/Calif/Infrastructure/GradeEnrollmentVeto.php',
                'Modules/Calif/Infrastructure/GradeGradingScaleVeto.php',
                'Modules/Calif/Infrastructure/GradeSubjectStructureDeletionVeto.php',
                // 1.16-a T3a: recuento de `RN-CALIF-16`; como los vetos, del centro entero y sin ámbito de actor.
                'Modules/Calif/Application/AssignmentGradeUsage.php',
                // 1.16-a T3b: rejilla, escritura por conjunto y detalle.
                'Modules/Calif/Application/GradeService.php',
                // 1.16-b T1 (ampliación del mapa aprobada, funcional.md §14.3): elementos ponderados y sus notas.
                'Modules/Calif/Application/ComponentService.php',
                // 1.16-b T3: historial académico.
                'Modules/Calif/Application/AcademicRecordService.php',
            ],
        ],
        // 1.16-c2 (`OPEN-CALIF-45`, `competencias-1.16-c.md §8`): valoraciones por competencia.
        'evaluacion_competencias' => [
            'models' => [CompetencyResult::class],
            'files' => [
                'Modules/Calif/Application/CompetencyResultService.php',
                // Recuentos del centro entero, sin actor: veto de matrícula y «¿hay valoraciones?» del catálogo.
                'Modules/Calif/Application/CompetencyResultUsage.php',
                'Modules/Calif/Infrastructure/CompetencyResultEnrollmentVeto.php',
            ],
        ],
        // 1.17-a (REQ-CALIF/permisos.md §3.1, `OPEN-CALIF-05`): boletines y emisiones. La emisión, la lectura y la
        // generación (trabajo en cola, a través de `ReportCardGenerator`).
        'boletin' => [
            'models' => [ReportCard::class, ReportCardRun::class, ReportCardValidation::class],
            'files' => [
                'Modules/Calif/Application/ReportCardRunService.php',
                'Modules/Calif/Application/ReportCardService.php',
                'Modules/Calif/Application/ReportCardGenerator.php',
                // 1.17-b1 (boletines-1.17-b.md §5, aprobado el 2026-12-28): validación.
                'Modules/Calif/Application/ReportCardValidationService.php',
            ],
        ],
    ];
}

/**
 * @param  array<string, string>  $sources  ruta relativa => código
 * @param  list<string>  $sanctioned
 * @return list<string> ficheros no sancionados que consultan el modelo
 */
function unsanctionedModelQueries(array $sources, string $model, array $sanctioned): array
{
    $found = [];

    foreach ($sources as $path => $source) {
        if (in_array($path, $sanctioned, true)) {
            continue;
        }

        $queries = array_intersect(PhpScanner::staticCallsOn($source, $model), SCOPED_MODEL_QUERY_METHODS);

        if ($queries !== []) {
            $found[] = $path.' ('.implode(', ', array_unique($queries)).')';
        }
    }

    return $found;
}

/**
 * @return array<string, string> ruta relativa a `app/` => código
 */
function appSources(): array
{
    $appPath = app_path();
    $sources = [];

    foreach (PhpScanner::phpFiles($appPath) as $file) {
        $sources[substr($file, strlen($appPath) + 1)] = file_get_contents($file);
    }

    return $sources;
}

test('AR-10 CA-056-11: todo permiso con ámbito distinto de todos tiene su recurso en el mapa cerrado', function (): void {
    $map = scopedResourceMap();
    $permissions = ArchitectureModules::declaredPermissions();

    expect(count($permissions))->toBeGreaterThan(0);

    $missing = [];

    foreach ($permissions as $permission) {
        if (($permission['applicable_scopes'] ?? ['todos']) !== ['todos'] && ! isset($map[$permission['resource']])) {
            $missing[$permission['resource']] = $permission['code'];
        }
    }

    expect($missing)->toBe([], 'recursos con ámbito restringido sin entrada en el mapa de AR-10 (ADR-044 §8 (3), ScopedQuery): '.implode(', ', array_keys($missing)));
});

test('AR-10 CA-056-11 CA-056-15: cada recurso del mapa sigue teniendo un permiso con ámbito restringido', function (): void {
    $scoped = [];

    foreach (ArchitectureModules::declaredPermissions() as $permission) {
        if (($permission['applicable_scopes'] ?? ['todos']) !== ['todos']) {
            $scoped[$permission['resource']] = true;
        }
    }

    $stale = array_values(array_diff(array_keys(scopedResourceMap()), array_keys($scoped)));

    expect($stale)->toBe([], 'entradas del mapa de AR-10 que ya no hacen falta, retirarlas: '.implode(', ', $stale))
        ->and(array_keys(scopedResourceMap()))->toBe(['auditoria', 'reservas', 'familia', 'vinculo_tutor', 'consentimiento_imagen', 'autorizado_recogida', 'alumno', 'matricula', 'agenda_infantil', 'informe_desarrollo', 'adaptacion_infantil', 'asistencia', 'evaluacion', 'calificacion', 'evaluacion_competencias', 'boletin']);
});

test('AR-10 CA-056-11: ningún fichero de app/ fuera de los sancionados hace una consulta estática sobre el modelo de un recurso con ámbito', function (): void {
    $sources = appSources();

    expect(count($sources))->toBeGreaterThan(100);

    foreach (scopedResourceMap() as $resource => $entry) {
        foreach ($entry['models'] as $model) {
            $violations = unsanctionedModelQueries($sources, $model, $entry['files']);

            expect($violations)->toBe([], "consulta directa sobre {$model} (recurso {$resource}) sin pasar por ScopedQuery: ".implode('; ', $violations));
        }
    }
});

test('AR-10 CA-056-11 CA-056-15: cada fichero sancionado existe y sigue consultando el modelo', function (): void {
    $sources = appSources();

    foreach (scopedResourceMap() as $entry) {
        foreach ($entry['files'] as $file) {
            expect(isset($sources[$file]))->toBeTrue("{$file}: el fichero sancionado ya no existe, retirarlo del mapa");

            // Basta con que consulte alguno de los modelos del recurso.
            $queries = [];

            foreach ($entry['models'] as $model) {
                $queries = [...$queries, ...array_intersect(PhpScanner::staticCallsOn($sources[$file], $model), SCOPED_MODEL_QUERY_METHODS)];
            }

            expect($queries)->not->toBe([], "{$file} ya no consulta ningún modelo de su recurso: retirarlo del mapa de AR-10");
        }
    }
});

foreach ([EloquentAuditQuery::class, GenerateAuditLogExport::class, EloquentExportRequestService::class] as $sanctionedClass) {
    arch("AR-10 CA-056-11: el fichero sancionado {$sanctionedClass} usa ScopedQuery")
        ->expect($sanctionedClass)
        ->toUse(ScopedQuery::class);
}

arch('AR-10 CA-056-11 REQ-INF-004: el servicio sancionado del plan de adaptación usa ScopedQuery')
    ->expect(AdaptationPlanService::class)
    ->toUse(ScopedQuery::class);

arch('AR-10 CA-056-11 REQ-INF-003: el servicio sancionado del parte diario usa ScopedQuery')
    ->expect(DailyLogService::class)
    ->toUse(ScopedQuery::class);

arch('AR-10 CA-056-11 CA-ACAD-139: el fichero sancionado de reservas usa ScopedQuery')
    ->expect(FacilityBookingService::class)
    ->toUse(ScopedQuery::class);

foreach ([FamilyUnitService::class, GuardianService::class, FamilyUnitStudentService::class, GuardianLinkService::class, ImageConsentService::class, PickupListService::class] as $sanctionedClass) {
    arch("AR-10 CA-056-11 CA-FAM-UNIT-046: el fichero sancionado {$sanctionedClass} usa ScopedQuery")
        ->expect($sanctionedClass)
        ->toUse(ScopedQuery::class);
}

foreach ([StudentService::class, StudentPhotoService::class, GroupChangeService::class] as $sanctionedClass) {
    arch("AR-10 CA-056-11 CA-ALUM-062: el fichero sancionado {$sanctionedClass} usa ScopedQuery")
        ->expect($sanctionedClass)
        ->toUse(ScopedQuery::class);
}

foreach ([AttendanceRollService::class, AttendanceReportService::class, AttendanceAlertService::class] as $attendanceService) {
    arch("AR-10 CA-056-11 CA-ACAD-174 RN-ACAD-181: {$attendanceService} usa ScopedQuery")
        ->expect($attendanceService)
        ->toUse(ScopedQuery::class);
}

arch('AR-10 CA-056-11 RN-CALIF-20: el servicio de evaluaciones de grupo usa ScopedQuery')
    ->expect(GroupEvaluationService::class)
    ->toUse(ScopedQuery::class);

arch('AR-10 CA-056-11 CA-CALIF-044: el servicio de transiciones de evaluaciones usa ScopedQuery')
    ->expect(GroupEvaluationTransitionService::class)
    ->toUse(ScopedQuery::class);

arch('AR-10 CA-056-11 RN-CALIF-35: el servicio de calificaciones usa ScopedQuery')
    ->expect(GradeService::class)
    ->toUse(ScopedQuery::class);

arch('AR-10 CA-056-11 CA-CALIF-047: el servicio de elementos ponderados usa ScopedQuery')
    ->expect(ComponentService::class)
    ->toUse(ScopedQuery::class);

arch('AR-10 CA-056-11 CA-CALIF-043: el servicio del historial académico usa ScopedQuery')
    ->expect(AcademicRecordService::class)
    ->toUse(ScopedQuery::class);

test('AR-10 CA-056-11: las clases sancionadas de los arch() coinciden con los ficheros del mapa', function (): void {
    $toPath = static fn (string $c): string => str_replace('\\', '/', substr($c, strlen('App\\'))).'.php';

    expect(array_map($toPath, [EloquentAuditQuery::class, GenerateAuditLogExport::class, EloquentExportRequestService::class]))->toBe(scopedResourceMap()['auditoria']['files'])
        ->and(array_map($toPath, [FacilityBookingService::class]))->toBe(scopedResourceMap()['reservas']['files'])
        ->and(array_map($toPath, [FamilyUnitService::class, GuardianService::class, FamilyUnitStudentService::class]))->toBe(scopedResourceMap()['familia']['files'])
        ->and(array_map($toPath, [GuardianLinkService::class]))->toBe(scopedResourceMap()['vinculo_tutor']['files'])
        ->and(array_map($toPath, [ImageConsentService::class]))->toBe(scopedResourceMap()['consentimiento_imagen']['files'])
        ->and(array_map($toPath, [PickupListService::class]))->toBe(scopedResourceMap()['autorizado_recogida']['files'])
        ->and(array_map($toPath, [StudentService::class, StudentPhotoService::class]))->toBe(scopedResourceMap()['alumno']['files'])
        ->and($toPath(AttendanceRollService::class))->toBeIn(scopedResourceMap()['asistencia']['files'])
        ->and($toPath(AttendanceReportService::class))->toBeIn(scopedResourceMap()['asistencia']['files'])
        ->and($toPath(AttendanceAlertService::class))->toBeIn(scopedResourceMap()['asistencia']['files'])
        ->and($toPath(GroupEvaluationService::class))->toBeIn(scopedResourceMap()['evaluacion']['files'])
        ->and($toPath(GroupEvaluationTransitionService::class))->toBeIn(scopedResourceMap()['evaluacion']['files'])
        ->and($toPath(GradeService::class))->toBeIn(scopedResourceMap()['calificacion']['files'])
        ->and($toPath(ComponentService::class))->toBeIn(scopedResourceMap()['calificacion']['files'])
        ->and($toPath(AcademicRecordService::class))->toBeIn(scopedResourceMap()['calificacion']['files'])
        ->and(array_map($toPath, [ReportCardRunService::class, ReportCardService::class, ReportCardGenerator::class, ReportCardValidationService::class]))->toBe(scopedResourceMap()['boletin']['files']);
});

test('AR-10 CA-056-14 control negativo: la función detecta consulta no sancionada y no detecta ::class, escrituras ni comentarios', function (): void {
    $model = 'App\Models\AuditLog';
    $sources = [
        'A/Mala.php' => "<?php\nnamespace App\\A;\nuse App\\Models\\AuditLog;\nclass Mala { function f() { return AuditLog::query()->get(); } }",
        'A/MalaFqcn.php' => "<?php\nnamespace App\\A;\nclass MalaFqcn { function f() { return \\App\\Models\\AuditLog::where('a', 1); } }",
        'A/Escribe.php' => "<?php\nnamespace App\\A;\nuse App\\Models\\AuditLog;\nclass Escribe { function f() { return AuditLog::create([]); } }",
        'A/MorphMap.php' => "<?php\nnamespace App\\A;\nuse App\\Models\\AuditLog;\nclass MorphMap { function f() { return [AuditLog::class]; } }",
        'A/Comentario.php' => "<?php\nnamespace App\\A;\nuse App\\Models\\AuditLog;\n// AuditLog::query()\nclass Comentario {}",
        'A/Sancionada.php' => "<?php\nnamespace App\\A;\nuse App\\Models\\AuditLog;\nclass Sancionada { function f() { return AuditLog::query(); } }",
    ];

    expect(unsanctionedModelQueries($sources, $model, ['A/Sancionada.php']))->toBe([
        'A/Mala.php (query)',
        'A/MalaFqcn.php (where)',
    ]);
});
