<?php

namespace Modules\Indent\Transformers\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Indent\Models\Indent;

/** @mixin Indent */
class IndentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $level = (int) $this->current_level;
        $levelConfig = \Modules\Indent\Support\ApprovalChain::level($level);
        $isRequester = $user !== null && (int) $this->requested_by === (int) $user->id;
        $canApprove = $this->status->value === 'pending_approval'
            && $user !== null
            && \Modules\Indent\Support\ApproverAccess::canApproveLevel($user, $levelConfig, $this->department_id ? (int) $this->department_id : null);

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'priority' => $this->priority->value,
            'indent_date' => $this->indent_date?->format('Y-m-d'),
            // Raw value: the client formats it (DD / MMM / YYYY HH:mm) and the edit form reads it back.
            'required_at' => $this->required_at?->format('Y-m-d H:i:s'),
            'submitted_at' => dateTimeFormat($this->submitted_at),
            'decided_at' => dateTimeFormat($this->decided_at),
            'purpose' => $this->purpose,
            'remarks' => $this->remarks,
            'branch_id' => $this->branch_id,
            'department' => $this->whenLoaded('department', fn () => [
                'id' => $this->department->id,
                'name' => $this->department->name,
                'code' => $this->department->code,
            ]),
            'cost_centre' => $this->whenLoaded('costCentre', fn () => $this->costCentre === null ? null : [
                'id' => $this->costCentre->id,
                'name' => $this->costCentre->name,
            ]),
            'issue_store' => $this->whenLoaded('issueStore', fn () => $this->issueStore === null ? null : [
                'id' => $this->issueStore->id,
                'name' => $this->issueStore->name,
            ]),
            'requested_by' => $this->whenLoaded('requester', fn () => [
                'id' => $this->requester->id,
                'name' => $this->requester->name,
            ]),
            'value' => $this->valueTotals(),
            'current_level' => $level,
            'current_level_name' => \Modules\Indent\Support\ApprovalChain::level($level)['name'] ?? null,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'ingredient' => $item->relationLoaded('ingredient') && $item->ingredient !== null
                    ? ['id' => $item->ingredient->id, 'name' => $item->ingredient->name]
                    : null,
                'unit' => $item->relationLoaded('unit') && $item->unit !== null
                    ? ['id' => $item->unit->id, 'name' => $item->unit->name, 'symbol' => $item->unit->symbol]
                    : null,
                'requested_qty' => (string) $item->requested_qty,
                'approved_qty' => $item->approved_qty === null ? null : (string) $item->approved_qty,
                'cost_per_unit' => round($this->rawRate($item), 2),
                'requested_value' => round((float) $item->requested_qty * $this->rawRate($item), 2),
                'approved_value' => round((float) ($item->approved_qty ?? $item->requested_qty) * $this->rawRate($item), 2),
                'issued_value' => round((float) $item->issued_qty * $this->rawRate($item), 2),
                'reserved_qty' => (string) $item->reserved_qty,
                'issued_qty' => (string) $item->issued_qty,
                'received_qty' => (string) $item->received_qty,
                'returned_qty' => (string) $item->returned_qty,
                'short_qty' => (string) $item->short_qty,
                'status' => $item->status->value,
                'reject_reason' => $item->reject_reason,
                'remarks' => $item->remarks,
            ])->values()),
            'approvals' => $this->whenLoaded('approvals', fn () => $this->approvals->map(fn ($approval) => [
                'id' => $approval->id,
                'level' => $approval->level,
                'level_name' => \Modules\Indent\Support\ApprovalChain::level($approval->level)['name'] ?? null,
                'action' => $approval->action->value,
                'actor' => $approval->relationLoaded('actor') && $approval->actor !== null
                    ? ['id' => $approval->actor->id, 'name' => $approval->actor->name]
                    : null,
                'remarks' => $approval->remarks,
                'lines' => $approval->lines,
                'created_at' => dateTimeFormat($approval->created_at),
            ])->values()),
            'can' => [
                'edit' => $isRequester && $this->status->isEditable(),
                'submit' => $isRequester && in_array($this->status->value, ['draft', 'returned'], true),
                'withdraw' => $isRequester && $this->status->isWithdrawable(),
                'approve' => $canApprove,
                'issue' => $user !== null && $user->can('admin.indent_store.prepare')
                    && in_array($this->status->value, ['store_queue', 'partially_issued'], true),
                'close_short' => $user !== null && $user->can('admin.indent_store.close')
                    && in_array($this->status->value, ['store_queue', 'partially_issued'], true),
                'receive' => $isRequester && in_array($this->status->value, ['issued', 'short_issued', 'partially_issued', 'partially_received'], true),
            ],
            'created_at' => dateTimeFormat($this->created_at),
            'updated_at' => dateTimeFormat($this->updated_at),
        ];
    }
    /** Raw cost per unit from a loaded ingredient; 0 when not loaded or unset. */
    private function rawRate($item): float
    {
        if (! $item->relationLoaded('ingredient') || $item->ingredient === null) {
            return 0.0;
        }

        return (float) ($item->ingredient->getAttributes()['cost_per_unit'] ?? 0);
    }

    /** Sum of item values; items without a loaded ingredient count as 0. */
    private function valueTotals(): array
    {
        if (! $this->relationLoaded('items')) {
            return ['requested' => null, 'approved' => null, 'issued' => null];
        }

        $rate = fn ($item) => $this->rawRate($item);

        return [
            'requested' => round($this->items->sum(fn ($i) => (float) $i->requested_qty * $rate($i)), 2),
            'approved' => round($this->items->sum(fn ($i) => (float) ($i->approved_qty ?? $i->requested_qty) * $rate($i)), 2),
            'issued' => round($this->items->sum(fn ($i) => (float) $i->issued_qty * $rate($i)), 2),
        ];
    }
}
