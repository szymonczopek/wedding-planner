<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->index(['wedding_id', 'main_guest_id']);
            $table->index('address_id');
        });
    }

    public function down(): void
    {
    }
};
