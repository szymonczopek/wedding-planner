<?php

namespace App\Http\Requests\Guest;

use App\Enums\AcquaintanceTypesEnum;
use App\Enums\DietsEnum;
use App\Http\Requests\FormRequest;
use App\Models\Wedding;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class CreateGuestFormRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'address_id' => [
                'sometimes',
                'string',
                'nullable',
                Rule::exists('addresses', 'id')->where(
                    fn ($query) => $query->whereIn('id', function ($subQuery) {
                        $subQuery->select('address_id')
                            ->from('guests')
                            ->where('wedding_id', Wedding::selectedWeddingId())
                            ->whereNotNull('address_id');
                    }),
                ),
            ],
            'address' => ['sometimes', 'array', 'nullable'],
            'address.street' => ['nullable', 'string'],
            'address.house_number' => ['required_with:address', 'string'],
            'address.local_number' => ['nullable', 'string'],
            'address.city' => ['required_with:address', 'string'],
            'address.district' => ['nullable', 'string'],
            'address.postal_code' => ['nullable', 'string'],
            'address.country' => ['nullable', 'string'],

            'name' => ['required_without:main_guest_id', 'string', 'nullable'],
            'surname' => ['required_without:main_guest_id', 'string', 'nullable'],
            'acquaintance_type' => ['required', new Enum(AcquaintanceTypesEnum::class)],
            'child' => ['required', 'boolean'],
            'groom_guest' => ['nullable', 'boolean'],
            'diet' => ['required', new Enum(DietsEnum::class)],
            'main_guest_id' => [
                'sometimes',
                Rule::exists('guests', 'id')
                    ->where('wedding_id', Wedding::selectedWeddingId())
                    ->whereNull('deleted_at'),
            ],
        ];
    }
}
