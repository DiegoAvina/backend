<?php

use App\Http\Controllers\Api\V1\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Api\V1\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Api\V1\Admin\CommercialController as AdminCommercialController;
use App\Http\Controllers\Api\V1\Admin\ContentController as AdminContentController;
use App\Http\Controllers\Api\V1\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\LeadController as AdminLeadController;
use App\Http\Controllers\Api\V1\Admin\RoleController as AdminRoleController;
use App\Http\Controllers\Api\V1\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Api\V1\Admin\SiteModeController as AdminSiteModeController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\ArticleController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ContactMessageController;
use App\Http\Controllers\Api\V1\DemoRequestController;
use App\Http\Controllers\Api\V1\DiagnosticRequestController;
use App\Http\Controllers\Api\V1\IndustryController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\QuoteRequestController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\SolutionController;
use App\Services\Admin\CommercialRegistry;
use App\Services\Admin\ContentRegistry;
use Illuminate\Support\Facades\Route;

/*
| API v1. Documentación: docs/06-api-reference.md
|
| - Lectura pública: sin autenticación, solo contenido publicado.
| - Escritura: solo el servidor de Next.js, con llave de servicio.
| - Admin (`/v1/admin`): app móvil del panel, con token Sanctum de un usuario
|   activo con rol; cada acción pasa por las mismas policies del panel web.
*/

Route::pattern('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware('throttle:content-api')->group(function (): void {
        Route::get('settings/public', [SettingController::class, 'public'])->name('settings.public');

        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');

        Route::get('products', [ProductController::class, 'index'])->name('products.index');
        Route::get('products/{slug}', [ProductController::class, 'show'])->name('products.show');

        Route::get('services', [ServiceController::class, 'index'])->name('services.index');
        Route::get('services/{slug}', [ServiceController::class, 'show'])->name('services.show');

        Route::get('solutions', [SolutionController::class, 'index'])->name('solutions.index');
        Route::get('solutions/{slug}', [SolutionController::class, 'show'])->name('solutions.show');

        Route::get('industries', [IndustryController::class, 'index'])->name('industries.index');
        Route::get('industries/{slug}', [IndustryController::class, 'show'])->name('industries.show');

        Route::get('articles', [ArticleController::class, 'index'])->name('articles.index');
        Route::get('articles/{slug}', [ArticleController::class, 'show'])->name('articles.show');
    });

    Route::middleware(['service.key', 'throttle:lead-submissions'])->group(function (): void {
        Route::post('leads', [LeadController::class, 'store'])->name('leads.store');
        Route::post('contact-messages', [ContactMessageController::class, 'store'])->name('contact-messages.store');
        Route::post('quote-requests', [QuoteRequestController::class, 'store'])->name('quote-requests.store');
        Route::post('demo-requests', [DemoRequestController::class, 'store'])->name('demo-requests.store');
        Route::post('diagnostic-requests', [DiagnosticRequestController::class, 'store'])->name('diagnostic-requests.store');
    });

    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::post('auth/token', [AdminAuthController::class, 'store'])
            ->middleware('throttle:admin-login')
            ->name('auth.token.store');

        Route::middleware(['auth:sanctum', 'panel.user', 'throttle:admin-api'])->group(function (): void {
            Route::get('me', [AdminAuthController::class, 'show'])->name('me');
            Route::delete('auth/token', [AdminAuthController::class, 'destroy'])->name('auth.token.destroy');

            Route::get('dashboard', AdminDashboardController::class)->name('dashboard');

            Route::get('leads', [AdminLeadController::class, 'index'])->name('leads.index');
            Route::get('leads/{lead}', [AdminLeadController::class, 'show'])->whereNumber('lead')->name('leads.show');
            Route::patch('leads/{lead}/status', [AdminLeadController::class, 'updateStatus'])->whereNumber('lead')->name('leads.status');
            Route::post('leads/{lead}/notes', [AdminLeadController::class, 'storeNote'])->whereNumber('lead')->name('leads.notes.store');

            Route::patch('site-mode', [AdminSiteModeController::class, 'update'])->name('site-mode.update');

            // Solicitudes comerciales (y responsable de prospectos).
            Route::get('commercial', [AdminCommercialController::class, 'summary'])->name('commercial.summary');
            Route::get('commercial/assignees', [AdminCommercialController::class, 'assignees'])->name('commercial.assignees');
            Route::prefix('commercial/{type}')->whereIn('type', CommercialRegistry::TYPES)->name('commercial.')->group(function (): void {
                Route::get('/', [AdminCommercialController::class, 'index'])->name('index');
                Route::get('{id}', [AdminCommercialController::class, 'show'])->whereNumber('id')->name('show');
                Route::patch('{id}/status', [AdminCommercialController::class, 'updateStatus'])->whereNumber('id')->name('status');
                Route::post('{id}/notes', [AdminCommercialController::class, 'storeNote'])->whereNumber('id')->name('notes.store');
                Route::patch('{id}/assignee', [AdminCommercialController::class, 'assign'])->whereNumber('id')->name('assign');
            });

            // Contenido público.
            Route::get('content', [AdminContentController::class, 'types'])->name('content.types');
            Route::prefix('content/{type}')->whereIn('type', ContentRegistry::TYPES)->name('content.')->group(function (): void {
                Route::get('/', [AdminContentController::class, 'index'])->name('index');
                Route::get('schema', [AdminContentController::class, 'schema'])->name('schema');
                Route::post('/', [AdminContentController::class, 'store'])->name('store');
                Route::get('{id}', [AdminContentController::class, 'show'])->whereNumber('id')->name('show');
                Route::patch('{id}', [AdminContentController::class, 'update'])->whereNumber('id')->name('update');
                Route::delete('{id}', [AdminContentController::class, 'destroy'])->whereNumber('id')->name('destroy');
                Route::post('{id}/publish', [AdminContentController::class, 'publish'])->whereNumber('id')->name('publish');
                Route::post('{id}/unpublish', [AdminContentController::class, 'unpublish'])->whereNumber('id')->name('unpublish');
                Route::post('{id}/image', [AdminContentController::class, 'uploadImage'])->whereNumber('id')->name('image');
            });

            // Administración.
            Route::get('settings', [AdminSettingsController::class, 'show'])->name('settings.show');
            Route::patch('settings', [AdminSettingsController::class, 'update'])->name('settings.update');
            Route::post('settings/{key}/image', [AdminSettingsController::class, 'uploadImage'])->name('settings.image');

            Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
            Route::post('users', [AdminUserController::class, 'store'])->name('users.store');
            Route::patch('users/{user}', [AdminUserController::class, 'update'])->whereNumber('user')->name('users.update');

            Route::get('roles', [AdminRoleController::class, 'index'])->name('roles.index');
            Route::get('roles/{role}', [AdminRoleController::class, 'show'])->whereNumber('role')->name('roles.show');
            Route::patch('roles/{role}', [AdminRoleController::class, 'update'])->whereNumber('role')->name('roles.update');

            Route::get('audit-logs', [AdminAuditLogController::class, 'index'])->name('audit-logs.index');
        });
    });
});
