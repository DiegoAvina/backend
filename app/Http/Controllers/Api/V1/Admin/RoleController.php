<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles y permisos desde la app (con `roles.manage`). El superadministrador no
 * se edita. Cada cambio queda en auditoría, igual que en el panel.
 */
class RoleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        // Conteo directo en la tabla pivote: la relación `users` de Spatie depende
        // del guard de la petición (sanctum) y aquí los usuarios son del guard web.
        $usersPerRole = DB::table(config('permission.table_names.model_has_roles'))
            ->selectRaw('role_id, count(*) as total')
            ->groupBy('role_id')
            ->pluck('total', 'role_id');

        $roles = Role::query()->withCount('permissions')->orderBy('id')->get()
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => UserRole::tryFrom($role->name)?->label() ?? $role->name,
                'permissions_count' => $role->permissions_count,
                'users_count' => (int) ($usersPerRole[$role->id] ?? 0),
                'can_update' => $request->user()->can('update', $role),
            ]);

        return ApiResponse::success($roles->all());
    }

    public function show(Request $request, Role $role): JsonResponse
    {
        Gate::authorize('view', $role);

        return ApiResponse::success($this->detail($request, $role));
    }

    public function update(Request $request, Role $role, AuditLogger $audit): JsonResponse
    {
        Gate::authorize('update', $role);

        $validated = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')],
        ]);

        $before = $role->permissions()->pluck('name')->sort()->values()->all();
        $role->syncPermissions($validated['permissions']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $after = $role->permissions()->pluck('name')->sort()->values()->all();

        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));

        if ($added !== [] || $removed !== []) {
            $audit->log(
                'permissions_updated',
                $role,
                'Permisos del rol '.(UserRole::tryFrom($role->name)?->label() ?? $role->name),
                ['removed' => $removed],
                ['added' => $added],
            );
        }

        return ApiResponse::success($this->detail($request, $role->refresh()), 'Permisos actualizados.');
    }

    /**
     * Permisos agrupados por módulo, marcando los que tiene el rol.
     *
     * @return array<string, mixed>
     */
    private function detail(Request $request, Role $role): array
    {
        $granted = $role->permissions()->pluck('name')->all();

        $groups = Permission::query()->orderBy('name')->pluck('name')
            ->groupBy(fn (string $name): string => explode('.', $name, 2)[0])
            ->map(fn ($names, string $module): array => [
                'module' => $module,
                'label' => explode(': ', UserRole::permissionLabel($names->first()), 2)[0],
                'permissions' => $names->map(fn (string $name): array => [
                    'name' => $name,
                    // "Productos: consultar" → "consultar" (el módulo ya es el título del grupo).
                    'label' => ucfirst(explode(': ', UserRole::permissionLabel($name), 2)[1] ?? $name),
                    'granted' => in_array($name, $granted, true),
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return [
            'id' => $role->id,
            'name' => $role->name,
            'label' => UserRole::tryFrom($role->name)?->label() ?? $role->name,
            'can_update' => $request->user()->can('update', $role),
            'groups' => $groups,
        ];
    }
}
