<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\SiteMode;
use App\Filament\Pages\ManageSettings;
use App\Filament\Widgets\WelcomeWidget;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Admin\LeadSummaryResource;
use App\Http\Responses\ApiResponse;
use App\Models\DemoRequest;
use App\Models\DiagnosticRequest;
use App\Models\Lead;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Services\Dashboard\DashboardMetrics;
use App\Services\Settings\SiteSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Pantalla de inicio de la app móvil: los mismos indicadores del dashboard
 * web, filtrados por los permisos de quien consulta.
 */
class DashboardController extends Controller
{
    public function __construct(private DashboardMetrics $metrics) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $now = CarbonImmutable::now(ManageSettings::ADMIN_TIMEZONE)->locale('es');

        return ApiResponse::success([
            'greeting' => WelcomeWidget::greetingFor($now->hour),
            'first_name' => Str::of($user->name)->before(' ')->toString(),
            'today' => Str::ucfirst($now->isoFormat('dddd D [de] MMMM [de] YYYY')),
            'site_mode' => self::siteMode(app(SiteSettings::class)->siteMode()),
            'commercial' => $user->can('dashboard.commercial') ? $this->commercial() : null,
            'content' => $user->can('dashboard.content') ? $this->metrics->contentKpis() : null,
        ]);
    }

    /**
     * @return array{value: string, label: string, description: string, color: string}
     */
    public static function siteMode(SiteMode $mode): array
    {
        return [
            'value' => $mode->value,
            'label' => $mode->label(),
            'description' => $mode->getDescription(),
            'color' => $mode->getColor(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function commercial(): array
    {
        $kpis = $this->metrics->commercialKpis();

        return [
            'kpis' => $kpis,
            'conversion_rate' => $kpis['leads'] > 0 ? (int) round($kpis['converted'] / $kpis['leads'] * 100) : 0,
            'trends' => [
                'leads' => array_values($this->metrics->monthlySeries(Lead::class, 6)),
                'quotes' => array_values($this->metrics->monthlySeries(QuoteRequest::class, 6)),
                'demos' => array_values($this->metrics->monthlySeries(DemoRequest::class, 6)),
                'diagnostics' => array_values($this->metrics->monthlySeries(DiagnosticRequest::class, 6)),
            ],
            'leads_per_month' => collect($this->metrics->leadsPerMonth())
                ->map(fn (int $total, string $month): array => [
                    'month' => $month,
                    'label' => CarbonImmutable::createFromFormat('Y-m', $month)->locale('es')->isoFormat('MMM'),
                    'total' => $total,
                ])
                ->values()
                ->all(),
            'status_distribution' => $this->labelled($this->metrics->leadStatusDistribution()),
            'sources' => $this->labelled($this->metrics->leadSources()),
            'latest_requests' => $this->requestRows($this->metrics->latestRequests(8)),
            'follow_up' => $this->requestRows($this->metrics->requestsNeedingFollowUp(8)),
        ];
    }

    /**
     * @param  array<string, int>  $totals
     * @return list<array{label: string, total: int}>
     */
    private function labelled(array $totals): array
    {
        return collect($totals)
            ->map(fn (int $total, string $label): array => ['label' => $label, 'total' => $total])
            ->values()
            ->all();
    }

    /**
     * Filas de solicitudes sin las URLs del panel web.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function requestRows(array $rows): array
    {
        return collect($rows)
            ->map(fn (array $row, string $key): array => [
                'key' => $key,
                'type' => $row['type'],
                'name' => $row['name'],
                'company' => $row['company'],
                'status' => LeadSummaryResource::status($row['status']),
                'created_at' => $row['created_at']?->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
