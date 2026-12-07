<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Bitácora de auditoría, de solo lectura (`audit.view`).
 */
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        $validated = $request->validate([
            'event' => ['sometimes', 'nullable', Rule::in(array_keys(AuditLogResource::EVENTS))],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $page = AuditLog::query()
            ->with('user')
            ->when($validated['event'] ?? null, fn (Builder $query, string $event) => $query->where('event', $event))
            ->latest('created_at')
            ->latest('id')
            ->paginate((int) ($validated['per_page'] ?? 30));

        return ApiResponse::success(
            $page->getCollection()->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'event' => $log->event,
                'event_label' => AuditLogResource::EVENTS[$log->event] ?? $log->event,
                'record' => $log->auditable_type ? class_basename($log->auditable_type).($log->auditable_id ? ' #'.$log->auditable_id : '') : null,
                'description' => $log->description,
                'user' => $log->user?->name ?? 'Sistema / sitio web',
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->all(),
            meta: [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
                'events' => collect(AuditLogResource::EVENTS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            ],
        );
    }
}
