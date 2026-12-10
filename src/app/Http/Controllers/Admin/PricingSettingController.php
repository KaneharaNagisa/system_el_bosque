<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PricingSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PricingSettingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/PricingSetting', [
            'pricingSetting' => PricingSetting::current()->toFrontend(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'base_rate' => ['required', 'integer', 'min:0', 'max:10000000'],
            'additional_guest_rate' => ['required', 'integer', 'min:0', 'max:10000000'],
            'weekday_rate' => ['required', 'integer', 'min:0', 'max:10000000'],
            'holiday_rate' => ['required', 'integer', 'min:0', 'max:10000000'],
            'check_in_time' => ['required', 'date_format:H:i'],
            'check_out_time' => ['required', 'date_format:H:i'],
            'period_rates' => ['array', 'max:50'],
            'period_rates.*.name' => ['required', 'string', 'max:100'],
            'period_rates.*.start' => ['required', 'date_format:m-d'],
            'period_rates.*.end' => ['required', 'date_format:m-d'],
            'period_rates.*.rate' => ['required', 'integer', 'min:0', 'max:10000000'],
        ], [
            'base_rate.required' => '基本料金を入力してください。',
            'base_rate.integer' => '基本料金は整数で入力してください。',
            'base_rate.min' => '基本料金は0以上を入力してください。',
            'base_rate.max' => '基本料金は10000000以下を入力してください。',
            'additional_guest_rate.required' => '追加ゲスト料金を入力してください。',
            'additional_guest_rate.integer' => '追加ゲスト料金は整数で入力してください。',
            'additional_guest_rate.min' => '追加ゲスト料金は0以上を入力してください。',
            'additional_guest_rate.max' => '追加ゲスト料金は10000000以下を入力してください。',
            'weekday_rate.required' => '平日割引率を入力してください。',
            'weekday_rate.integer' => '平日割引率は整数で入力してください。',
            'weekday_rate.min' => '平日割引率は0以上を入力してください。',
            'weekday_rate.max' => '平日割引率は10000000以下を入力してください。',
            'holiday_rate.required' => '休日割増率を入力してください。',
            'holiday_rate.integer' => '休日割増率は整数で入力してください。',
            'holiday_rate.min' => '休日割増率は0以上を入力してください。',
            'holiday_rate.max' => '休日割増率は10000000以下を入力してください。',
            'check_in_time.required' => 'チェックイン時間を入力してください。',
            'check_in_time.date_format' => 'チェックイン時間はH:i形式で入力してください。',
            'check_out_time.required' => 'チェックアウト時間を入力してください。',
            'check_out_time.date_format' => 'チェックアウト時間はH:i形式で入力してください。',
            'period_rates.array' => '期間別料金は配列で入力してください。',
            'period_rates.max' => '期間別料金は50個までで入力してください。',
            'period_rates.*.name.required' => '期間別料金の名前を入力してください。',
            'period_rates.*.name.string' => '期間別料金の名前は文字で入力してください。',
            'period_rates.*.name.max' => '期間別料金の名前は100文字以内で入力してください。',
            'period_rates.*.start.required' => '期間別料金の開始月日を入力してください。',
            'period_rates.*.start.date_format' => '期間別料金の開始月日はm-d形式で入力してください。',
            'period_rates.*.end.required' => '期間別料金の終了月日を入力してください。',
            'period_rates.*.end.date_format' => '期間別料金の終了月日はm-d形式で入力してください。',
            'period_rates.*.rate.required' => '期間別料金を入力してください。',
            'period_rates.*.rate.integer' => '期間別料金は整数で入力してください。',
            'period_rates.*.rate.min' => '期間別料金は0以上を入力してください。',
            'period_rates.*.rate.max' => '期間別料金は10000000以下を入力してください。',
        ]);

        PricingSetting::current()->update($validated);

        return back()->with('message', '料金設定を更新しました');
    }
}
