<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\IssueTokenRequest;
use App\Http\Resources\V1\Admin\AdminUserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Tokens de la app móvil del panel (Sanctum). Mismas reglas que el panel web:
 * solo usuarios activos con rol.
 */
class AuthController extends Controller
{
    /** Vigencia de un token emitido para un dispositivo. */
    public const TOKEN_TTL_DAYS = 30;

    public function store(IssueTokenRequest $request): JsonResponse
    {
        $user = User::query()->where('email', mb_strtolower((string) $request->validated('email')))->first();

        $isValid = $user !== null
            && Hash::check((string) $request->validated('password'), $user->password)
            && $user->canAccessPanel(Filament::getPanel('admin'));

        if (! $isValid) {
            // Mismo mensaje para correo inexistente, contraseña errónea o cuenta inactiva.
            throw ValidationException::withMessages(['email' => 'Las credenciales no son válidas.']);
        }

        $token = $user->createToken((string) $request->validated('device_name'), ['*'], now()->addDays(self::TOKEN_TTL_DAYS));
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return ApiResponse::success([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => (new AdminUserResource($user))->resolve($request),
        ], 'Sesión iniciada.', 201);
    }

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(new AdminUserResource($request->user()));
    }

    public function destroy(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return ApiResponse::success(null, 'Sesión cerrada.');
    }
}
