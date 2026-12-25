<?php

use App\Modules\Auth\Domain\Models\MfaFactor;
use App\Modules\Auth\Domain\Models\UserIdentity;
use Illuminate\Support\Facades\File;

// ADR-101: excluir columnas del registro de auditoría es una excepción. Una declaración nueva exige su ADR.
test('ADR-101: solo MfaFactor y UserIdentity declaran columnas de último uso', function (): void {
    $declaring = collect(File::allFiles(app_path()))
        ->filter(fn ($file): bool => str_contains($file->getContents(), 'function auditUsageOnlyAttributes(')
            && ! str_contains($file->getPathname(), 'Support/Audit'))
        ->map(fn ($file): string => $file->getFilenameWithoutExtension())
        ->sort()->values()->all();

    expect($declaring)->toBe(['MfaFactor', 'UserIdentity'])
        ->and((new MfaFactor)->auditUsageOnlyAttributes())->toBe(['last_used_at', 'last_used_step'])
        ->and((new UserIdentity)->auditUsageOnlyAttributes())->toBe(['last_login_at']);
});
