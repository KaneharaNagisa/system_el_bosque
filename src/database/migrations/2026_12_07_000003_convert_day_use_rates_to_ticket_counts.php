<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('day_use_settings', function (Blueprint $table) {
            $table->unsignedInteger('morning_ticket_count')->default(1)->after('id');
            $table->unsignedInteger('afternoon_ticket_count')->default(1)->after('morning_ticket_count');
            $table->unsignedInteger('full_day_ticket_count')->default(2)->after('afternoon_ticket_count');
        });

        DB::table('day_use_settings')
            ->get()
            ->each(function (object $setting): void {
                $ticketUnitPrice = (int) $setting->ticket_unit_price;
                $ticketCount = static fn(int $rate): int => $ticketUnitPrice > 0
                    ? max(1, (int) round($rate / $ticketUnitPrice))
                    : 1;

                DB::table('day_use_settings')
                    ->where('id', $setting->id)
                    ->update([
                        'morning_ticket_count' => $ticketCount((int) $setting->morning_rate),
                        'afternoon_ticket_count' => $ticketCount((int) $setting->afternoon_rate),
                        'full_day_ticket_count' => $ticketCount((int) $setting->full_day_rate),
                    ]);
            });

        Schema::table('day_use_settings', function (Blueprint $table) {
            $table->dropColumn(['morning_rate', 'afternoon_rate', 'full_day_rate']);
        });
    }

    public function down(): void
    {
        Schema::table('day_use_settings', function (Blueprint $table) {
            $table->unsignedInteger('morning_rate')->default(2000)->after('id');
            $table->unsignedInteger('afternoon_rate')->default(2000)->after('morning_rate');
            $table->unsignedInteger('full_day_rate')->default(4000)->after('afternoon_rate');
        });

        DB::table('day_use_settings')
            ->get()
            ->each(function (object $setting): void {
                $ticketUnitPrice = (int) $setting->ticket_unit_price;

                DB::table('day_use_settings')
                    ->where('id', $setting->id)
                    ->update([
                        'morning_rate' => (int) $setting->morning_ticket_count * $ticketUnitPrice,
                        'afternoon_rate' => (int) $setting->afternoon_ticket_count * $ticketUnitPrice,
                        'full_day_rate' => (int) $setting->full_day_ticket_count * $ticketUnitPrice,
                    ]);
            });

        Schema::table('day_use_settings', function (Blueprint $table) {
            $table->dropColumn([
                'morning_ticket_count',
                'afternoon_ticket_count',
                'full_day_ticket_count',
            ]);
        });
    }
};
