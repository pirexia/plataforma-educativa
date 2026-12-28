<?php

namespace App\Modules\Core\Application;

use App\Modules\Core\Domain\Models\TenantSetting;
use App\Support\Api\ApiException;
use App\Support\Files\ImageRejectedException;
use App\Support\Files\ImageRejection;
use App\Support\Files\ImageSanitizer;
use App\Support\Files\ImageUploadPolicy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * funcional.md §4.2, api.md §2.2, operacion.md §5. `RSEC-OWASP-012`/
 * `RN-CORE-18`: tipo real por contenido (nunca por extensión ni por
 * `Content-Type` declarado), tamaño máximo por tipo de activo, SVG
 * saneado antes de escribir. El activo anterior no se borra aquí — queda
 * huérfano y lo retira `PurgeOrphanBrandingAssets` pasadas 24h
 * (funcional.md §4.2 paso 5: si la escritura fallara, el centro no se
 * queda sin logo).
 */
final class UploadBrandingAsset
{
    /**
     * Extensión declarada (por el nombre de fichero del cliente) -> tipo
     * MIME real que debería tener. RN-CORE-18: un archivo cuyo contenido
     * no coincide con lo que su propia extensión declara se rechaza,
     * aunque el tipo real detectado esté permitido para el `kind` (p. ej.
     * un PNG servido con extensión .svg).
     *
     * @var array<string, list<string>>
     */
    private const EXTENSION_TO_MIME = [
        'svg' => ['image/svg+xml'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'ico' => ['image/x-icon', 'image/vnd.microsoft.icon'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
    ];

    /**
     * @var array<string, string>
     */
    private const MIME_TO_EXTENSION = [
        'image/svg+xml' => 'svg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
        'image/jpeg' => 'jpg',
    ];

    /** Píxeles de entrada admitidos (contra bombas de descompresión) y lado máximo de la imagen guardada. */
    // 12 MP como las fotografías: `memory_limit` (256M) está dimensionado para dos copias de eso en `gd` (#1127).
    private const MAX_INPUT_PIXELS = 12_000_000;

    private const MAX_SIDE = 4096;

    public function __construct(
        private readonly SvgSanitizer $svgSanitizer,
        private readonly ImageSanitizer $imageSanitizer,
    ) {}

    public function upload(UploadedFile $file, BrandingAssetKind $kind, TenantSetting $settings, string $tenantPublicId): string
    {
        $this->assertSize($file, $kind);

        $realMime = $this->detectRealMimeType($file);

        $this->assertAllowedType($realMime, $kind);
        $this->assertDeclaredMatchesReal($file, $realMime);

        // #491, ADR-068 §5.3: un mapa de bits se recodifica (sin EXIF, XMP, IPTC ni perfiles). SVG se sanea; ICO se guarda tal cual.
        if (in_array($realMime, ImageUploadPolicy::SUPPORTED_TYPES, true)) {
            $content = $this->reencode($file, $kind, $realMime);
        } else {
            $content = file_get_contents($file->getRealPath());

            if ($content === false) {
                throw $this->invalidFile('core.validation.file_type_mismatch');
            }

            if ($realMime === 'image/svg+xml') {
                $content = $this->svgSanitizer->sanitize($content);
            }
        }

        $extension = self::MIME_TO_EXTENSION[$realMime] ?? 'bin';
        $objectKey = sprintf(
            'tenants/%s/branding/%s/%s.%s',
            $tenantPublicId,
            $kind->value,
            (string) Str::ulid(),
            $extension,
        );

        // #592: los discos van con `throw => false`; sin mirar el resultado se guardaría la clave de un objeto inexistente.
        if (! Storage::disk(config('filesystems.default'))->put($objectKey, $content)) {
            throw ApiException::unavailable();
        }

        $settings->{$kind->settingsColumn()} = $objectKey;

        return $objectKey;
    }

    private function reencode(UploadedFile $file, BrandingAssetKind $kind, string $realMime): string
    {
        $policy = new ImageUploadPolicy([$realMime], $kind->maxSizeBytes(), self::MAX_INPUT_PIXELS, self::MAX_SIDE);

        try {
            return $this->imageSanitizer->sanitize((string) $file->getRealPath(), null, $policy)->contents;
        } catch (ImageRejectedException $e) {
            throw match ($e->reason) {
                ImageRejection::TooLarge => ApiException::payloadTooLarge(),
                ImageRejection::UnsupportedType => ApiException::unsupportedMediaType(),
                ImageRejection::TypeMismatch => $this->invalidFile('core.validation.file_type_mismatch'),
                ImageRejection::Dimensions => $this->invalidFile('core.validation.image_dimensions'),
            };
        }
    }

    private function invalidFile(string $code): ApiException
    {
        return ApiException::validation([
            'file' => [['code' => $code, 'message' => __($code), 'params' => []]],
        ]);
    }

    private function assertSize(UploadedFile $file, BrandingAssetKind $kind): void
    {
        if ($file->getSize() !== false && $file->getSize() > $kind->maxSizeBytes()) {
            throw ApiException::payloadTooLarge();
        }
    }

    private function detectRealMimeType(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $path !== false ? $finfo->file($path) : false;

        return $detected !== false ? $detected : 'application/octet-stream';
    }

    private function assertAllowedType(string $realMime, BrandingAssetKind $kind): void
    {
        if (! in_array($realMime, $kind->allowedMimeTypes(), true)) {
            throw ApiException::unsupportedMediaType();
        }
    }

    private function assertDeclaredMatchesReal(UploadedFile $file, string $realMime): void
    {
        $originalName = $file->getClientOriginalName();
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($extension === '' || ! isset(self::EXTENSION_TO_MIME[$extension])) {
            return;
        }

        if (! in_array($realMime, self::EXTENSION_TO_MIME[$extension], true)) {
            throw $this->invalidFile('core.validation.file_type_mismatch');
        }
    }
}
