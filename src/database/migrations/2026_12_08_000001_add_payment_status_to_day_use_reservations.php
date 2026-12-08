<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('day_use_reservations', function (Blueprint $table) {
            $table->string('payment_status', 20)->default('unpaid')->after('status');
        });

        DB::table('day_use_reservations')
            ->where('status', 'completed')
            ->update(['status' => 'confirmed']);
    }

    public function down(): void
    {
        Schema::table('day_use_reservations', function (Blueprint $table) {
            $table->dropColumn('payment_status');
        });
    }
};
