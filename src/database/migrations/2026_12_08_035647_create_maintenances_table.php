<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('maintenances', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(false)->comment('メンテナンスフラグ');
            $table->enum('maintenance_type', ['scheduled', 'ongoing'])->default('scheduled')->comment('メンテナンスタイプ: scheduled=期間指定, ongoing=常時');
            $table->dateTime('start_time')->nullable()->comment('メンテナンス開始日時（scheduledの場合）');
            $table->dateTime('end_time')->nullable()->comment('メンテナンス終了日時（scheduledの場合）');
            $table->string('reason', 255)->nullable()->comment('メンテナンス理由');
            $table->text('message')->nullable()->comment('表示する文言');
            $table->enum('scope', ['all', 'accommodation', 'dayuse'])->default('all')->comment('影響範囲: all=全体, accommodation=宿泊のみ, dayuse=時間貸しのみ');
            $table->string('line_official_account', 255)->nullable()->comment('LINE公式アカウントURL');
            $table->enum('alert_level', ['info', 'warning', 'error'])->default('warning')->comment('警告レベル: info=通知, warning=警告, error=エラー');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('maintenances');
    }
};
