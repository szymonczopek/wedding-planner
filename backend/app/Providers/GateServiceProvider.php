<?php

namespace App\Providers;

use App\Models\Guest;
use App\Policies\GuestPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class GateServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Guest::class, GuestPolicy::class);
    }
}
