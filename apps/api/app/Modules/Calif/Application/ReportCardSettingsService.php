<?php

namespace App\Modules\Calif\Application;

use App\Modules\Calif\Domain\Models\ReportCardSettings;
use App\Support\Api\ValidationErrorBag;
use App\Support\I18n\TranslationsValidator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/api.md §4, datos.md §1.8 (1.17-a, `REQ-CALIF-002`): ajustes del boletín del centro en curso. El pie es texto
 * plano traducible (`RN-CALIF-54`, `ADR-062 §5.2`): se guarda tal cual y se escapa al maquetar. La fila nace con el
 * primer `PATCH` que trae pie; sin ella no hay pie.
 */
final class ReportCardSettingsService
{
    /** datos.md §1.8: máximo por idioma. */
    public const MAX_FOOTER_LENGTH = 500;

    public function __construct(
        private readonly TranslationsValidator $translations,
        private readonly TenantContext $tenant,
    ) {}

    public function find(): ?ReportCardSettings
    {
        return ReportCardSettings::query()->first();
    }

    /**
     * @param  array{footer_translations?: mixed}  $input  sin la clave no se escribe nada
     */
    public function update(array $input): ?ReportCardSettings
    {
        if (! array_key_exists('footer_translations', $input)) {
            return $this->find();
        }

        return DB::transaction(function () use ($input): ReportCardSettings {
            // Serializa los `PATCH` del centro: la fusión parte de lo confirmado y el primero no choca con otro alta.
            DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', ['calif.report_card_settings', $this->tenant->tenantId()]);

            $settings = $this->find();
            $errors = new ValidationErrorBag;
            $footer = $this->translations->validateForPatch(
                $input['footer_translations'],
                $settings->footer_translations ?? [],
                'footer_translations',
                $errors,
                self::MAX_FOOTER_LENGTH,
            );
            $errors->throwIfAny();

            if ($settings === null) {
                return ReportCardSettings::create(['footer_translations' => $footer]);
            }

            // Comparación sin orden de claves: `jsonb` no conserva el de escritura.
            if ($settings->footer_translations != $footer) {
                $settings->footer_translations = $footer;
                $settings->save();
            }

            return $settings;
        });
    }
}
