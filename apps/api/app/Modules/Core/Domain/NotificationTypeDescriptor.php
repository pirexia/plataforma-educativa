<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `ADR-079 §4.1.2`, `REQ-COM` `RN-COM-02`: tipo de aviso que un
 * módulo declara en `DeclaresModuleRegistry::moduleDescriptor()`, clave
 * `notification_types`. Vive en código y no se persiste (`OPEN-COM-30`).
 *
 * `fromArray()` falla en cerrado:
 * - código `<módulo>.<nombre>` con el módulo que lo declara;
 * - canales externos `email` o `push` (`sms` reservado, `ADR-079 §4.3`); el
 *   aviso en la aplicación se crea siempre y no se declara (`RN-COM-03`);
 * - `RN-COM-08`: ningún parámetro de categoría especial y ningún parámetro de
 *   alumno en `subject_params` (los únicos que puede usar el asunto);
 * - `RN-COM-17`: `obligacion_contractual_legal` declara su contenido mínimo,
 *   que es el único que lleva, sin datos del alumno.
 */
final class NotificationTypeDescriptor
{
    private const NAME_PATTERN = '/^[a-z_][a-z0-9_]*$/D';

    /**
     * @param  list<NotificationChannel>  $channels
     * @param  list<NotificationParameterDescriptor>  $params
     * @param  list<string>  $subjectParams
     * @param  list<string>  $minimumContent
     */
    private function __construct(
        public readonly string $code,
        public readonly NotificationCategory $category,
        public readonly NotificationPriority $priority,
        public readonly array $channels,
        public readonly bool $hasLink,
        public readonly array $params,
        public readonly array $subjectParams,
        public readonly array $minimumContent,
    ) {}

    /**
     * @param  array{code: string, category: string, priority: string, channels: list<string>, link: bool, params?: list<array{name: string, student?: bool, special_category?: bool}>, subject_params?: list<string>, minimum_content?: list<string>}  $type
     */
    public static function fromArray(array $type, string $moduleCode): self
    {
        $code = $type['code'];

        if (preg_match('/^[a-z_]+\.[a-z_]+$/D', $code) !== 1 || ! str_starts_with($code, $moduleCode.'.')) {
            throw self::invalid($code, "el código debe ser «{$moduleCode}.<nombre>» (RN-COM-02)");
        }

        $category = NotificationCategory::tryFrom($type['category'])
            ?? throw self::invalid($code, "categoría desconocida «{$type['category']}»");
        $priority = NotificationPriority::tryFrom($type['priority'])
            ?? throw self::invalid($code, "prioridad desconocida «{$type['priority']}»");

        $channels = [];

        foreach ($type['channels'] as $value) {
            $channel = NotificationChannel::tryFrom($value);

            if ($channel === null || $channel === NotificationChannel::Sms || in_array($channel, $channels, true)) {
                throw self::invalid($code, "canal no admitido o repetido «{$value}»");
            }

            $channels[] = $channel;
        }

        $params = [];

        foreach ($type['params'] ?? [] as $param) {
            $name = $param['name'];

            if (preg_match(self::NAME_PATTERN, $name) !== 1 || isset($params[$name])) {
                throw self::invalid($code, "nombre de parámetro no válido o repetido «{$name}»");
            }

            $params[$name] = new NotificationParameterDescriptor(
                $name,
                $param['student'] ?? false,
                $param['special_category'] ?? false,
            );

            if ($params[$name]->specialCategory) {
                throw self::invalid($code, "el parámetro «{$name}» es de categoría especial (RN-COM-08)");
            }
        }

        $subjectParams = $type['subject_params'] ?? [];

        foreach ($subjectParams as $name) {
            if (! isset($params[$name])) {
                throw self::invalid($code, "el asunto usa un parámetro no declarado «{$name}»");
            }

            if ($params[$name]->student) {
                throw self::invalid($code, "el asunto usa el parámetro de alumno «{$name}» (RN-COM-08)");
            }
        }

        $minimumContent = $type['minimum_content'] ?? [];

        if ($category === NotificationCategory::ObligacionContractualLegal) {
            $names = array_keys($params);

            if ($minimumContent === [] || array_diff($names, $minimumContent) !== [] || array_diff($minimumContent, $names) !== []) {
                throw self::invalid($code, 'debe declarar en minimum_content su contenido mínimo, igual a sus parámetros (RN-COM-17)');
            }

            foreach ($params as $param) {
                if ($param->student) {
                    throw self::invalid($code, "no puede llevar datos del alumno («{$param->name}», RN-COM-17)");
                }
            }
        }

        return new self($code, $category, $priority, $channels, $type['link'], array_values($params), $subjectParams, $minimumContent);
    }

    private static function invalid(string $code, string $reason): InvalidNotificationTypeException
    {
        return new InvalidNotificationTypeException("Tipo de aviso «{$code}»: {$reason}.");
    }
}
