<?php

namespace App\Http\Requests\Api\Dining;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

abstract class DiningRequest extends FormRequest
{
    public function operator(): User
    {
        $user = $this->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** @return array<string, list<string>> */
    protected function paginationRules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'per_page' => ['sometimes', 'integer', 'between:1,100']];
    }

    /** @return array<string, list<string>> */
    protected function dateRules(bool $required = false): array
    {
        $presence = $required ? 'required' : 'sometimes';

        return [
            'from' => [$presence, 'date_format:Y-m-d'],
            'to' => [$presence, 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
        ];
    }

    public function pageSize(): int
    {
        return $this->integer('per_page', 25);
    }
}
