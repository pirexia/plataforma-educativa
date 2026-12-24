<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-53`, `OPEN-CALIF-32` A (ampliación aditiva, 1.17-a): nombre y logotipo del centro en
 * curso para los documentos que genera otro módulo, sin que lea `tenant_settings` (`INV-007`). Solo lectura.
 */
interface CentreIdentityReader
{
    /** La razón social (`tenant_settings.legal_name`) y, si está vacía, el nombre del centro. */
    public function name(): string;

    /** El logotipo del centro; `null` si no tiene o si el objeto ya no está en el almacén. */
    public function logo(): ?CentreLogo;
}
