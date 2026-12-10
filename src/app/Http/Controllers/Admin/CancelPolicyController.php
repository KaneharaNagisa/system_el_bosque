<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CancelPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CancelPolicyController extends Controller
{
    public function index(): Response
    {
        $policies = CancelPolicy::orderByDesc('days_before')
            ->get()
            ->map(fn($p) => [
                'id'          => 'CP-' . str_pad($p->id, 3, '0', STR_PAD_LEFT),
                'dbId'        => $p->id,
                'daysBefore'  => $p->days_before,
                'label'       => $p->label,
                'chargeRate'  => $p->charge_rate,
                'description' => $p->description,
            ]);

        return Inertia::render('Admin/CancelPolicy', compact('policies'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'daysBefore'  => ['required', 'integer', 'min:0'],
            'label'       => ['required', 'string', 'max:255'],
            'chargeRate'  => ['required', 'integer', 'min:0', 'max:100'],
            'description' => ['required', 'string', 'max:255'],
        ], [
            'daysBefore.required' => 'キャンセル期限日数を入力してください。',
            'daysBefore.integer' => 'キャンセル期限日数は整数で入力してください。',
            'daysBefore.min' => 'キャンセル期限日数は0以上を入力してください。',
            'label.required' => 'ラベルを入力してください。',
            'label.string' => 'ラベルは文字で入力してください。',
            'label.max' => 'ラベルは255文字以内で入力してください。',
            'chargeRate.required' => 'キャンセル料率を入力してください。',
            'chargeRate.integer' => 'キャンセル料率は整数で入力してください。',
            'chargeRate.min' => 'キャンセル料率は0以上を入力してください。',
            'chargeRate.max' => 'キャンセル料率は100以下を入力してください。',
            'description.required' => '説明を入力してください。',
            'description.string' => '説明は文字で入力してください。',
            'description.max' => '説明は255文字以内で入力してください。',
        ]);

        CancelPolicy::create([
            'days_before'  => $request->daysBefore,
            'label'        => $request->label,
            'charge_rate'  => $request->chargeRate,
            'description'  => $request->description,
        ]);

        return back()->with('message', 'ポリシーを追加しました');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'daysBefore'  => ['required', 'integer', 'min:0'],
            'label'       => ['required', 'string', 'max:255'],
            'chargeRate'  => ['required', 'integer', 'min:0', 'max:100'],
            'description' => ['required', 'string', 'max:255'],
        ], [
            'daysBefore.required' => 'キャンセル期限日数を入力してください。',
            'daysBefore.integer' => 'キャンセル期限日数は整数で入力してください。',
            'daysBefore.min' => 'キャンセル期限日数は0以上を入力してください。',
            'label.required' => 'ラベルを入力してください。',
            'label.string' => 'ラベルは文字で入力してください。',
            'label.max' => 'ラベルは255文字以内で入力してください。',
            'chargeRate.required' => 'キャンセル料率を入力してください。',
            'chargeRate.integer' => 'キャンセル料率は整数で入力してください。',
            'chargeRate.min' => 'キャンセル料率は0以上を入力してください。',
            'chargeRate.max' => 'キャンセル料率は100以下を入力してください。',
            'description.required' => '説明を入力してください。',
            'description.string' => '説明は文字で入力してください。',
            'description.max' => '説明は255文字以内で入力してください。',
        ]);

        CancelPolicy::findOrFail($id)->update([
            'days_before'  => $request->daysBefore,
            'label'        => $request->label,
            'charge_rate'  => $request->chargeRate,
            'description'  => $request->description,
        ]);

        return back()->with('message', 'ポリシーを更新しました');
    }

    public function destroy(int $id): RedirectResponse
    {
        CancelPolicy::findOrFail($id)->delete();

        return back()->with('message', 'ポリシーを削除しました');
    }
}
