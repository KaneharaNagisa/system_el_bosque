<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('lodging_usage_count')->default(0);
            $table->unsignedInteger('day_use_usage_count')->default(0);
        });

        Schema::table('news', function (Blueprint $table) {
            $table->boolean('is_day_use_target')->default(false)->after('target');
        });
    }

    public function down(): void
    {
        Schema::table('news', function (Blueprint $table) {
            $table->dropColumn('is_day_use_target');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['lodging_usage_count', 'day_use_usage_count']);
        });
    }
};
