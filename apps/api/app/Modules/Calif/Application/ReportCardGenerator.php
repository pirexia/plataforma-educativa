<?php

namespace App\Modules\Calif\Application;

use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Files\ObjectDeletionFailedException;
use App\Support\Files\PrivateObjectStore;
use App\Support\Modules\ModuleAvailability;
use App\Support\Pdf\PdfRenderer;
use App\Support\Pdf\PdfRendererUnavailable;
use App\Support\Pdf\PdfRenderingFailed;
use App\Support\Pdf\PdfResourceMissing;
use App\Support\Pdf\RenderedPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-55`, `-56`, `-58`, P1 (1.17-a, `REQ-CALIF-002`): genera **un** boletín. Primero el
 * objeto, después la fila; idempotente. Fichero sancionado de `AR-10` (recurso `boletin`). No vuelve a resolver ámbitos:
 * genera exactamente la fila creada por la petición ya autorizada (`permisos.md §3.2`).
 *
 * `PdfRendererUnavailable` sale sin tratar para que el trabajo reintente; lo demás deja el boletín `fallido`.
 */
final class ReportCardGenerator
{
    public function __construct(
        private readonly ReportCardRunService $runs,
        private readonly ReportCardDocumentBuilder $builder,
        private readonly GroupEvaluationService $evaluations,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly PdfRenderer $renderer,
        private readonly PrivateObjectStore $objects,
        private readonly ModuleAvailability $modules,
    ) {}

    public function generate(int $cardId, bool $lastAttempt = false): void
    {
        $card = ReportCard::query()->whereKey($cardId)->first();

        // Inexistente, de otro centro (`INV-001`), o ya terminado (`RN-CALIF-56`).
        if ($card === null) {
            return;
        }

        if ($card->status !== 'pendiente') {
            $this->runs->refresh((int) $card->report_card_run_id);

            return;
        }

        if (! $this->isWritable((int) $card->academic_year_id)) {
            Log::warning('calif.report_card.year_read_only', ['report_card_id' => $card->getKey()]);

            return;
        }

        $this->runs->markStarted((int) $card->report_card_run_id);

        try {
            $this->produce($card, $lastAttempt);
        } catch (ReportCardUnavailable $e) {
            $this->fail($cardId, $e->reason);
        } catch (PdfRenderingFailed) {
            $this->fail($cardId, 'render_failed');
        } catch (PdfResourceMissing) {
            $this->fail($cardId, 'resource_missing');
        }

        $this->runs->refresh((int) $card->report_card_run_id);
    }

    /** Deja `fallido` un boletín `pendiente` y recuenta su emisión. */
    public function fail(int $cardId, string $code): void
    {
        $runId = DB::transaction(function () use ($cardId, $code): ?int {
            $card = ReportCard::query()->whereKey($cardId)->lockForUpdate()->first();

            if ($card === null || ! $this->isWritable((int) $card->academic_year_id)) {
                return null;
            }

            if ($card->status === 'pendiente') {
                $card->fill(['status' => 'fallido', 'failure_code' => $code])->save();
            }

            return (int) $card->report_card_run_id;
        });

        if ($runId !== null) {
            $this->runs->refresh($runId);
        }
    }

    private function isWritable(int $academicYearId): bool
    {
        $year = DB::transaction(fn () => $this->sharedLock->lockForShareById($academicYearId));

        return $year !== null && ! $year->isReadOnly();
    }

    private function produce(ReportCard $card, bool $lastAttempt): void
    {
        if (! $this->modules->isEnabled('calif')) {
            throw new ReportCardUnavailable('module_disabled');
        }

        $evaluation = $this->evaluations->byId((int) $card->group_evaluation_id);
        $this->assertStillClosed($evaluation, $evaluation->closed_at?->getTimestamp());
        $closedAt = $evaluation->closed_at?->getTimestamp();

        $pdf = $this->render($card, $evaluation, $lastAttempt);
        $key = $this->objects->put(ReportCardService::AREA, $pdf->bytes, 'pdf');
        $stored = false;

        try {
            $stored = $this->store($card, $closedAt, $key, $pdf);
        } finally {
            // Sin fila que lo cite, el objeto sobra; si el borrado fallara, lo recoge el barrido (P4).
            if (! $stored) {
                try {
                    $this->objects->delete($key);
                } catch (ObjectDeletionFailedException) {
                    // No tapar la excepción en curso; lo recoge el barrido.
                }
            }
        }
    }

    /**
     * Si el motor rechaza el documento con logotipo, se maqueta sin él: el boletín sale con el nombre (`RN-CALIF-53`).
     * También en el último intento, si el fallo tardó como un tiempo agotado (un SVG que no acaba, #1061); un servicio
     * caído falla enseguida y no quita el logotipo.
     */
    private function render(ReportCard $card, GroupEvaluation $evaluation, bool $lastAttempt): RenderedPdf
    {
        $document = $this->builder->build($card, $evaluation);
        $startedAt = microtime(true);

        try {
            return $this->renderer->render($document);
        } catch (PdfRenderingFailed|PdfResourceMissing|PdfRendererUnavailable $e) {
            $slow = $lastAttempt && microtime(true) - $startedAt >= (int) config('calif.report_cards.slow_logo_seconds', 30);

            if ($document->assets === [] || ($e instanceof PdfRendererUnavailable && ! $slow)) {
                throw $e;
            }

            Log::warning('calif.report_card.logo_rejected', ['report_card_id' => $card->getKey()]);

            return $this->renderer->render($this->builder->build($card, $evaluation, withLogo: false));
        }
    }

    private function store(ReportCard $card, ?int $closedAt, string $key, RenderedPdf $pdf): bool
    {
        return DB::transaction(function () use ($card, $closedAt, $key, $pdf): bool {
            $year = $this->sharedLock->lockForShareById((int) $card->academic_year_id);

            if ($year === null || $year->isReadOnly()) {
                throw new ReportCardUnavailable('academic_year_closed');
            }

            // P1: con `FOR SHARE` de la evaluación, una reapertura espera; si ya la hubo, se nota en `closed_at`.
            $this->assertStillClosed($this->evaluations->lockForGrading((int) $card->group_evaluation_id), $closedAt);

            $current = ReportCard::query()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();

            if ($current->status !== 'pendiente') {
                return false;
            }

            // `RN-CALIF-58`: el vigente anterior pasa a `sustituido` en la misma transacción (antes, por el índice único).
            $previous = ReportCard::query()
                ->where('group_evaluation_id', $current->group_evaluation_id)
                ->where('enrollment_id', $current->enrollment_id)
                ->where('locale', $current->locale)
                ->where('status', 'generado')
                ->lockForUpdate()
                ->get();

            foreach ($previous as $old) {
                $old->fill(['status' => 'sustituido'])->save();
            }

            $current->fill([
                'status' => 'generado',
                'object_key' => $key,
                'sha256' => $pdf->sha256,
                'size_bytes' => strlen($pdf->bytes),
                'page_count' => $pdf->pages,
                'generated_at' => now(),
            ])->save();

            return true;
        });
    }

    private function assertStillClosed(GroupEvaluation $evaluation, ?int $closedAt): void
    {
        if ($evaluation->status !== 'cerrada' || $evaluation->closed_at?->getTimestamp() !== $closedAt) {
            throw new ReportCardUnavailable('evaluation_reopened');
        }
    }
}
