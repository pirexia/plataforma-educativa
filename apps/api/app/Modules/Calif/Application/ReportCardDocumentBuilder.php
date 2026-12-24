<?php

namespace App\Modules\Calif\Application;

use App\Http\Middleware\ResolveApiLocale;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Http\Resources\GradePresenter;
use App\Modules\Core\Domain\CentreIdentityReader;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Support\I18n\TranslationResolver;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\PdfProfile;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-52`, `-53`, `OPEN-CALIF-24` (1.17-a, T2): el `PdfDocument` de un boletín en su idioma,
 * releído de la base (P9). **Plantilla mínima**: la definitiva (tutores, pie, logotipo y aviso) llega en T3. Sin estado:
 * fija el idioma de la aplicación mientras compone y lo devuelve como estaba.
 */
final class ReportCardDocumentBuilder
{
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
    ) {}

    public function build(ReportCard $card, GroupEvaluation $evaluation): PdfDocument
    {
        $previous = app()->getLocale();
        app()->setLocale(ResolveApiLocale::TO_LARAVEL_LOCALE[$card->locale] ?? 'es');

        try {
            return $this->compose($card, $evaluation);
        } finally {
            app()->setLocale($previous);
        }
    }

    private function compose(ReportCard $card, GroupEvaluation $evaluation): PdfDocument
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

        $title = __('calif.report_card.title');

        return new PdfDocument(
            html: view('pdf.report-card', [
                'locale' => $card->locale,
                'title' => $title,
                'centre' => $this->centre->name(),
                'student' => $this->people->refsByIds([$entry->studentPersonId])[$entry->studentPersonId]->displayName ?? '',
                'group' => $this->groups->findById((int) $evaluation->group_id)->code ?? '',
                'evaluation' => $text($this->evaluations->periodNameTranslations((int) $evaluation->evaluation_period_id)),
                'rows' => $rows,
            ])->render(),
            locale: $card->locale,
            profile: PdfProfile::Archival,
            title: $title,
        );
    }
}
