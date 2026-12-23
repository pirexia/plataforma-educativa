<?php

namespace App\Modules\Inf\Application;

use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Inf\Domain\AuthorizationState;
use App\Modules\Inf\Domain\Models\InfantCycleAuthorization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/api.md §1.7, funcional.md `RN-INF-10`, `-11` (1.18-a2, `REQ-INF-001`): autorización administrativa. Sin curso
 * académico. Ninguna otra operación consulta su estado para bloquear.
 */
final class InfantCycleAuthorizationService
{
    public function __construct(private readonly TenantSettingsReader $settings) {}

    /** Estado hoy, en la zona del centro. */
    public function state(InfantCycleAuthorization $authorization): AuthorizationState
    {
        return AuthorizationState::on(
            $authorization->valid_from->toDateString(),
            $authorization->valid_until?->toDateString(),
            CarbonImmutable::now($this->settings->timezone())->startOfDay(),
            (int) config('inf.authorization_expiry_warning_days'),
        );
    }

    /**
     * Estado del centro hoy (§13.2.2, punto 8; `OPEN-INF-35`): la mejor de las autorizaciones ya iniciadas (`vigente`,
     * `proxima_a_caducar`, `caducada`); si todas empiezan más adelante, `no_iniciada`; sin ninguna, `null`.
     */
    public function aggregateState(): ?AuthorizationState
    {
        $states = InfantCycleAuthorization::query()->get()->map(fn (InfantCycleAuthorization $row): AuthorizationState => $this->state($row))->all();

        foreach ([AuthorizationState::Valid, AuthorizationState::ExpiringSoon, AuthorizationState::Expired, AuthorizationState::NotStarted] as $state) {
            if (in_array($state, $states, true)) {
                return $state;
            }
        }

        return null;
    }

    /**
     * Sin paginar (pocas filas). El estado se filtra tras leer porque se calcula.
     *
     * @return list<InfantCycleAuthorization>
     */
    public function all(?AuthorizationState $state): array
    {
        $rows = InfantCycleAuthorization::query()->orderByDesc('valid_from')->orderByDesc('id')->get()->all();

        if ($state === null) {
            return array_values($rows);
        }

        return array_values(array_filter($rows, fn (InfantCycleAuthorization $row): bool => $this->state($row) === $state));
    }

    public function find(string $publicId): InfantCycleAuthorization
    {
        return InfantCycleAuthorization::query()->where('public_id', $publicId)->firstOrFail();
    }

    /**
     * @param  array{reference: string, issuing_body: string, valid_from: string, valid_until: ?string, notes: ?string}  $input
     */
    public function create(array $input): InfantCycleAuthorization
    {
        $this->assertRange($input['valid_from'], $input['valid_until']);

        return DB::transaction(static fn (): InfantCycleAuthorization => InfantCycleAuthorization::create($input));
    }

    /**
     * @param  array<string, string|null>  $changes
     */
    public function update(string $publicId, array $changes): InfantCycleAuthorization
    {
        return DB::transaction(function () use ($publicId, $changes): InfantCycleAuthorization {
            $row = InfantCycleAuthorization::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();

            // El rango se comprueba con el resultado de mezclar lo enviado y lo guardado.
            $this->assertRange(
                $changes['valid_from'] ?? $row->valid_from->toDateString(),
                array_key_exists('valid_until', $changes) ? $changes['valid_until'] : $row->valid_until?->toDateString(),
            );
            $row->fill($changes)->save();

            return $row;
        });
    }

    public function delete(string $publicId): void
    {
        DB::transaction(static function () use ($publicId): void {
            InfantCycleAuthorization::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail()->delete();
        });
    }

    private function assertRange(string $from, ?string $until): void
    {
        if ($until !== null && $until < $from) {
            throw InfErrors::invalid('valid_until', 'inf.validation.validity_range_invalid');
        }
    }
}
