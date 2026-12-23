<?php

namespace App\Modules\Core\Infrastructure;

use App\Modules\Core\Domain\InvalidNotificationTypeException;
use App\Modules\Core\Domain\ModuleCatalog;
use App\Modules\Core\Domain\NotificationTypeCatalog;
use App\Modules\Core\Domain\NotificationTypeDescriptor;
use App\Modules\Core\Domain\UnknownNotificationTypeException;

/**
 * REQ-CORE-007: catálogo de tipos de aviso sobre `ModuleCatalog`, con la misma
 * memoización por proceso (`DeclaredModuleCatalog`). No mira si el módulo está
 * contratado: el tipo existe porque lo declara el código.
 */
final class DeclaredNotificationTypeCatalog implements NotificationTypeCatalog
{
    /** @var array<string, NotificationTypeDescriptor>|null */
    private ?array $types = null;

    public function __construct(private readonly ModuleCatalog $modules) {}

    public function all(): array
    {
        return array_values($this->resolve());
    }

    public function find(string $code): ?NotificationTypeDescriptor
    {
        return $this->resolve()[$code] ?? null;
    }

    public function get(string $code): NotificationTypeDescriptor
    {
        return $this->find($code) ?? throw new UnknownNotificationTypeException($code);
    }

    /**
     * @return array<string, NotificationTypeDescriptor>
     */
    private function resolve(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        $types = [];

        foreach ($this->modules->all() as $module) {
            foreach ($module->notificationTypes as $type) {
                if (isset($types[$type->code])) {
                    throw new InvalidNotificationTypeException("Tipo de aviso «{$type->code}» declarado dos veces.");
                }

                $types[$type->code] = $type;
            }
        }

        return $this->types = $types;
    }
}
