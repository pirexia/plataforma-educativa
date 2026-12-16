<?php

namespace App\Modules\Asistencia\Application;

use App\Modules\Asistencia\Domain\Models\AttendanceSetting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-ACAD/asistencia.md §5.3, §6.1 endpoints 11 y 12 (1.13-b T2, `RN-ACAD-190`, `-193`, `CA-ACAD-187`): ajustes de asistencia del
 * centro. Una fila por centro, sin curso académico: se crea al primer `PUT` («crear-o-leer», precedente `RN-ACAD-115`) y, sin fila,
 * el umbral es `NULL` (sin alertas). Cambiar el umbral **no** recalcula ni borra alertas (`RN-ACAD-193`).
 *
 * Dos `PUT` simultáneos sobre un centro sin fila no pueden crear dos: el alta se intenta en un punto de guardado y, si el único
 * `(tenant_id) WHERE deleted_at IS NULL` la rechaza, el segundo relee la fila creada por el primero y la actualiza (una sola fila,
 * sin `500`). No usa bloqueos consultivos: los bloqueos de asistencia los toma solo `AttendanceRollService`.
 */
final class AttendanceSettingsService
{
    public const MIN_THRESHOLD = 1;

    public const MAX_THRESHOLD = 999;

    public function current(): ?AttendanceSetting
    {
        return AttendanceSetting::query()->first();
    }

    /**
     * `RN-ACAD-190`: fija el umbral (`NULL` = sin alertas; entero de 1 a 999, si no `422 threshold_invalid`). La validación es de
     * negocio y va en servidor (`INV-010`).
     */
    public function put(mixed $threshold): AttendanceSetting
    {
        if ($threshold !== null && (! is_int($threshold) || $threshold < self::MIN_THRESHOLD || $threshold > self::MAX_THRESHOLD)) {
            throw AsistenciaErrors::invalid('unjustified_absence_threshold', 'asistencia.validation.threshold_invalid', ['min' => self::MIN_THRESHOLD, 'max' => self::MAX_THRESHOLD]);
        }

        return DB::transaction(function () use ($threshold): AttendanceSetting {
            $setting = AttendanceSetting::query()->first();

            if ($setting === null) {
                try {
                    // Punto de guardado: la violación del único no aborta la transacción exterior.
                    return DB::transaction(fn (): AttendanceSetting => AttendanceSetting::create(['unjustified_absence_threshold' => $threshold])->refresh());
                } catch (UniqueConstraintViolationException) {
                    $setting = AttendanceSetting::query()->first();

                    if ($setting === null) {
                        throw new \LogicException('Ajustes de asistencia: la fila existente no es visible tras el conflicto.');
                    }
                }
            }

            if ($setting->unjustified_absence_threshold !== $threshold) {
                $setting->unjustified_absence_threshold = $threshold;
                $setting->save();
            }

            return $setting->refresh();
        });
    }

    /**
     * @return array{unjustified_absence_threshold: ?int, updated_at: ?string}
     */
    public function present(?AttendanceSetting $setting): array
    {
        return [
            'unjustified_absence_threshold' => $setting?->unjustified_absence_threshold,
            'updated_at' => $setting?->updated_at?->toIso8601String(),
        ];
    }
}
