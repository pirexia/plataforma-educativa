<?php

namespace App\Modules\Inf\Application;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * REQ-INF/api.md §2 (1.18-b, `REQ-INF-003`), `ADR-038 §4.4`: cursor opaco y cifrado del histórico, ordenado por
 * `(log_date DESC, id DESC)`. Lleva esa tupla, la huella de los filtros y el `tenant_id` del emisor: un cursor que no
 * descifra, con otros filtros o de otro centro es `422`. Réplica mínima de la de `prl` (`INV-007`).
 */
final class DailyLogCursor
{
    private const VERSION = 1;

    public function encode(string $date, int $id, string $fingerprint, int $tenantId): string
    {
        return Crypt::encryptString((string) json_encode(['v' => self::VERSION, 'k' => [$date, $id], 'f' => $fingerprint, 't' => $tenantId]));
    }

    /** @return array{0: string, 1: int} */
    public function decode(string $encoded, string $fingerprint, int $tenantId): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($encoded), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw $this->invalid();
        }

        if (! is_array($payload) || ($payload['f'] ?? null) !== $fingerprint || ($payload['t'] ?? null) !== $tenantId
            || ! is_string($payload['k'][0] ?? null) || ! is_int($payload['k'][1] ?? null)) {
            throw $this->invalid();
        }

        return [$payload['k'][0], $payload['k'][1]];
    }

    /** @param  array<string, mixed>  $filters */
    public function fingerprint(array $filters): string
    {
        ksort($filters);

        return hash('sha256', (string) json_encode($filters));
    }

    private function invalid(): \Throwable
    {
        return InfErrors::invalid('cursor', 'inf.validation.cursor_invalid');
    }
}
