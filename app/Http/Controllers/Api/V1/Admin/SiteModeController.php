<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\UpdateSiteModeRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Settings\SiteSettings;
use Illuminate\Http\JsonResponse;

/**
 * Cambia el modo del sitio público (en línea, mantenimiento...) desde la app.
 * Audita y revalida el frontend igual que la página de configuración.
 */
class SiteModeController extends Controller
{
    public function update(UpdateSiteModeRequest $request, SiteSettings $settings): JsonResponse
    {
        $settings->update(['site_mode' => (string) $request->validated('site_mode')]);

        return ApiResponse::success(DashboardController::siteMode($settings->siteMode()), 'Modo del sitio actualizado.');
    }
}
