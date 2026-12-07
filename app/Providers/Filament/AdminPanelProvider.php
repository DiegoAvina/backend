<?php

namespace App\Providers\Filament;

use App\Enums\SettingKey;
use App\Filament\Widgets\WelcomeWidget;
use App\Services\Settings\SiteSettings;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Css;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentAsset;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // Versión de la hoja propia para invalidar la caché del navegador al cambiarla.
        FilamentAsset::appVersion((string) filemtime(resource_path('css/filament/admin/panel.css')));

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(isSimple: false)
            // Nombre capturado en Configuración del sitio; si aún no existe, APP_NAME.
            ->brandName(fn (): string => app(SiteSettings::class)->get(SettingKey::BrandName) ?? (string) config('app.name'))
            ->colors([
                'primary' => Color::hex('#176B9B'),
                'info' => Color::hex('#36A9E1'),
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
                'gray' => Color::Slate,
            ])
            ->font('Inter')
            ->spa()
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('17rem')
            ->maxContentWidth(Width::Full)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchFieldKeyBindingSuffix()
            ->unsavedChangesAlerts()
            ->assets([
                Css::make('admin-panel', resource_path('css/filament/admin/panel.css')),
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => '<link rel="preconnect" href="https://fonts.bunny.net"><link rel="stylesheet" href="https://fonts.bunny.net/css?family=manrope:600,700,800&display=swap">')
            // Sidebar de cristal a toda altura: sin barra superior; el menú de usuario
            // se sustituye por la tarjeta de perfil y el pie propios.
            ->topbar(false)
            ->userMenu(false)
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): View => view('filament.sidebar.profile'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_END, fn (): View => view('filament.sidebar.notice'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): View => view('filament.sidebar.footer'))
            ->navigationGroups([
                NavigationGroup::make('Comercial'),
                NavigationGroup::make('Contenido'),
                NavigationGroup::make('Administración'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                WelcomeWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
