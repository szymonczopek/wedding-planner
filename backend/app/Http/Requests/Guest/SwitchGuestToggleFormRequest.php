<?php

namespace App\Http\Requests\Guest;

use App\Enums\GuestToggleField;
use App\Http\Requests\FormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class SwitchGuestToggleFormRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'toggle_name' => ['required', 'string', Rule::enum(GuestToggleField::class)],
            'value' => ['required', 'boolean'],
        ];
    }
}
