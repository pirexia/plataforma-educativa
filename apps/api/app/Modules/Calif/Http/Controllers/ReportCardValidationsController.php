<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\ReportCardValidationService;
use App\Modules\Calif\Http\Requests\StoreReportCardValidationBatchRequest;
use App\Modules\Calif\Http\Requests\StoreReportCardValidationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** REQ-CALIF/boletines-1.17-b.md §6 (1.17-b1): validación de boletines. Permiso `boletin.firmar`. */
class ReportCardValidationsController extends CalifController
{
    public function store(StoreReportCardValidationRequest $request, string $publicId, ReportCardValidationService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $request->assertCurrentStatement();

        $result = $service->validate($publicId, $actor, $this->decision($request), $this->client($request));
        $validation = $result['validation'];

        return response()->json([
            'public_id' => (string) $validation->public_id,
            'report_card' => (string) $result['card']->public_id,
            'acting_as' => $validation->acting_as,
            'statement_version' => $validation->statement_version,
            'locale' => $validation->locale,
            'validated_at' => $validation->occurred_at,
        ], $result['created'] ? 201 : 200);
    }

    public function storeBatch(StoreReportCardValidationBatchRequest $request, string $publicId, ReportCardValidationService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $request->assertCurrentStatement();

        return response()->json($service->validateBatch($publicId, $request->reportCards(), $actor, $this->decision($request), $this->client($request)));
    }

    /** @return array{ip: string|null, user_agent: string|null} */
    private function client(Request $request): array
    {
        return ['ip' => $request->ip(), 'user_agent' => $request->userAgent()];
    }
}
