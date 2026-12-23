<?php

namespace App\Modules\Alum\Application;

use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Support\Api\ApiException;
use App\Support\Modules\ModuleAvailability;

/**
 * §7.2 (1.13-a1): único sitio de `alum` que ejecuta el registro de vetos de matrícula. Solo los de módulos utilizables
 * en el centro (`ModuleAvailability::isEnabled()`, `RN-CURSO-60`).
 */
final class EnrollmentVetoes
{
    public function __construct(
        private readonly EnrollmentVetoRegistry $registry,
        private readonly ModuleAvailability $modules,
    ) {}

    /**
     * `409 alum.conflict.has_dependents` con `params.dependents` (claves técnicas, sin repetir) en `errors.dependents[0]`
     * si algún veto del caso se cumple. Si un veto trae error propio (`EnrollmentVetoFailure::$errorCode`), manda el primero
     * que lo traiga: `409` con ese código y sus parámetros en `errors.group[0]`. Llamar dentro de la transacción de la operación.
     */
    public function assertAllowed(EnrollmentVetoContext $context): void
    {
        $dependents = [];

        foreach ($this->registry->all() as $veto) {
            if ($veto->appliesTo() !== $context->case || ! $this->modules->isEnabled($veto->moduleCode())) {
                continue;
            }

            $failure = $veto->check($context);

            if ($failure !== null && $failure->errorCode !== null) {
                $code = $failure->errorCode;

                throw ApiException::conflict($code, $failure->errorParams, [
                    'group' => [['code' => $code, 'message' => __($code, $failure->errorParams), 'params' => $failure->errorParams]],
                ]);
            }

            if ($failure !== null && ! in_array($failure->dependent, $dependents, true)) {
                $dependents[] = $failure->dependent;
            }
        }

        if ($dependents === []) {
            return;
        }

        $names = implode(', ', array_map(static fn (string $d): string => __("alum.dependents.{$d}"), $dependents));
        $key = 'alum.conflict.has_dependents';

        throw ApiException::conflict($key, ['dependents' => $names], [
            'dependents' => [['code' => $key, 'message' => __($key, ['dependents' => $names]), 'params' => ['dependents' => $dependents]]],
        ]);
    }
}
