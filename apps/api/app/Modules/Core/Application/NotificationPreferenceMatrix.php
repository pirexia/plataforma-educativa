<?php

namespace App\Modules\Core\Application;

use App\Modules\Core\Domain\Models\NotificationPreference;
use App\Modules\Core\Domain\Models\NotificationTenantDefault;
use App\Modules\Core\Domain\NotificationCategory;
use App\Modules\Core\Domain\NotificationChannel;
use App\Support\Api\ValidationErrorBag;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * REQ-CORE-007 (1.19a-2), `RN-COM-05`, `-06`, `-17`: valor efectivo de cada
 * categoría × canal, en el orden usuario → centro → producto, y reglas comunes a
 * las dos escrituras (preferencias propias y valores por defecto del centro).
 * `sms` está reservado (`ADR-079 §4.3`): no es un canal de la matriz.
 */
final class NotificationPreferenceMatrix
{
    public const CHANNELS = [NotificationChannel::Email, NotificationChannel::Push];

    /** Clave de una celda, para indexar las filas guardadas. */
    public static function key(NotificationCategory $category, NotificationChannel $channel): string
    {
        return "{$category->value}|{$channel->value}";
    }

    /**
     * @param  array<string, bool>  $user  filas del usuario por `key()`
     * @param  array<string, bool>  $centre  filas del centro por `key()`
     * @return array{enabled: bool, source: 'usuario'|'centro'|'producto'}
     */
    public static function resolve(NotificationCategory $category, NotificationChannel $channel, array $user, array $centre): array
    {
        $key = self::key($category, $channel);

        if ($category->isOptional() && array_key_exists($key, $user)) {
            return ['enabled' => $user[$key], 'source' => 'usuario'];
        }

        if ($category->isOptional() && array_key_exists($key, $centre)) {
            return ['enabled' => $centre[$key], 'source' => 'centro'];
        }

        return ['enabled' => $category->enabledByProduct(), 'source' => 'producto'];
    }

    /**
     * @param  Collection<int, NotificationPreference>|Collection<int, NotificationTenantDefault>  $rows
     * @return array<string, bool>
     */
    public static function index(Collection $rows): array
    {
        $values = [];

        foreach ($rows as $row) {
            $values[self::key($row->category, $row->channel)] = $row->enabled;
        }

        return $values;
    }

    /**
     * Celdas que se guardan de las pedidas. Una categoría fija admite su propio
     * valor (se ignora) y rechaza el contrario (`CA-COM-003`, `CA-COM-017`).
     *
     * @param  list<array{category: string, channel: string, enabled: bool}>  $items
     * @return array<string, array{category: NotificationCategory, channel: NotificationChannel, enabled: bool}>
     */
    public static function validate(array $items, string $field, ValidationErrorBag $errors): array
    {
        $valid = [];

        foreach ($items as $i => $item) {
            $category = NotificationCategory::from($item['category']);
            $channel = NotificationChannel::tryFrom($item['channel']);
            $enabled = (bool) $item['enabled'];

            if ($channel === null || ! in_array($channel, self::CHANNELS, true)) {
                $errors->add("{$field}.{$i}.channel", 'core.notification.channel_unknown', 'core.notification.channel_unknown');

                continue;
            }

            if (! $category->isOptional()) {
                if ($enabled !== $category->enabledByProduct()) {
                    $errors->add("{$field}.{$i}.category", 'core.notification.category_not_optional', 'core.notification.category_not_optional');
                }

                continue;
            }

            $valid[self::key($category, $channel)] = ['category' => $category, 'channel' => $channel, 'enabled' => $enabled];
        }

        return $valid;
    }

    /**
     * `ADR-038 §9.3`: el conjunto enviado sustituye al guardado; lo que no viene
     * vuelve a heredar. Fila a fila por el modelo, para que quede auditado
     * (`INV-003`, `CA-COM-014`); sin cambio efectivo no hay registro.
     *
     * @param  Collection<int, NotificationPreference>|Collection<int, NotificationTenantDefault>  $stored
     * @param  array<string, array{category: NotificationCategory, channel: NotificationChannel, enabled: bool}>  $wanted
     * @param  callable(array{category: NotificationCategory, channel: NotificationChannel, enabled: bool}): Model  $create
     */
    public static function replace(Collection $stored, array $wanted, callable $create): void
    {
        foreach ($stored as $row) {
            $key = self::key($row->category, $row->channel);

            if (! isset($wanted[$key])) {
                $row->delete();

                continue;
            }

            $row->fill(['enabled' => $wanted[$key]['enabled']])->save();
            unset($wanted[$key]);
        }

        foreach ($wanted as $item) {
            $create($item);
        }
    }
}
