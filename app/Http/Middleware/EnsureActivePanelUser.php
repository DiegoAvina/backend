<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La app móvil solo es para quien puede entrar al panel: un usuario desactivado
 * o sin rol pierde el acceso aunque conserve un token emitido antes.
 */
class EnsureActivePanelUser
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            throw new AuthorizationException;
        }

        return $next($request);
    }
}
