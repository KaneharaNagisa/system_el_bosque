<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DayUseSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DayUseSettingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/DayUseSetting', [
            'setting' => DayUseSetting::current()->toFrontend(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'morning_ticket_count' => ['required', 'integer', 'min:1'],
            'afternoon_ticket_count' => ['required', 'integer', 'min:1'],
            'full_day_ticket_count' => ['required', 'integer', 'min:1'],
            'ticket_unit_price' => ['required', 'integer', 'min:0', 'max:10000000'],
            'winter_start_month' => ['required', 'integer', 'between:1,12'],
            'winter_end_month' => ['required', 'integer', 'between:1,12'],
        ], [
            'winter_start_month.required' => '冬季休業開始月を選択してください。',
            'winter_start_month.integer' => '冬季休業開始月を正しく選択してください。',
            'winter_start_month.between' => '冬季休業開始月は1月から12月の間で選択してください。',
            'winter_end_month.required' => '冬季休業終了月を選択してください。',
            'winter_end_month.integer' => '冬季休業終了月を正しく選択してください。',
            'winter_end_month.between' => '冬季休業終了月は1月から12月の間で選択してください。',
        ]);

        DayUseSetting::current()->update($validated);

        return back()->with('message', '時間貸しの料金・営業設定を更新しました');
    }
}
