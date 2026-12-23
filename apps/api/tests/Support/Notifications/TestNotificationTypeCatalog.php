<?php

namespace Tests\Support\Notifications;

use App\Modules\Core\Domain\NotificationTypeCatalog;
use App\Modules\Core\Domain\NotificationTypeDescriptor;
use App\Modules\Core\Domain\UnknownNotificationTypeException;

/** El catálogo real más los tipos de prueba. */
final class TestNotificationTypeCatalog implements NotificationTypeCatalog
{
    private const TYPES = [
        [
            'code' => 'prueba.aviso', 'category' => 'servicio_educativo', 'priority' => 'normal', 'channels' => ['email'], 'link' => true,
            'params' => [['name' => 'referencia'], ['name' => 'alumno', 'student' => true]], 'subject_params' => ['referencia'],
        ],
        ['code' => 'prueba.urgente', 'category' => 'urgente', 'priority' => 'urgente', 'channels' => ['email', 'push'], 'link' => true],
        ['code' => 'prueba.masivo', 'category' => 'servicio_educativo', 'priority' => 'masiva', 'channels' => ['email'], 'link' => false],
        ['code' => 'prueba.comercial', 'category' => 'informativa_comercial', 'priority' => 'normal', 'channels' => ['email'], 'link' => false],
    ];

    public function __construct(private readonly NotificationTypeCatalog $inner) {}

    public function all(): array
    {
        return [...$this->inner->all(), ...$this->testTypes()];
    }

    public function find(string $code): ?NotificationTypeDescriptor
    {
        foreach ($this->testTypes() as $type) {
            if ($type->code === $code) {
                return $type;
            }
        }

        return $this->inner->find($code);
    }

    public function get(string $code): NotificationTypeDescriptor
    {
        return $this->find($code) ?? throw new UnknownNotificationTypeException($code);
    }

    /** @return list<NotificationTypeDescriptor> */
    private function testTypes(): array
    {
        return array_map(static fn (array $type): NotificationTypeDescriptor => NotificationTypeDescriptor::fromArray($type, 'prueba'), self::TYPES);
    }
}
