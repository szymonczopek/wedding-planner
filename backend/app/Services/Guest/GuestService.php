<?php

namespace App\Services\Guest;

use App\DTO\Address\CreateAddressDTO;
use App\DTO\Guest\CreateGuestDTO;
use App\Http\Requests\Guest\CreateGuestFormRequest;
use App\Http\Requests\Guest\ListGuestsFormRequest;
use App\Http\Requests\Guest\UpdateGuestFormRequest;
use App\Models\Address;
use App\Models\Guest;
use App\Models\Wedding;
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
        abort_unless($guest->wedding_id === Wedding::selectedWeddingId(), 403);

        $data = $request->validated();

        return DB::transaction(function () use ($guest, $data) {
            $guest->fill(array_intersect_key($data, array_flip([
                'name',
                'surname',
                'acquaintance_type',
                'child',
                'groom_guest',
                'diet',
                'main_guest_id',
            ])));

            if (! empty($data['main_guest_id'])) {
                $mainGuest = Guest::where('wedding_id', Wedding::selectedWeddingId())
                    ->findOrFail($data['main_guest_id']);

                $guest->groom_guest = $mainGuest->groom_guest;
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
     * @return array{data: Collection<int, Address>, total: int}
     */
    public function addressTable(ListGuestsFormRequest $request): array
    {
        $first = $request->integer('first', 0);
        $rowsPerPage = $request->integer('rowsPerPage', 15);
        $weddingId = Wedding::selectedWeddingId();
        $searchValue = $request->string('searchValue')->toString();

        $query = Address::query()
            ->whereHas('guests', fn ($q) => $q
                ->where('wedding_id', $weddingId)
                ->whereNull('main_guest_id')
                ->when(filled($searchValue), function ($q) use ($searchValue) {
                    $q->tableSearch($searchValue);
                }));

        $total = $query->count();

        $data = $query->with(['guests' => fn ($q) => $q
            ->where('wedding_id', $weddingId)
            ->whereNull('main_guest_id')
            ->when(filled($searchValue), function ($q) use ($searchValue) {
                $q->tableSearch($searchValue);
            })
            ->with('companion')
            ->oldest()])
            ->oldest()
            ->skip($first)
            ->take($rowsPerPage)
            ->get();

        return ['data' => $data, 'total' => $total];
    }

    /**
     * @return array{data: Collection<int, Guest>, total: int}
     */
    public function guestsTable(ListGuestsFormRequest $request): array
    {
        $first = $request->integer('first', 0);
        $rowsPerPage = $request->integer('rowsPerPage', 15);
        $weddingId = Wedding::selectedWeddingId();
        $searchValue = $request->string('searchValue')->toString();

        $query = Guest::query()
            ->where('wedding_id', $weddingId)
            ->whereNull('main_guest_id')
            ->when(filled($searchValue), function ($q) use ($searchValue) {
                $q->tableSearch($searchValue);
            });

        $total = $query->count();

        $data = $query->with(['address', 'companion'])
            ->oldest()
            ->skip($first)
            ->take($rowsPerPage)
            ->get();

        return ['data' => $data, 'total' => $total];
    }
}
