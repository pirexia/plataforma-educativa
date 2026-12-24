<?php

namespace App\Modules\Core\Infrastructure;

use App\Modules\Core\Domain\CentreIdentityReader;
use App\Modules\Core\Domain\CentreLogo;
use App\Support\Files\PrivateObjectStore;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;

/**
 * `OPEN-CALIF-32`. El centro sale siempre de `TenantContext` (`INV-001`); el almacén rechaza claves de otro centro.
 */
final class EloquentCentreIdentityReader implements CentreIdentityReader
{
    /** Los formatos que admite la subida del logotipo (`BrandingAssetKind::Logo`), por extensión de la clave. */
    private const MIME_BY_EXTENSION = [
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public function __construct(
        private readonly TenantSettingsCache $settings,
        private readonly TenantContext $tenant,
        private readonly PrivateObjectStore $store,
    ) {}

    public function name(): string
    {
        $legalName = trim((string) ($this->settings->get()['legal_name'] ?? ''));

        return $legalName !== ''
            ? $legalName
            : (string) Tenant::query()->whereKey($this->tenant->tenantId())->value('name');
    }

    public function logo(): ?CentreLogo
    {
        $key = $this->settings->get()['logo_object_key'] ?? null;

        if (! is_string($key)) {
            return null;
        }

        $mimeType = self::MIME_BY_EXTENSION[pathinfo($key, PATHINFO_EXTENSION)] ?? null;

        if ($mimeType === null) {
            return null;
        }

        $contents = $this->store->get($key);

        return $contents === null ? null : new CentreLogo($contents, $mimeType);
    }
}
