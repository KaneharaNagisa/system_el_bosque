<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Maintenance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MaintenanceController extends Controller
{
    public function index(): Response
    {
        $lineUrl = "https://lin.ee/TONhASj";
        $maintenance = Maintenance::first();

        if (!$maintenance) {
            $maintenance = Maintenance::create([
                'is_active' => false,
                'maintenance_type' => 'ongoing',
                'start_time' => null,
                'end_time' => null,
                'reason' => '',
                'message' => '',
                'scope' => 'all',
                'line_official_account' => $lineUrl,
                'alert_level' => 'warning',
            ]);
        }

        $data = [
            'id' => $maintenance->id,
            'isActive' => $maintenance->is_active,
            'maintenanceType' => $maintenance->maintenance_type ?? 'ongoing',
            'startTime' => $maintenance->start_time?->format('Y-m-d\TH:i') ?? '',
            'endTime' => $maintenance->end_time?->format('Y-m-d\TH:i') ?? '',
            'reason' => $maintenance->reason ?? '',
            'message' => $maintenance->message ?? '',
            'scope' => $maintenance->scope ?? 'all',
            'createdAt' => $maintenance->created_at?->format('Y-m-d H:i'),
            'updatedAt' => $maintenance->updated_at?->format('Y-m-d H:i'),
        ];

        return Inertia::render('Admin/Maintenance', compact('data'));
    }

    public function update(Request $request): RedirectResponse
    {
        $lineUrl = "https://lin.ee/TONhASj";

        $request->validate([
            'is_active' => ['required', 'boolean'],
            'maintenance_type' => ['required', 'in:scheduled,ongoing'],
            'start_time' => ['nullable', 'date_format:Y-m-d\TH:i', 'required_if:maintenance_type,scheduled'],
            'end_time' => ['nullable', 'date_format:Y-m-d\TH:i', 'required_if:maintenance_type,scheduled', 'after:start_time'],
            'reason' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:1000'],
            'scope' => ['required', 'in:all,accommodation,dayuse'],
        ], [
            'is_active.required' => 'メンテナンスモードを選択してください。',
            'is_active.boolean' => 'メンテナンスモードの値が正しくありません。',
            'maintenance_type.required' => 'メンテナンスタイプを選択してください。',
            'maintenance_type.in' => 'メンテナンスタイプの選択内容が正しくありません。',
            'start_time.date_format' => 'メンテナンス開始時刻はY-m-d H:i形式で入力してください。',
            'start_time.required_if' => 'スケジュール済みメンテナンスの場合は開始時刻を入力してください。',
            'end_time.date_format' => 'メンテナンス終了時刻はY-m-d H:i形式で入力してください。',
            'end_time.required_if' => 'スケジュール済みメンテナンスの場合は終了時刻を入力してください。',
            'end_time.after' => 'メンテナンス終了時刻は開始時刻より後の時刻を入力してください。',
            'reason.string' => 'メンテナンス理由は文字で入力してください。',
            'reason.max' => 'メンテナンス理由は255文字以内で入力してください。',
            'message.required' => 'メッセージを入力してください。',
            'message.string' => 'メッセージは文字で入力してください。',
            'message.max' => 'メッセージは1000文字以内で入力してください。',
            'scope.required' => '対象スコープを選択してください。',
            'scope.in' => '対象スコープの選択内容が正しくありません。',
        ]);

        $maintenance = Maintenance::first() ?? new Maintenance();

        $maintenance->update([
            'is_active' => $request->boolean('is_active'),
            'maintenance_type' => $request->input('maintenance_type'),
            'start_time' => $request->input('maintenance_type') === 'scheduled' ? $request->input('start_time') : null,
            'end_time' => $request->input('maintenance_type') === 'scheduled' ? $request->input('end_time') : null,
            'reason' => $request->input('reason'),
            'message' => $request->input('message'),
            'scope' => $request->input('scope'),
            'line_official_account' => $lineUrl,
            'alert_level' => 'warning',
        ]);

        return back()->with('message', 'メンテナンス設定を更新しました');
    }
}

