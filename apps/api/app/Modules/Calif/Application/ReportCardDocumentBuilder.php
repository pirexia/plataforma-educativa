<?php

namespace App\Modules\Calif\Application;

use App\Http\Middleware\ResolveApiLocale;
use App\Modules\Acad\Domain\CourseDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\GroupTutorDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Http\Resources\GradePresenter;
use App\Modules\Core\Domain\CentreIdentityReader;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Core\Domain\UserDirectory;
use App\Support\I18n\TranslationResolver;
use App\Support\Pdf\PdfAsset;
use App\Support\Pdf\PdfDocument;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-52`, `-53`, `OPEN-CALIF-24`, `-32` (1.17-a, `REQ-CALIF-002`): reúne, releído de la
 * base (P9), lo que imprime un boletín en su idioma y lo pasa a `ReportCardTemplate`. Sin estado: fija el idioma de la
 * aplicación mientras compone y lo devuelve como estaba.
 */
final class ReportCardDocumentBuilder
{
    private const MAX_LOGO_PIXELS = 12_000_000;

    public function __construct(
        private readonly EnrollmentRoster $roster,
        private readonly PersonDirectory $people,
        private readonly GroupDirectory $groups,
        private readonly SubjectDirectory $subjects,
        private readonly GradingScaleDirectory $scales,
        private readonly CentreIdentityReader $centre,
        private readonly TenantSettingsReader $settings,
        private readonly GroupEvaluationService $evaluations,
        private readonly GradeService $grades,
        private readonly GradePresenter $presenter,
        private readonly CourseDirectory $courses,
        private readonly GroupTutorDirectory $tutors,
        private readonly UserDirectory $users,
        private readonly ReportCardSettingsService $reportSettings,
        private readonly ReportCardTemplate $template,
    ) {}

    /** El logotipo del centro va salvo que `$withLogo` sea falso: el motor puede rechazar el fichero que subió. */
    public function build(ReportCard $card, GroupEvaluation $evaluation, bool $withLogo = true): PdfDocument
    {
        $previous = app()->getLocale();
        app()->setLocale(ResolveApiLocale::TO_LARAVEL_LOCALE[$card->locale] ?? 'es');

        try {
            return $this->compose($card, $evaluation, $withLogo);
        } finally {
            app()->setLocale($previous);
        }
    }

    private function compose(ReportCard $card, GroupEvaluation $evaluation, bool $withLogo): PdfDocument
    {
        $entry = $this->roster->entriesByIds([(int) $card->enrollment_id])[(int) $card->enrollment_id]
            ?? throw new ReportCardUnavailable('enrollment_unavailable');
        $grades = $this->grades->reportCardGrades((int) $evaluation->id, (int) $card->enrollment_id);
        $scales = $this->scales->findManyById(array_values(array_unique(array_map(static fn ($g): int => (int) $g->grading_scale_id, $grades))));
        $default = $this->settings->defaultLocale();
        $text = static fn (array $translations): string => TranslationResolver::text($translations, $card->locale, $default);
        $rows = [];

        foreach ($this->subjects->subjectsOfGroup((int) $evaluation->group_id) as $subject) {
            $grade = $grades[$subject->id] ?? null;
            $cell = $this->presenter->cell($grade, $evaluation, $scales);
            $rows[] = [
                'subject' => $text($subject->nameTranslations),
                'value' => trim(implode(' ', array_filter([$cell['value'], $cell['label']]))),
                'comment' => (string) $cell['comment'],
            ];
        }

        $group = $this->groups->findById((int) $evaluation->group_id);
        $course = $group === null ? null : $this->courses->findById($group->courseId);

        return $this->template->document($card->locale, [
            'centre' => $this->centre->name(),
            'student' => $this->people->refsByIds([$entry->studentPersonId])[$entry->studentPersonId]->displayName ?? '',
            'course' => $course === null ? '' : $text($course->nameTranslations),
            'group' => $group->code ?? '',
            'evaluation' => $text($this->evaluations->periodNameTranslations((int) $evaluation->evaluation_period_id)),
            'rows' => $rows,
            'tutors' => $this->tutorNames((int) $evaluation->group_id),
            'footer' => $text($this->reportSettings->find()->footer_translations ?? []),
        ], $withLogo ? $this->logo() : null);
    }

    /** @return list<string> en el orden de asignación; un usuario borrado no tiene nombre y no sale */
    private function tutorNames(int $groupId): array
    {
        $ids = $this->tutors->tutorUserIdsOf($groupId);
        $names = $this->users->displayNamesByIds($ids);

        return array_values(array_filter(array_map(static fn (int $id): string => $names[$id] ?? '', $ids)));
    }

    /** El motor no admite WebP: se convierte a PNG con `gd`. Sin logotipo utilizable, el boletín sale con el nombre. */
    private function logo(): ?PdfAsset
    {
        $logo = $this->centre->logo();

        if ($logo === null) {
            return null;
        }

        if ($logo->mimeType !== 'image/webp') {
            return new PdfAsset($logo->mimeType, $logo->contents);
        }

        // Dimensiones antes de decodificar: el mismo tope de píxeles que aplica el servicio.
        $size = @getimagesizefromstring($logo->contents);

        if ($size === false || $size[0] * $size[1] > self::MAX_LOGO_PIXELS) {
            return null;
        }

        $image = @imagecreatefromstring($logo->contents);

        if ($image === false) {
            return null;
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        imagepng($image);

        return new PdfAsset('image/png', (string) ob_get_clean());
    }
}
