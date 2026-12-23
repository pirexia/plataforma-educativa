<?php

namespace Tests\Support\Seed;

use App\Modules\Auth\Domain\PasswordPolicy;
use Illuminate\Support\Env;
use Illuminate\Support\Str;

/**
 * REQ-SEED `RN-SEED-30` a `-32`: contraseña común de las cuentas sintéticas de una invocación. Sale de
 * `DEMO_SEED_PASSWORD`; en `local`/`testing`, sin ella, se genera una aleatoria. Nunca tiene valor por defecto ni se
 * guarda: a los lotes solo viaja su hash.
 */
final readonly class SeedPassword
{
    private const VARIABLE = 'DEMO_SEED_PASSWORD';

    private function __construct(
        #[\SensitiveParameter]
        public string $plain,
        public bool $generated,
    ) {}

    /** @throws SeedRejected antes de escribir nada */
    public static function resolve(): self
    {
        $value = (string) Env::get(self::VARIABLE);
        $policy = app(PasswordPolicy::class);

        if ($value === '') {
            if (! app()->environment('local', 'testing')) {
                throw new SeedRejected(__('seed.error.password_missing', ['variable' => self::VARIABLE]));
            }

            // Prefijo fijo que garantiza las cuatro clases de carácter de la política.
            return new self('Dm-7'.Str::random(max(20, $policy->minLength())), true);
        }

        $violations = $policy->violations($value);

        if ($violations !== []) {
            throw new SeedRejected(__('seed.error.password_policy', [
                'variable' => self::VARIABLE,
                'rules' => implode(' ', array_map(
                    fn (string $code): string => __("auth.validation.password.{$code}", ['min' => $policy->minLength()]),
                    $violations,
                )),
            ]));
        }

        return new self($value, false);
    }
}
