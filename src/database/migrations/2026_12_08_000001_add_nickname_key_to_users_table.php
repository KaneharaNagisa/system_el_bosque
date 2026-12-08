<?php

use App\Support\NicknameNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nickname_key', 100)->nullable()->after('nickname');
        });

        DB::table('users')
            ->whereNotNull('nickname')
            ->orderBy('id')
            ->chunkById(100, function ($users) {
                foreach ($users as $user) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update([
                            'nickname_key' => NicknameNormalizer::forComparison($user->nickname),
                        ]);
                }
            });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('nickname_key');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['nickname_key']);
            $table->dropColumn('nickname_key');
        });
    }
};
