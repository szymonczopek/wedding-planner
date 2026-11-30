<?php

namespace App\DTO\Guest;

use App\Enums\AcquaintanceTypesEnum;
use App\Enums\DietsEnum;

class UpdateGuestDTO
{
    private const UPDATABLE_FIELDS = [
        'name',
        'surname',
        'acquaintance_type',
        'child',
        'groom_guest',
        'diet',
        'main_guest_id',
    ];

    /**
     * @param  array<int, string>  $provided
     */
    public function __construct(
        public ?string $name = null,
        public ?string $surname = null,
        public ?AcquaintanceTypesEnum $acquaintance_type = null,
        public ?bool $child = null,
        public ?bool $groom_guest = null,
        public ?DietsEnum $diet = null,
        public ?string $main_guest_id = null,
        private readonly array $provided = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromRequest(array $data): self
    {
        return new self(
            name: array_key_exists('name', $data) ? $data['name'] : null,
            surname: array_key_exists('surname', $data) ? $data['surname'] : null,
            acquaintance_type: array_key_exists('acquaintance_type', $data)
                ? AcquaintanceTypesEnum::from($data['acquaintance_type'])
                : null,
            child: array_key_exists('child', $data) ? (bool) $data['child'] : null,
            groom_guest: array_key_exists('groom_guest', $data) && $data['groom_guest'] !== null
                ? (bool) $data['groom_guest']
                : null,
            diet: array_key_exists('diet', $data) ? DietsEnum::from($data['diet']) : null,
            main_guest_id: array_key_exists('main_guest_id', $data) ? $data['main_guest_id'] : null,
            provided: array_keys(array_intersect_key($data, array_flip(self::UPDATABLE_FIELDS))),
        );
    }

    /**
     * @return array<string, bool|string|null>
     */
    public function toArray(): array
    {
        $attributes = [
            'name' => $this->name,
            'surname' => $this->surname,
            'acquaintance_type' => $this->acquaintance_type?->value,
            'child' => $this->child,
            'groom_guest' => $this->groom_guest,
            'diet' => $this->diet?->value,
            'main_guest_id' => $this->main_guest_id,
        ];

        return array_intersect_key($attributes, array_flip($this->provided));
    }
}
