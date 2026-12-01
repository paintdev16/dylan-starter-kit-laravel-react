<?php

namespace App\Http\Resources\Api\Dining;

use App\Models\Attendance;
use App\Models\Pensioner;
use App\Models\User;
use App\Services\Dining\DiningAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Attendance */
class AttendanceResource extends JsonResource
{
    protected bool $confirmation = false;

    protected bool $directory = false;

    public static function forConfirmation(Attendance $attendance): self
    {
        $resource = new self($attendance);
        $resource->confirmation = true;

        return $resource;
    }

    /** @return array<int|string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $consumptions = $this->confirmation || ($user instanceof User && DiningAccess::allows($user, 'consumptions.view'));
        $payments = $this->confirmation || (! $this->directory && $user instanceof User && DiningAccess::allows($user, 'payments.view'));

        return [
            'id' => $this->id,
            'pensioner_id' => $this->pensioner_id,
            'pensioner_code' => Pensioner::codeFor($this->pensioner_id),
            'pensioner_name' => $this->pensioner_name,
            'operator_id' => $this->operator_id,
            'operator_name' => $this->operator_name,
            'source' => $this->source,
            'service_date' => $this->service_date,
            'recorded_at' => $this->recorded_at->toISOString(),
            $this->mergeWhen($consumptions, fn (): array => [
                'picked_up_by' => $this->picked_up_by,
                'breakfasts' => $this->breakfasts,
                'lunches' => $this->lunches,
                'consumption_cents' => $this->consumption_cents,
                'extra_surcharge_cents' => $this->extra_surcharge_cents,
                'items' => AttendanceItemResource::collection($this->whenLoaded('items')),
            ]),
            $this->mergeWhen($payments, fn (): array => [
                'cash_session_id' => $this->cash_session_id,
                'tickets_count' => $this->tickets_count,
                'ticket_unit_cents' => $this->ticket_unit_cents,
                'ticket_amount_cents' => $this->ticket_amount_cents,
                'movement_code' => $this->whenLoaded('ticketMovement', fn (): ?string => $this->ticketMovement?->code),
            ]),
            $this->mergeWhen($this->confirmation || ($consumptions && $payments), fn (): array => [
                'balance_before_cents' => $this->balance_before_cents,
                'balance_after_cents' => $this->balance_after_cents,
            ]),
            'idempotency_key' => $this->when($this->confirmation, $this->idempotency_key),
        ];
    }
}
