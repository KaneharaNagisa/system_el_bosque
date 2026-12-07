<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('day_use_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('winter_start_month')->default(12)->after('ticket_unit_price');
            $table->unsignedTinyInteger('winter_end_month')->default(3)->after('winter_start_month');
        });
    }

    public function down(): void
    {
        Schema::table('day_use_settings', function (Blueprint $table) {
            $table->dropColumn(['winter_start_month', 'winter_end_month']);
        });
    }
};
