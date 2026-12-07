<?php

namespace App\Http\Resources\V1\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Usuario autenticado en la app móvil, con los permisos que la app usa para
 * mostrar u ocultar secciones (la API los vuelve a validar en cada petición).
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
{
    /** Permisos que la app necesita conocer. */
    public const EXPOSED_PERMISSIONS = [
        'dashboard.commercial',
        'dashboard.content',
        'leads.view',
        'leads.update',
        'notes.create',
        'settings.manage',
        'users.manage',
        'roles.manage',
        'audit.view',
        'quote_requests.view',
        'demo_requests.view',
        'diagnostic_requests.view',
        'contact_messages.view',
        'products.view',
        'services.view',
        'solutions.view',
        'industries.view',
        'categories.view',
        'articles.view',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $role = UserRole::tryFrom((string) $this->getRoleNames()->first());

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $role ? ['value' => $role->value, 'label' => $role->label()] : null,
            'permissions' => array_values(array_filter(
                self::EXPOSED_PERMISSIONS,
                fn (string $permission): bool => $this->resource->can($permission),
            )),
        ];
    }
}
