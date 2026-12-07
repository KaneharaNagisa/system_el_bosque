<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('day_use_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('morning_rate')->default(2000);
            $table->unsignedInteger('afternoon_rate')->default(2000);
            $table->unsignedInteger('full_day_rate')->default(4000);
            $table->unsignedInteger('ticket_unit_price')->default(2000);
            $table->timestamps();
        });

        Schema::create('day_use_reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reservation_code')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_name');
            $table->string('guest_phone')->nullable();
            $table->date('use_date');
            $table->string('plan', 20);
            $table->string('status', 20)->default('confirmed');
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['use_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('day_use_reservations');
        Schema::dropIfExists('day_use_settings');
    }
};
