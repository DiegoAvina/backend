<?php

namespace App\Filament\Widgets;

/**
 * Paleta y opciones de Chart.js compartidas por las gráficas del dashboard.
 */
final class ChartStyles
{
    /** Colores de marca primero, luego apoyo; se asignan en orden a cada categoría. */
    public const PALETTE = ['#176B9B', '#36A9E1', '#14B8A6', '#F59E0B', '#8B5CF6', '#94A3B8'];

    /**
     * @return list<string>
     */
    public static function palette(int $count): array
    {
        $colors = [];
        for ($i = 0; $i < $count; $i++) {
            $colors[] = self::PALETTE[$i % count(self::PALETTE)];
        }

        return $colors;
    }

    /**
     * Ejes discretos: solo líneas horizontales tenues y enteros en el eje Y.
     *
     * @return array<string, mixed>
     */
    public static function cartesian(): array
    {
        return [
            'plugins' => [
                'legend' => ['display' => false],
                'tooltip' => ['padding' => 12, 'cornerRadius' => 10, 'displayColors' => false],
            ],
            'scales' => [
                'x' => ['grid' => ['display' => false], 'border' => ['display' => false]],
                'y' => [
                    'beginAtZero' => true,
                    'border' => ['display' => false],
                    'ticks' => ['precision' => 0, 'maxTicksLimit' => 5],
                ],
            ],
        ];
    }

    /**
     * Dona con hueco amplio y leyenda inferior con puntos.
     *
     * @return array<string, mixed>
     */
    public static function doughnut(): array
    {
        return [
            'cutout' => '68%',
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                    'labels' => ['usePointStyle' => true, 'pointStyle' => 'circle', 'padding' => 16, 'boxWidth' => 8],
                ],
                'tooltip' => ['padding' => 12, 'cornerRadius' => 10],
            ],
            'scales' => [
                'x' => ['display' => false],
                'y' => ['display' => false],
            ],
        ];
    }

    /**
     * @param  list<int>  $data
     * @return array<string, mixed>
     */
    public static function doughnutDataset(string $label, array $data): array
    {
        return [
            'label' => $label,
            'data' => $data,
            'backgroundColor' => self::palette(count($data)),
            'borderWidth' => 0,
            'spacing' => 3,
            'borderRadius' => 6,
            'hoverOffset' => 6,
        ];
    }
}
