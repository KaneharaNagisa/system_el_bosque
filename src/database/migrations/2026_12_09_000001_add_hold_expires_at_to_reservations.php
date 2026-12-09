<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('hold_expires_at')->nullable()->index();
            $table->uuid('hold_token')->nullable();
        });
        Schema::create('reservation_booking_locks', function (Blueprint $table) {
            $table->id();
        });
        DB::table('reservation_booking_locks')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_booking_locks');
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['hold_expires_at', 'hold_token']);
        });
    }
};
