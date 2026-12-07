<?php

namespace App\Filament\Widgets;

use App\Services\Dashboard\DashboardMetrics;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Auth;

class LeadStatusChart extends ChartWidget
{
    protected static ?int $sort = 50;

    protected ?string $heading = 'Distribución de estados';

    protected ?string $description = 'Prospectos por etapa del embudo';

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
        $distribution = app(DashboardMetrics::class)->leadStatusDistribution();

        return [
            'datasets' => [ChartStyles::doughnutDataset('Prospectos', array_values($distribution))],
            'labels' => array_keys($distribution),
        ];
    }

    protected function getOptions(): array
    {
        return ChartStyles::doughnut();
    }
}
