<?php

namespace App\Http\Resources\V1\Admin;

use App\Models\ContactMessage;
use App\Models\DemoRequest;
use App\Models\DiagnosticRequest;
use App\Models\Lead;
use App\Models\Note;
use App\Models\QuoteRequest;
use App\Models\StatusChange;
use App\Services\Dashboard\DashboardMetrics;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Ficha completa de un prospecto: solicitudes, notas e historial de estados.
 * Espera cargadas las relaciones que usa (ver Admin\LeadController@show).
 *
 * @mixin Lead
 */
class LeadDetailResource extends LeadSummaryResource
{
    /** Tipo de cada solicitud en la API de admin (`/commercial/{type}`). */
    private const TYPE_KEYS = [
        QuoteRequest::class => 'quotes',
        DemoRequest::class => 'demos',
        DiagnosticRequest::class => 'diagnostics',
        ContactMessage::class => 'contacts',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::toArray($request),
            'role' => $this->role,
            'consent_at' => $this->consent_at?->toIso8601String(),
            'requests' => $this->requests(),
            'notes' => $this->notes->map(fn (Note $note): array => [
                'id' => $note->id,
                'body' => $note->body,
                'author' => $note->author?->name,
                'created_at' => $note->created_at?->toIso8601String(),
            ])->all(),
            'history' => $this->statusChanges->map(fn (StatusChange $change): array => [
                'from' => $change->from_status ? self::status($change->from_status) : null,
                'to' => self::status($change->to_status),
                'user' => $change->user?->name ?? 'Sitio web',
                'created_at' => $change->created_at?->toIso8601String(),
            ])->all(),
            'assigned_to' => $this->assigned_to,
            'abilities' => [
                'change_status' => (bool) $user?->can('changeStatus', $this->resource),
                'add_note' => (bool) $user?->can('addNote', $this->resource),
                'assign' => (bool) $user?->can('assign', $this->resource),
            ],
        ];
    }

    /**
     * Solicitudes de todos los tipos, de la más reciente a la más antigua.
     *
     * @return list<array{id: int, type: string, type_key: string, status: array{value: string, label: string, color: string}, created_at: ?string}>
     */
    private function requests(): array
    {
        $relations = ['quoteRequests', 'demoRequests', 'diagnosticRequests', 'contactMessages'];

        return collect($relations)
            ->flatMap(fn (string $relation) => $this->{$relation})
            ->sortByDesc('created_at')
            ->map(fn (Model $record): array => [
                'id' => $record->getKey(),
                'type' => DashboardMetrics::REQUEST_TYPES[$record::class]['label'],
                'type_key' => self::TYPE_KEYS[$record::class],
                'status' => self::status($record->getAttribute('status')),
                'created_at' => $record->getAttribute('created_at')?->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
