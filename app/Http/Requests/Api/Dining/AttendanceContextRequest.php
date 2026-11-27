<?php

namespace App\Http\Requests\Api\Dining;

use App\Models\Pensioner;

class AttendanceContextRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['pensioner_id' => ['required', 'integer', 'min:1', 'max:'.Pensioner::MAX_ID]];
    }
}
