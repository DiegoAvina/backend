<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Usuarios del panel desde la app. Mismas reglas que el recurso de Filament:
 * nadie se desactiva a sí mismo y solo un superadministrador asigna ese rol.
 */
class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $users = User::query()
            ->with('roles')
            ->when($validated['search'] ?? null, fn (Builder $query, string $search) => $query->where(
                fn (Builder $query) => $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"),
            ))
            ->orderBy('name')
            ->get();

        return ApiResponse::success([
            'users' => $users->map(fn (User $user): array => $this->row($request, $user))->all(),
            'roles' => collect(UserResource::assignableRoles())->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            ...$this->rules(),
            'password' => ['required', 'string', Password::min(12)->letters()->mixedCase()->numbers()],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')],
        ]);

        $user = DB::transaction(function () use ($validated, $audit): User {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => mb_strtolower($validated['email']),
                'password' => $validated['password'],
                'is_active' => $validated['is_active'] ?? true,
            ]);
            $this->syncRole($user, $validated['role'], $audit);

            return $user;
        });

        return ApiResponse::success($this->row($request, $user->load('roles')), 'Usuario creado.', 201);
    }

    public function update(Request $request, User $user, AuditLogger $audit): JsonResponse
    {
        Gate::authorize('update', $user);

        $validated = $request->validate([
            ...$this->rules(),
            'password' => ['nullable', 'string', Password::min(12)->letters()->mixedCase()->numbers()],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        DB::transaction(function () use ($request, $user, $validated, $audit): void {
            $attributes = [
                'name' => $validated['name'],
                'email' => mb_strtolower($validated['email']),
                // Nadie puede desactivarse a sí mismo (perdería el acceso).
                'is_active' => $user->is($request->user()) ? true : ($validated['is_active'] ?? $user->is_active),
            ];

            if (filled($validated['password'] ?? null)) {
                $attributes['password'] = $validated['password'];
            }

            $user->update($attributes);
            $this->syncRole($user, $validated['role'], $audit);
        });

        return ApiResponse::success($this->row($request, $user->refresh()->load('roles')), 'Usuario actualizado.');
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function syncRole(User $user, string $role, AuditLogger $audit): void
    {
        if (! array_key_exists($role, UserResource::assignableRoles())) {
            throw new AuthorizationException('No puedes asignar ese rol.');
        }

        $previous = $user->roles->first()?->name;

        if ($previous === $role) {
            return;
        }

        $user->syncRoles([$role]);

        $audit->log(
            'role_changed',
            $user,
            $user->email.': '.(UserRole::tryFrom($role)?->label() ?? $role),
            ['role' => $previous],
            ['role' => $role],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Request $request, User $user): array
    {
        $role = UserRole::tryFrom((string) $user->roles->first()?->name);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'role' => $role ? ['value' => $role->value, 'label' => $role->label()] : null,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'is_self' => $user->is($request->user()),
            'can_update' => $request->user()->can('update', $user),
        ];
    }
}
