<?php

namespace App\Modules\Calif\Application;

use App\Modules\Calif\Domain\Models\ReportCardSettings;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Support\Api\ValidationErrorBag;
use App\Support\I18n\TranslationsValidator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/api.md §4, datos.md §1.8 (1.17-a, `REQ-CALIF-002`): ajustes del boletín del centro en curso. El pie es texto
 * plano traducible (`RN-CALIF-54`, `ADR-062 §5.2`): se guarda tal cual y se escapa al maquetar. La fila nace con el
 * primer `PATCH` que trae algún ajuste; sin ella no hay pie ni se exige validación (`1.17-b1`).
 */
final class ReportCardSettingsService
{
    /** datos.md §1.8: máximo por idioma. */
    public const MAX_FOOTER_LENGTH = 500;

    public function __construct(
        private readonly TranslationsValidator $translations,
        private readonly TenantContext $tenant,
        private readonly TenantSettingsReader $tenantSettings,
    ) {}

    public function find(): ?ReportCardSettings
    {
        return ReportCardSettings::query()->first();
    }

    /**
     * El pie guardado, sin los idiomas vacíos.
     *
     * @return array<string, string>
     */
    public static function footerOf(?ReportCardSettings $settings): array
    {
        return array_filter($settings->footer_translations ?? [], static fn (string $text): bool => $text !== '');
    }

    /**
     * @param  array{footer_translations?: mixed, tutor_validation_required?: mixed}  $input  sin ninguna clave no se escribe nada
     */
    public function update(array $input): ?ReportCardSettings
    {
        if ($input === []) {
            return $this->find();
        }

        return DB::transaction(function () use ($input): ReportCardSettings {
            // Serializa los `PATCH` del centro: la fusión parte de lo confirmado y el primero no choca con otro alta.
            DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', ['calif.report_card_settings', $this->tenant->tenantId()]);

            $settings = $this->find();
            $errors = new ValidationErrorBag;
            $changes = [];

            if (array_key_exists('footer_translations', $input)) {
                $changes['footer_translations'] = $this->translations->validateForPatch(
                    $input['footer_translations'],
                    self::footerOf($settings),
                    'footer_translations',
                    $errors,
                    self::MAX_FOOTER_LENGTH,
                );
            }

            if (array_key_exists('tutor_validation_required', $input)) {
                if (is_bool($input['tutor_validation_required'])) {
                    $changes['tutor_validation_required'] = $input['tutor_validation_required'];
                } else {
                    $errors->add('tutor_validation_required', 'calif.validation.boolean_required', 'calif.validation.boolean_required');
                }
            }

            $errors->throwIfAny();

            if ($settings === null) {
                // La columna es `NOT NULL` y no admite `{}` (ADR-062 §5.8, AR-16): sin pie enviado se guarda el idioma del
                // centro vacío, que se lee como «sin pie» (`footerOf()`).
                return ReportCardSettings::create($changes + ['footer_translations' => [$this->tenantSettings->defaultLocale() => '']]);
            }

            // Comparación sin orden de claves: `jsonb` no conserva el de escritura.
            foreach ($changes as $attribute => $value) {
                if ($settings->getAttribute($attribute) != $value) {
                    $settings->setAttribute($attribute, $value);
                }
            }

            if ($settings->isDirty()) {
                $settings->save();
            }

            return $settings;
        });
    }
}
