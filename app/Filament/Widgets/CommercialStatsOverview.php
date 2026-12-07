<?php

namespace App\Filament\Widgets;

use App\Models\DemoRequest;
use App\Models\DiagnosticRequest;
use App\Models\Lead;
use App\Models\QuoteRequest;
use App\Services\Dashboard\DashboardMetrics;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class CommercialStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 10;

    protected ?string $heading = 'Indicadores comerciales';

    protected ?string $description = 'Tendencia de los últimos 6 meses';

    public static function canView(): bool
    {
        return Auth::user()?->can('dashboard.commercial') ?? false;
    }

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $metrics = app(DashboardMetrics::class);
        $kpis = $metrics->commercialKpis();
        $conversionRate = $kpis['leads'] > 0 ? round($kpis['converted'] / $kpis['leads'] * 100) : 0;

        return [
            $this->trendStat('Total de prospectos', $kpis['leads'], $metrics->monthlySeries(Lead::class, 6))
                ->icon(Heroicon::OutlinedUsers),
            Stat::make('Prospectos nuevos', $kpis['new_leads'])
                ->description('Sin contactar')
                ->descriptionIcon(Heroicon::BellAlert)
                ->color($kpis['new_leads'] > 0 ? 'warning' : 'gray')
                ->icon(Heroicon::OutlinedSparkles),
            Stat::make('Prospectos convertidos', $kpis['converted'])
                ->description($conversionRate.'% de conversión')
                ->descriptionIcon(Heroicon::CheckBadge)
                ->color('success')
                ->icon(Heroicon::OutlinedCheckBadge),
            $this->trendStat('Cotizaciones recibidas', $kpis['quotes'], $metrics->monthlySeries(QuoteRequest::class, 6))
                ->icon(Heroicon::OutlinedCalculator),
            $this->trendStat('Solicitudes de demostración', $kpis['demos'], $metrics->monthlySeries(DemoRequest::class, 6))
                ->icon(Heroicon::OutlinedPresentationChartBar),
            $this->trendStat('Diagnósticos solicitados', $kpis['diagnostics'], $metrics->monthlySeries(DiagnosticRequest::class, 6))
                ->icon(Heroicon::OutlinedClipboardDocumentCheck),
        ];
    }

    /**
     * Indicador con minigráfica mensual y variación del mes actual contra el anterior.
     *
     * @param  array<string, int>  $series
     */
    private function trendStat(string $label, int $total, array $series): Stat
    {
        $values = array_values($series);
        $current = $values[array_key_last($values)] ?? 0;
        $previous = $values[array_key_last($values) - 1] ?? 0;
        $difference = $current - $previous;

        $stat = Stat::make($label, $total)->chart($values);

        return match (true) {
            $difference > 0 => $stat->description('+'.$difference.' vs. mes anterior')
                ->descriptionIcon(Heroicon::ArrowTrendingUp)
                ->color('success'),
            $difference < 0 => $stat->description($difference.' vs. mes anterior')
                ->descriptionIcon(Heroicon::ArrowTrendingDown)
                ->color('danger'),
            default => $stat->description('Sin cambios vs. mes anterior')
                ->descriptionIcon(Heroicon::Minus)
                ->color('primary'),
        };
    }
}
