<?php

namespace App\Services\Admin;

use App\Models\ContactMessage;
use App\Models\DemoRequest;
use App\Models\DiagnosticRequest;
use App\Models\Lead;
use App\Models\QuoteRequest;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipos de registro comercial que la app móvil consulta y da seguimiento.
 */
final class CommercialRegistry
{
    public const TYPES = ['leads', 'quotes', 'demos', 'diagnostics', 'contacts'];

    /**
     * @return array{model: class-string<Model>, label: string, singular: string, icon: string, relations: list<string>}
     */
    public static function meta(string $type): array
    {
        return match ($type) {
            'leads' => ['model' => Lead::class, 'label' => 'Prospectos', 'singular' => 'Prospecto', 'icon' => 'people', 'relations' => []],
            'quotes' => ['model' => QuoteRequest::class, 'label' => 'Cotizaciones', 'singular' => 'Cotización', 'icon' => 'calculator', 'relations' => ['service']],
            'demos' => ['model' => DemoRequest::class, 'label' => 'Demos', 'singular' => 'Demo', 'icon' => 'easel', 'relations' => ['product']],
            'diagnostics' => ['model' => DiagnosticRequest::class, 'label' => 'Diagnósticos', 'singular' => 'Diagnóstico', 'icon' => 'clipboard', 'relations' => ['solution']],
            'contacts' => ['model' => ContactMessage::class, 'label' => 'Mensajes', 'singular' => 'Mensaje de contacto', 'icon' => 'mail', 'relations' => []],
            default => abort(404),
        };
    }

    /**
     * Datos propios de la solicitud, como pares etiqueta/valor (mismos que la ficha del panel).
     *
     * @return list<array{label: string, value: ?string, long?: bool}>
     */
    public static function details(Model $record): array
    {
        $rows = match (true) {
            $record instanceof QuoteRequest => [
                ['label' => 'Servicio', 'value' => $record->service?->name ?? 'No definido'],
                ['label' => 'Empresa', 'value' => $record->company],
                ['label' => 'Presupuesto', 'value' => self::enumLabel($record->budget_range)],
                ['label' => 'Plazo', 'value' => self::enumLabel($record->timeline)],
                ['label' => 'Descripción del proyecto', 'value' => $record->message, 'long' => true],
            ],
            $record instanceof DemoRequest => [
                ['label' => 'Producto', 'value' => $record->product?->name ?? 'No definido'],
                ['label' => 'Empresa', 'value' => $record->company],
                ['label' => 'Tamaño de la empresa', 'value' => self::enumLabel($record->company_size)],
                ['label' => 'Puesto', 'value' => $record->role],
                ['label' => 'Qué quiere resolver', 'value' => $record->message, 'long' => true],
            ],
            $record instanceof DiagnosticRequest => [
                ['label' => 'Solución', 'value' => $record->solution?->name ?? 'No definida'],
                ['label' => 'Empresa', 'value' => $record->company],
                ['label' => 'Medio de contacto', 'value' => self::enumLabel($record->contact_method)],
                ['label' => 'Disponibilidad', 'value' => $record->availability],
                ['label' => 'Situación', 'value' => $record->message, 'long' => true],
            ],
            $record instanceof ContactMessage => [
                ['label' => 'Asunto', 'value' => self::enumLabel($record->subject)],
                ['label' => 'Mensaje', 'value' => $record->message, 'long' => true],
            ],
            default => [],
        };

        return array_values(array_filter($rows, fn (array $row): bool => filled($row['value'])));
    }

    private static function enumLabel(mixed $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return method_exists($value, 'label') ? $value->label() : (string) $value->value;
        }

        return $value === null ? null : (string) $value;
    }
}
