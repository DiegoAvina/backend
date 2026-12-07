<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RequestStatus;
use App\Filament\Support\CommercialActions;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Admin\LeadSummaryResource;
use App\Http\Responses\ApiResponse;
use App\Models\Lead;
use App\Models\Note;
use App\Models\StatusChange;
use App\Models\User;
use App\Services\Admin\CommercialRegistry;
use App\Services\Leads\CommercialTracking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Solicitudes comerciales (cotizaciones, demos, diagnósticos y mensajes) y la
 * asignación de responsable, también para prospectos. Mismas policies y el
 * mismo servicio de seguimiento que el panel web.
 */
class CommercialController extends Controller
{
    /**
     * Tipos visibles para el usuario con su total y cuántos siguen nuevos.
     */
    public function summary(Request $request): JsonResponse
    {
        $types = [];

        foreach (CommercialRegistry::TYPES as $type) {
            $meta = CommercialRegistry::meta($type);

            if (! $request->user()->can('viewAny', $meta['model'])) {
                continue;
            }

            $types[] = [
                'type' => $type,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'total' => $meta['model']::query()->count(),
                'new' => $meta['model']::query()->where('status', RequestStatus::New)->count(),
            ];
        }

        return ApiResponse::success($types);
    }

    /**
     * Usuarios activos que pueden ser responsables comerciales.
     */
    public function assignees(): JsonResponse
    {
        return ApiResponse::success(collect(CommercialActions::assignableUsers())
            ->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])
            ->values()
            ->all());
    }

    public function index(Request $request, string $type): JsonResponse
    {
        abort_if($type === 'leads', 404);
        $meta = CommercialRegistry::meta($type);
        Gate::authorize('viewAny', $meta['model']);

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', Rule::enum(RequestStatus::class)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $page = $meta['model']::query()
            ->with(['lead', 'assignee'])
            ->when($validated['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($validated['search'] ?? null, fn (Builder $query, string $search) => $query->whereHas(
                'lead',
                fn (Builder $lead) => $lead->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('company', 'like', "%{$search}%"),
            ))
            ->latest()
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            $page->getCollection()->map(fn (Model $record): array => $this->row($type, $record))->all(),
            meta: ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        );
    }

    public function show(Request $request, string $type, int $id): JsonResponse
    {
        $record = $this->find($type, $id);
        Gate::authorize('view', $record);

        return ApiResponse::success($this->detail($request, $type, $record));
    }

    public function updateStatus(Request $request, string $type, int $id, CommercialTracking $tracking): JsonResponse
    {
        $record = $this->find($type, $id);
        Gate::authorize('changeStatus', $record);

        $validated = $request->validate(['status' => ['required', Rule::enum(RequestStatus::class)]]);
        $tracking->changeStatus($record, RequestStatus::from($validated['status']));

        return ApiResponse::success($this->detail($request, $type, $record->refresh()), 'Estado actualizado.');
    }

    public function storeNote(Request $request, string $type, int $id, CommercialTracking $tracking): JsonResponse
    {
        $record = $this->find($type, $id);
        Gate::authorize('addNote', $record);

        $validated = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $tracking->addNote($record, $validated['body'], $request->user());

        return ApiResponse::success($this->detail($request, $type, $record), 'Nota agregada.', 201);
    }

    /**
     * Asigna o retira el responsable; sirve también para prospectos.
     */
    public function assign(Request $request, string $type, int $id, CommercialTracking $tracking): JsonResponse
    {
        $record = $type === 'leads' ? Lead::query()->findOrFail($id) : $this->find($type, $id);
        Gate::authorize('assign', $record);

        $validated = $request->validate([
            'assigned_to' => ['present', 'nullable', 'integer', Rule::in(array_keys(CommercialActions::assignableUsers()))],
        ]);

        $assignee = $validated['assigned_to'] === null ? null : User::query()->findOrFail($validated['assigned_to']);
        $tracking->assign($record, $assignee);

        return ApiResponse::success(
            $type === 'leads' ? ['assignee' => $assignee?->name, 'assigned_to' => $assignee?->id] : $this->detail($request, $type, $record->refresh()),
            'Responsable actualizado.',
        );
    }

    private function find(string $type, int $id): Model
    {
        abort_if($type === 'leads', 404);

        return CommercialRegistry::meta($type)['model']::query()->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $type, Model $record): array
    {
        /** @var Lead|null $lead */
        $lead = $record->getRelation('lead');

        return [
            'id' => $record->getKey(),
            'type' => $type,
            'name' => $lead?->name ?? '—',
            'email' => $lead?->email,
            'company' => $lead?->company,
            'status' => LeadSummaryResource::status($record->getAttribute('status')),
            'assignee' => $record->getRelation('assignee')?->name,
            'created_at' => $record->getAttribute('created_at')?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Request $request, string $type, Model $record): array
    {
        $meta = CommercialRegistry::meta($type);
        $record->load([
            'lead',
            'assignee',
            ...$meta['relations'],
            'notes' => fn ($query) => $query->with('author')->latest(),
            'statusChanges' => fn ($query) => $query->with('user')->latest('created_at'),
        ]);
        $user = $request->user();
        /** @var Lead|null $lead */
        $lead = $record->getRelation('lead');

        return [
            ...$this->row($type, $record),
            'type_label' => $meta['singular'],
            'assigned_to' => $record->getAttribute('assigned_to'),
            'lead' => $lead ? [
                'id' => $lead->id,
                'name' => $lead->name,
                'email' => $lead->email,
                'phone' => $lead->phone,
                'company' => $lead->company,
                'can_view' => $user->can('view', $lead),
            ] : null,
            'details' => CommercialRegistry::details($record),
            'notes' => $record->getRelation('notes')->map(fn (Note $note): array => [
                'id' => $note->id,
                'body' => $note->body,
                'author' => $note->author?->name,
                'created_at' => $note->created_at?->toIso8601String(),
            ])->all(),
            'history' => $record->getRelation('statusChanges')->map(fn (StatusChange $change): array => [
                'from' => $change->from_status ? LeadSummaryResource::status($change->from_status) : null,
                'to' => LeadSummaryResource::status($change->to_status),
                'user' => $change->user?->name ?? 'Sitio web',
                'created_at' => $change->created_at?->toIso8601String(),
            ])->all(),
            'abilities' => [
                'change_status' => $user->can('changeStatus', $record),
                'add_note' => $user->can('addNote', $record),
                'assign' => $user->can('assign', $record),
            ],
        ];
    }
}
