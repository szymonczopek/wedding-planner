<?php

namespace App\Services\Guest;

use App\DTO\Address\CreateAddressDTO;
use App\DTO\Guest\CreateGuestDTO;
use App\DTO\Guest\GuestStatsDTO;
use App\DTO\Guest\UpdateGuestDTO;
use App\Enums\GuestToggleField;
use App\Http\Requests\Guest\CreateGuestFormRequest;
use App\Http\Requests\Guest\ListGuestsFormRequest;
use App\Http\Requests\Guest\UpdateGuestFormRequest;
use App\Models\Address;
use App\Models\Guest;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GuestService
{
    /**
     * @return Collection<int, Guest>
     */
    public function getGuestsForWedding(): Collection
    {
        return Guest::where('wedding_id', Wedding::selectedWeddingId())
            ->doesntHave('companion')
            ->doesntHave('mainGuest')
            ->orderBy('surname')
            ->orderBy('name')
            ->get();
    }

    public function createGuest(CreateGuestFormRequest $request): Guest
    {
        $data = $request->validated();

        return DB::transaction(function () use ($data) {
            $createGuestDTO = CreateGuestDTO::fromRequest($data);

            if (! empty($data['main_guest_id'])) {
                $mainGuest = Guest::where('wedding_id', Wedding::selectedWeddingId())
                    ->findOrFail($data['main_guest_id']);

                $createGuestDTO->groom_guest = $mainGuest->groom_guest;
            }

            $guest = Guest::create($createGuestDTO->toArray());

            if (isset($data['address_id'])) {
                $guest->address()->associate($data['address_id']);
            } elseif (isset($data['address'])) {
                $address = Address::create(CreateAddressDTO::fromRequest($data['address'])->toArray());
                $guest->address()->associate($address);
            }

            $guest->save();

            return $guest;
        });
    }

    public function updateGuest(Guest $guest, UpdateGuestFormRequest $request): Guest
    {
        $data = $request->validated();

        return DB::transaction(function () use ($guest, $data) {
            $updateGuestDTO = UpdateGuestDTO::fromRequest($data);

            $guest->fill($updateGuestDTO->toArray());

            $companion = $guest->companion()->first();

            if ($companion !== null) {
                $companion->groom_guest = $guest->groom_guest;
                $companion->save();
            }

            $guest->save();

            $this->updateGuestAddress($data, $guest);

            return $guest->refresh();
        });
    }

    public function updateGuestAddress(array $addressData, Guest $guest): void
    {
        $addressMode = $addressData['address_mode'] ?? null;
        $hasAddress = array_key_exists('address', $addressData);
        $hasAddressId = array_key_exists('address_id', $addressData);

        if ($addressMode === null && ! $hasAddress && ! $hasAddressId) {
            return;
        }

        if ($addressMode === 'new' && $hasAddress) {
            $oldAddress = $guest->address;

            $newAddress = Address::create(CreateAddressDTO::fromRequest($addressData['address'])->toArray());
            $guest->address()->associate($newAddress);
            $guest->save();

            if ($oldAddress?->guests()->doesntExist()) {
                $oldAddress->delete();
            }

            return;
        } elseif ($addressMode === 'edit' && $hasAddress) {
            $this->updateOrCreateGuestAddress($guest, $addressData['address']);

            return;
        } elseif ($addressMode === 'existing' && $hasAddressId) {
            $oldAddress = $guest->address;

            $guest->address()->associate($addressData['address_id']);
            $guest->save();

            if ($oldAddress?->guests()->doesntExist()) {
                $oldAddress->delete();
            }

            return;
        } elseif ($addressMode === 'empty') {
            $oldAddress = $guest->address;

            $guest->address()->dissociate();
            $guest->save();

            if ($oldAddress?->guests()->doesntExist()) {
                $oldAddress->delete();
            }

            return;
        }

        throw ValidationException::withMessages([
            'address_mode' => 'Nieprawidłowy tryb adresu',
        ]);
    }

    /**
     * @param  array<string, mixed>  $addressData
     */
    private function updateOrCreateGuestAddress(Guest $guest, array $addressData): void
    {
        $address = $guest->address;

        if ($address) {
            $address->update($addressData);

            return;
        }

        $address = Address::create(CreateAddressDTO::fromRequest($addressData)->toArray());
        $guest->address()->associate($address);
        $guest->save();
    }

    /**
     * @return array{data: Collection<int, Address>, total: int, guest_stats: GuestStatsDTO}
     */
    public function addressTable(ListGuestsFormRequest $request): array
    {
        [$first, $rowsPerPage, $weddingId, $searchValue] = $this->tableContext($request);

        $guestQuery = $this->applyGuestFilters(Guest::query(), $weddingId, $searchValue)
            ->leftJoin('addresses', 'guests.address_id', '=', 'addresses.id')
            ->select('guests.*')
            ->orderByRaw('addresses.id IS NULL DESC')
            ->orderBy('addresses.created_at')
            ->orderBy('addresses.id')
            ->orderBy('guests.created_at')
            ->orderBy('guests.id');

        $total = (clone $guestQuery)->reorder()->count();

        $guests = $guestQuery
            ->with(['address', 'companion'])
            ->skip($first)
            ->take($rowsPerPage)
            ->get();

        $data = $guests
            ->groupBy(fn (Guest $guest) => $guest->address_id ?? 'without_address')
            ->map(function (Collection $guests, string $addressId): Address {
                if ($addressId === 'without_address') {
                    return $this->makeAddressWithoutGuests($guests);
                }

                $address = $guests->first()->address;
                $address->setRelation('guests', $guests->values());

                return $address;
            })
            ->values();

        return [
            'data' => $data,
            'total' => $total,
            'guest_stats' => $this->getWeddingGuestStats($weddingId),
        ];
    }

    /**
     * @param  Collection<int, Guest>  $guests
     */
    private function makeAddressWithoutGuests(Collection $guests): Address
    {
        $addressWithoutGuests = new Address;
        $addressWithoutGuests->setAttribute('city', 'Brak adresu');
        $addressWithoutGuests->setAttribute('empty_address', true);
        $addressWithoutGuests->setRelation('guests', $guests->values());

        return $addressWithoutGuests;
    }

    /**
     * @return array{data: Collection<int, Guest>, total: int, guest_stats: GuestStatsDTO}
     */
    public function guestsTable(ListGuestsFormRequest $request): array
    {
        [$first, $rowsPerPage, $weddingId, $searchValue] = $this->tableContext($request);

        $query = $this->applyGuestFilters(Guest::query(), $weddingId, $searchValue);

        $total = $query->count();

        $data = $query->with(['address', 'companion'])
            ->orderByRaw('LOWER(surname) ASC, surname ASC')
            ->orderByRaw('LOWER(name) ASC, name ASC')
            ->skip($first)
            ->take($rowsPerPage)
            ->get();

        return ['data' => $data, 'total' => $total, 'guest_stats' => $this->getWeddingGuestStats($weddingId)];
    }

    /**
     * @return array{0: int, 1: int, 2: ?string, 3: string}
     */
    private function tableContext(ListGuestsFormRequest $request): array
    {
        return [
            $request->integer('first', 0),
            $request->integer('rowsPerPage', 15),
            Wedding::selectedWeddingId(),
            $request->string('searchValue')->toString(),
        ];
    }

    /**
     * @param  Builder<Guest>  $query
     * @return Builder<Guest>
     */
    private function applyGuestFilters(Builder $query, ?string $weddingId, string $searchValue): Builder
    {
        $query
            ->where('wedding_id', $weddingId)
            ->whereNull('main_guest_id');

        if (filled($searchValue)) {
            $query->tableSearch($searchValue);
        }

        return $query;
    }

    public function getWeddingGuestStats(?string $weddingId = null): GuestStatsDTO
    {
        $weddingId ??= Wedding::selectedWeddingId();

        $row = Guest::query()
            ->where('wedding_id', $weddingId)
            ->selectRaw('COUNT(*) as all_guests')
            ->selectRaw('COUNT(CASE WHEN invitation_prepared THEN 1 END) as count_invitation_prepared')
            ->selectRaw('COUNT(CASE WHEN invitation_delivered THEN 1 END) as count_invitation_delivered')
            ->selectRaw('COUNT(CASE WHEN confirmed_attendance THEN 1 END) as count_confirmed_attendance')
            ->selectRaw('COUNT(CASE WHEN child THEN 1 END) as count_children')
            ->first();

        return GuestStatsDTO::fromRow($row);
    }

    public function switchGuestToggle(Guest $guest, GuestToggleField $field, bool $value): Guest
    {
        $guest->fill([$field->value => $value]);
        $guest->save();

        return $guest->refresh();
    }
}
