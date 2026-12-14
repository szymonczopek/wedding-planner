<?php

namespace App\Services\Guest;

use App\DTO\Address\CreateAddressDTO;
use App\DTO\Guest\CreateGuestDTO;
use App\DTO\Guest\GuestStatsDTO;
use App\DTO\Guest\UpdateGuestDTO;
use App\Http\Requests\Guest\CreateGuestFormRequest;
use App\Http\Requests\Guest\ListGuestsFormRequest;
use App\Http\Requests\Guest\UpdateGuestFormRequest;
use App\Models\Address;
use App\Models\Guest;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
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

        $query = Address::query()
            ->whereHas('guests', fn (Builder $q) => $this->applyGuestFilters($q, $weddingId, $searchValue))
            ->oldest();

        $addressTotal = $query->count();

        $addressWithoutGuests = $this->loadGuestsWithoutAddress($searchValue, $weddingId);
        $hasWithoutAddress = $addressWithoutGuests->guests->isNotEmpty();
        $includeWithoutAddress = $hasWithoutAddress && $first === 0;

        $data = $query->with(['guests' => function (Relation $q) use ($weddingId, $searchValue) {
            /** @var Builder<Guest> $guestQuery */
            $guestQuery = $q->getQuery();

            $this->applyGuestFilters($guestQuery, $weddingId, $searchValue)
                ->with('companion')
                ->oldest();
        }])
            ->skip($hasWithoutAddress ? max(0, $first - 1) : $first)
            ->take($includeWithoutAddress ? max(0, $rowsPerPage - 1) : $rowsPerPage)
            ->get();

        if ($includeWithoutAddress) {
            $data->prepend($addressWithoutGuests);
        }

        return [
            'data' => $data,
            'total' => $addressTotal + ($hasWithoutAddress ? 1 : 0),
            'guest_stats' => $this->getWeddingGuestStats($weddingId),
        ];
    }

    private function loadGuestsWithoutAddress(string $searchValue, string $weddingId): Address
    {
        $guestsWithoutAddress = Guest::query()
            ->where('wedding_id', $weddingId)
            ->whereNull(['address_id', 'main_guest_id'])->with('companion')
            ->tableSearch($searchValue)
            ->oldest()
            ->get();

        $addressWithoutGuests = new Address;
        $addressWithoutGuests->setAttribute('city', 'Brak adresu');
        $addressWithoutGuests->setAttribute('empty_address', true);
        $addressWithoutGuests->setRelation('guests', $guestsWithoutAddress);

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
            ->oldest()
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
            ->first();

        return GuestStatsDTO::fromRow($row);
    }
}
