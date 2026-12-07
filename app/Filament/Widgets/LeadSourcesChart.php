<?php

namespace App\Filament\Widgets;

use App\Services\Dashboard\DashboardMetrics;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Auth;

class LeadSourcesChart extends ChartWidget
{
    protected static ?int $sort = 60;

    protected ?string $heading = 'Fuentes de captación';

    protected ?string $description = 'Origen de cada prospecto';

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return Auth::user()?->can('dashboard.commercial') ?? false;
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $sources = app(DashboardMetrics::class)->leadSources();

        return [
            'datasets' => [ChartStyles::doughnutDataset('Prospectos', array_values($sources))],
            'labels' => array_keys($sources),
        ];
    }

    protected function getOptions(): array
    {
        return ChartStyles::doughnut();
    }
}
