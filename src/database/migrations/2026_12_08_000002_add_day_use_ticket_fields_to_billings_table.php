<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('billing_type', 20)->default('lodging')->after('billing_code');
            $table->unsignedInteger('ticket_count')->nullable()->after('amount');
            $table->date('purchase_date')->nullable()->after('ticket_count');
            $table->unsignedBigInteger('reservation_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('billings')->whereNull('reservation_id')->delete();

        Schema::table('billings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['billing_type', 'ticket_count', 'purchase_date']);
            $table->unsignedBigInteger('reservation_id')->nullable(false)->change();
        });
    }
};
