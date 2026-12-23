<?php

namespace App\Modules\Core\Domain;

use DateTimeInterface;

/**
 * REQ-CORE-007, `ADR-079 §4.1`, `REQ-COM` `api.md §1.1`: único punto por el que
 * un módulo emite avisos, en proceso y desde su propio *listener*. Exige centro
 * en curso (`INV-001`).
 */
interface Notifier
{
    /**
     * Emite un aviso a una audiencia **ya resuelta** por el módulo dueño del
     * dato (`RN-COM-04`). Los envíos se encolan tras confirmar la transacción.
     *
     * @param  list<int>  $recipientUserIds  ids de usuario del centro
     * @param  array<string, string|int>  $params  exactamente los que declara el tipo
     * @param  string|null  $link  ruta interna de la SPA
     * @param  string|null  $originKey  correlación con el objeto de origen (`RN-COM-19`)
     * @param  string|null  $idempotencyKey  repetida, devuelve el aviso ya creado (`RN-COM-11`)
     * @param  bool  $simulate  recorre el camino sin llamar al proveedor (`ADR-079 §4.10.7`)
     *
     * @throws UnknownNotificationTypeException tipo no declarado (`RN-COM-01`); no se crea nada
     * @throws InvalidNotificationException parámetros, enlace o clave no válidos; no se crea nada
     * @throws NotificationLimitExceededException envío masivo por encima de un tope del centro
     *                                            (`RN-COM-13`); no se crea ni se encola nada. Una audiencia masiva se
     *                                            pasa entera en una sola llamada
     */
    public function notify(
        string $typeCode,
        array $recipientUserIds,
        array $params = [],
        ?string $link = null,
        ?string $originKey = null,
        ?string $idempotencyKey = null,
        ?DateTimeInterface $expiresAt = null,
        bool $simulate = false,
    ): NotificationBatchResult;

    /**
     * `RN-COM-19`: estado de las entregas de los avisos que emitió `$moduleCode`
     * (los de sus tipos) con ese `origin_key`. Nunca la dirección, ni entregas
     * de otro módulo o centro.
     *
     * @return list<NotificationDeliveryState>
     */
    public function deliveryStatesByOrigin(string $moduleCode, string $originKey): array;

    /**
     * Como `deliveryStatesByOrigin()`, por `public_id` de aviso.
     *
     * @param  list<string>  $notificationPublicIds
     * @return list<NotificationDeliveryState>
     */
    public function deliveryStatesFor(string $moduleCode, array $notificationPublicIds): array;
}
