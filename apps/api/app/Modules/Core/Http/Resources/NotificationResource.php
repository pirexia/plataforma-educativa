<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\Application\NotificationTextComposer;
use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\NotificationTypeCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\App;

/**
 * `REQ-COM` `api.md §1.1`. Título y cuerpo se componen al leer, en el idioma de
 * la petición (`resolve-locale`): se guarda la clave, nunca el texto
 * (`RN-COM-07`, `CA-COM-006`).
 *
 * @mixin Notification
 */
class NotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $type = app(NotificationTypeCatalog::class)->get($this->type_code);
        $composer = app(NotificationTextComposer::class);
        $locale = App::getLocale();

        return [
            'public_id' => $this->public_id,
            'type' => $this->type_code,
            'category' => $this->category,
            'title' => $composer->title($type, $this->params, $locale),
            'body' => $composer->body($type, $this->params, $locale),
            'link' => $this->link,
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}
