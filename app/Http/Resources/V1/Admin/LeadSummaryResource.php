<?php

namespace App\Http\Resources\V1\Admin;

use App\Enums\RequestStatus;
use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Prospecto en listados de la app móvil.
 *
 * @mixin Lead
 */
class LeadSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'company' => $this->company,
            'source' => ['value' => $this->source->value, 'label' => $this->source->label()],
            'status' => self::status($this->status),
            'assignee' => $this->whenLoaded('assignee', fn (): ?string => $this->assignee?->name),
            'requests_count' => $this->whenHas('requests_count'),
            'created_at' => $this->created_at?->toIso8601String(),
            'last_submitted_at' => $this->last_submitted_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{value: string, label: string, color: string}
     */
    public static function status(RequestStatus $status): array
    {
        return ['value' => $status->value, 'label' => $status->label(), 'color' => $status->getColor()];
    }
}
