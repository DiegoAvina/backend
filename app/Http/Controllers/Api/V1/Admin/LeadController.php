<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\ListLeadsRequest;
use App\Http\Requests\Api\V1\Admin\StoreNoteRequest;
use App\Http\Requests\Api\V1\Admin\UpdateLeadStatusRequest;
use App\Http\Resources\V1\Admin\LeadDetailResource;
use App\Http\Resources\V1\Admin\LeadSummaryResource;
use App\Http\Responses\ApiResponse;
use App\Models\Lead;
use App\Services\Leads\CommercialTracking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Prospectos en la app móvil: consulta, cambio de estado y notas internas.
 * Mismas policies y servicio de seguimiento que el panel web.
 */
class LeadController extends Controller
{
    public function index(ListLeadsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Lead::class);

        $leads = Lead::query()
            ->with('assignee')
            ->withCount(['quoteRequests', 'demoRequests', 'diagnosticRequests', 'contactMessages'])
            ->when($request->validated('status'), fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($request->validated('search'), fn (Builder $query, string $search) => $query->where(
                fn (Builder $query) => $query
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('company', 'like', "%{$search}%"),
            ))
            ->latest()
            ->paginate($request->perPage());

        $leads->getCollection()->each(fn (Lead $lead) => $lead->setAttribute(
            'requests_count',
            $lead->quote_requests_count + $lead->demo_requests_count + $lead->diagnostic_requests_count + $lead->contact_messages_count,
        ));

        return ApiResponse::paginated(LeadSummaryResource::collection($leads));
    }

    public function show(Lead $lead): JsonResponse
    {
        Gate::authorize('view', $lead);

        return ApiResponse::success(new LeadDetailResource($this->loadDetail($lead)));
    }

    public function updateStatus(UpdateLeadStatusRequest $request, Lead $lead, CommercialTracking $tracking): JsonResponse
    {
        $tracking->changeStatus($lead, $request->status());

        return ApiResponse::success(new LeadDetailResource($this->loadDetail($lead->refresh())), 'Estado actualizado.');
    }

    public function storeNote(StoreNoteRequest $request, Lead $lead, CommercialTracking $tracking): JsonResponse
    {
        $tracking->addNote($lead, (string) $request->validated('body'), $request->user());

        return ApiResponse::success(new LeadDetailResource($this->loadDetail($lead)), 'Nota agregada.', 201);
    }

    private function loadDetail(Lead $lead): Lead
    {
        return $lead->load([
            'assignee',
            'quoteRequests',
            'demoRequests',
            'diagnosticRequests',
            'contactMessages',
            'notes' => fn ($query) => $query->with('author')->latest(),
            'statusChanges' => fn ($query) => $query->with('user')->latest('created_at'),
        ]);
    }
}
