<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Products\ProductResource;
use App\Services\Dashboard\DashboardMetrics;
use App\Services\Settings\SiteSettings;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Encabezado del dashboard: saludo, pendientes, estado del sitio y accesos rápidos
 * filtrados por los permisos de quien entra.
 */
class WelcomeWidget extends Widget
{
    protected static ?int $sort = -10;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.welcome-widget';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = Auth::user();
        $now = CarbonImmutable::now(ManageSettings::ADMIN_TIMEZONE)->locale('es');

        return [
            'greeting' => self::greetingFor($now->hour),
            'firstName' => Str::of((string) $user?->name)->before(' ')->toString(),
            'today' => Str::ucfirst($now->isoFormat('dddd D [de] MMMM [de] YYYY')),
            'pendingLeads' => $user?->can('dashboard.commercial')
                ? app(DashboardMetrics::class)->commercialKpis()['new_leads']
                : null,
            'pendingLeadsUrl' => LeadResource::canViewAny() ? LeadResource::getUrl('index') : null,
            'siteMode' => app(SiteSettings::class)->siteMode(),
            'settingsUrl' => ManageSettings::canAccess() ? ManageSettings::getUrl() : null,
            'shortcuts' => $this->shortcuts(),
        ];
    }

    public static function greetingFor(int $hour): string
    {
        return match (true) {
            $hour >= 5 && $hour < 12 => 'Buenos días',
            $hour >= 12 && $hour < 19 => 'Buenas tardes',
            default => 'Buenas noches',
        };
    }

    /**
     * @return list<array{label: string, icon: Heroicon, url: string}>
     */
    private function shortcuts(): array
    {
        $shortcuts = [
            [LeadResource::canViewAny(), 'Prospectos', Heroicon::OutlinedUserGroup, fn (): string => LeadResource::getUrl('index')],
            [ArticleResource::canCreate(), 'Nuevo artículo', Heroicon::OutlinedPencilSquare, fn (): string => ArticleResource::getUrl('create')],
            [ProductResource::canCreate(), 'Nuevo producto', Heroicon::OutlinedCube, fn (): string => ProductResource::getUrl('create')],
            [ManageSettings::canAccess(), 'Configuración', Heroicon::OutlinedCog6Tooth, fn (): string => ManageSettings::getUrl()],
        ];

        $visible = [];
        foreach ($shortcuts as [$allowed, $label, $icon, $url]) {
            if ($allowed) {
                $visible[] = ['label' => $label, 'icon' => $icon, 'url' => $url()];
            }
        }

        return $visible;
    }
}
