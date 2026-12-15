<?php

namespace App\Modules\Acad\Infrastructure;

use App\Modules\Acad\Application\FrameCoexistence;
use App\Modules\Acad\Domain\Models\TimetableFrame;
use App\Modules\Acad\Domain\Models\TimetableSession;
use App\Modules\Acad\Domain\TimetableSessionDirectory;
use App\Modules\Acad\Domain\TimetableSessionSummary;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * §8.2 (1.13-a1), INV-001: parte de `TimetableSession` (`TenantScope` y borrado lógico); franja, marco, asignación y
 * asignatura se unen acotados por `tenant_id` y fila viva. El marco vigente ese día es el de `RN-ACAD-141`
 * (`FrameCoexistence::constrainInForceOn`). Memoiza por petición, centro y fecha (registrada con `scoped()`).
 */
final class EloquentTimetableSessionDirectory implements TimetableSessionDirectory
{
    /** @var array<string, list<TimetableSessionSummary>> */
    private array $byUser = [];

    /** @var array<string, ?TimetableSessionSummary> */
    private array $byPublicId = [];

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function sessionsOfUserOn(int $userId, int $academicYearId, CarbonImmutable $date): array
    {
        $day = $date->toDateString();
        $key = $this->tenantContext->tenantId().":{$userId}:{$academicYearId}:{$day}";

        if (! isset($this->byUser[$key])) {
            $query = $this->base()
                ->where('timetable_sessions.academic_year_id', $academicYearId)
                ->where('ta.user_id', $userId)
                ->where('ts.weekday', $date->dayOfWeekIso);

            FrameCoexistence::constrainInForceOn($query, $day);

            $this->byUser[$key] = $query->orderBy('ts.starts_at')->orderBy('timetable_sessions.id')->get()
                ->map(fn ($row): TimetableSessionSummary => $this->summarize($row, true))
                ->all();
        }

        return $this->byUser[$key];
    }

    public function findByPublicIdOn(string $publicId, CarbonImmutable $date): ?TimetableSessionSummary
    {
        $day = $date->toDateString();
        $key = $this->tenantContext->tenantId().":{$publicId}:{$day}";

        if (! array_key_exists($key, $this->byPublicId)) {
            $row = $this->base()->where('timetable_sessions.public_id', $publicId)->first();

            $this->byPublicId[$key] = $row === null ? null : $this->summarize($row, $this->occurs($row, $date));
        }

        return $this->byPublicId[$key];
    }

    public function findManyById(array $ids): array
    {
        $unique = array_values(array_unique($ids));

        if ($unique === []) {
            return [];
        }

        $result = [];

        foreach ($this->base()->whereIn('timetable_sessions.id', $unique)->get() as $row) {
            $result[(int) $row->id] = $this->summarize($row, false);
        }

        return $result;
    }

    /** @return Builder<TimetableSession> */
    private function base(): Builder
    {
        return TimetableSession::query()
            ->join('time_slots as ts', 'ts.id', '=', 'timetable_sessions.time_slot_id')
            ->join('timetable_frames as f', 'f.id', '=', 'ts.timetable_frame_id')
            ->join('teaching_assignments as ta', 'ta.id', '=', 'timetable_sessions.teaching_assignment_id')
            ->join('group_subjects as gs', 'gs.id', '=', 'ta.group_subject_id')
            ->whereColumn('ts.tenant_id', 'timetable_sessions.tenant_id')
            ->whereColumn('f.tenant_id', 'timetable_sessions.tenant_id')
            ->whereColumn('ta.tenant_id', 'timetable_sessions.tenant_id')
            ->whereColumn('gs.tenant_id', 'timetable_sessions.tenant_id')
            ->whereNull('ts.deleted_at')
            ->whereNull('f.deleted_at')
            ->whereNull('ta.deleted_at')
            ->whereNull('gs.deleted_at')
            ->select([
                'timetable_sessions.id', 'timetable_sessions.public_id', 'timetable_sessions.academic_year_id',
                'ta.user_id', 'ta.group_id', 'ta.subgroup_id', 'gs.subject_id',
                'ts.weekday', 'ts.starts_at', 'ts.ends_at', 'f.id as frame_id', 'f.frame_type',
            ]);
    }

    private function occurs(object $row, CarbonImmutable $date): bool
    {
        if ((int) $row->weekday !== $date->dayOfWeekIso) {
            return false;
        }

        $query = TimetableFrame::query()->whereKey((int) $row->frame_id);
        FrameCoexistence::constrainInForceOn($query, $date->toDateString(), 'timetable_frames');

        return $query->exists();
    }

    private function summarize(object $row, bool $occurs): TimetableSessionSummary
    {
        return new TimetableSessionSummary(
            (int) $row->id,
            (string) $row->public_id,
            (int) $row->academic_year_id,
            (int) $row->user_id,
            (int) $row->group_id,
            $row->subgroup_id === null ? null : (int) $row->subgroup_id,
            (int) $row->subject_id,
            (int) $row->weekday,
            (string) $row->starts_at,
            (string) $row->ends_at,
            (int) $row->frame_id,
            (string) $row->frame_type,
            $occurs,
        );
    }
}
