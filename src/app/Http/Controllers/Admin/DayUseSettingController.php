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
        ]);

        DayUseSetting::current()->update($validated);

        return back()->with('message', '時間貸しの回数券設定を更新しました');
    }
}
