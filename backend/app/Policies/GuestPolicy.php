<?php

namespace App\Policies;

use App\Models\Guest;
use App\Models\User;

class GuestPolicy
{
    public function update(User $user, Guest $guest): bool
    {
        return $guest->wedding_id === $user->selectedWeddingId();
    }
}
