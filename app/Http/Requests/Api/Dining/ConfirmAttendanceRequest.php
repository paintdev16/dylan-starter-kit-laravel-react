<?php

namespace App\Http\Requests\Api\Dining;

use App\Enums\Dining\AttendanceSource;
use App\Enums\Dining\MealType;
use App\Enums\Dining\MenuType;
use App\Models\Pensioner;
use App\Services\Dining\DiningLedger;
use App\Services\Dining\RegisterAttendance;
use Illuminate\Validation\Rule;

/** @phpstan-import-type Item from RegisterAttendance */
class ConfirmAttendanceRequest extends DiningRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'pensioner_id' => ['required', 'integer', 'min:1', 'max:'.Pensioner::MAX_ID],
            'source' => ['required', Rule::in(AttendanceSource::values())],
            'items' => ['sometimes', 'array', 'list', 'max:50'],
            'items.*' => ['required', 'array:meal,menu_type,portions,unit_price_cents,dish_name'],
            'items.*.meal' => ['required', Rule::in(MealType::values())],
            'items.*.menu_type' => ['required', Rule::in(MenuType::values())],
            'items.*.portions' => ['required', 'integer', 'min:1', 'max:'.DiningLedger::MAX_QUANTITY],
            'items.*.unit_price_cents' => ['nullable', 'required_if:items.*.menu_type,'.MenuType::Special->value, 'integer', 'min:1', 'max:'.DiningLedger::MAX_PRICE_CENTS],
            'items.*.dish_name' => ['nullable', 'string', 'max:120'],
            'extra_surcharge_cents' => ['sometimes', 'integer', 'min:0', 'max:'.DiningLedger::MAX_PRICE_CENTS],
            'tickets_count' => ['sometimes', 'integer', 'min:0', 'max:'.DiningLedger::MAX_QUANTITY],
            'picked_up_by' => ['nullable', 'string', 'between:2,255'],
        ];
    }

    /** @return list<Item> */
    public function items(): array
    {
        /** @var list<array{meal: string, menu_type: string, portions: int|string, unit_price_cents?: int|string, dish_name?: ?string}> $validated */
        $validated = $this->validated('items', []);

        return array_map(function (array $item): array {
            $dishName = isset($item['dish_name']) ? trim($item['dish_name']) : '';

            return [
                'meal' => $item['meal'],
                'menu_type' => $item['menu_type'],
                'portions' => (int) $item['portions'],
                'unit_price_cents' => isset($item['unit_price_cents']) ? (int) $item['unit_price_cents'] : null,
                'dish_name' => $dishName !== '' ? $dishName : null,
            ];
        }, $validated);
    }

    public function extraSurchargeCents(): int
    {
        return $this->filled('extra_surcharge_cents') ? $this->integer('extra_surcharge_cents') : 0;
    }

    public function pickup(): ?string
    {
        return $this->filled('picked_up_by') ? $this->string('picked_up_by')->value() : null;
    }
}
