<?php

namespace App\Http\Requests\Api\Dining;

use App\Models\Pensioner;
use Illuminate\Validation\Rule;

class WritePensionerRequest extends DiningRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $entry = $this->route('pensioner');
        $dni = Rule::unique('pensioners', 'dni');
        $user = Rule::unique('pensioners', 'user_id');
        if ($entry instanceof Pensioner) {
            $dni->ignore($entry);
            $user->ignore($entry);
        }

        return [
            'full_name' => $this->isMethod('POST')
                ? ['required', 'string', 'max:255']
                : ['sometimes', 'required', 'string', 'max:255'],
            'dni' => ['nullable', 'digits:8', $dni],
            'phone' => ['nullable', 'digits_between:7,15'],
            'user_id' => ['nullable', 'integer', 'exists:users,id', $user],
        ];
    }
}
