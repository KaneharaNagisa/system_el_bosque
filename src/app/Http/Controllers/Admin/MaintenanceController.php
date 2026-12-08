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
                'line_official_account' => '',
                'alert_level' => 'info',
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
            'lineOfficialAccount' => $maintenance->line_official_account ?? '',
            'alertLevel' => $maintenance->alert_level ?? 'info',
            'createdAt' => $maintenance->created_at?->format('Y-m-d H:i'),
            'updatedAt' => $maintenance->updated_at?->format('Y-m-d H:i'),
        ];

        return Inertia::render('Admin/Maintenance', compact('data'));
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'is_active' => ['required', 'boolean'],
            'maintenance_type' => ['required', 'in:scheduled,ongoing'],
            'start_time' => ['nullable', 'date_format:Y-m-d\TH:i', 'required_if:maintenance_type,scheduled'],
            'end_time' => ['nullable', 'date_format:Y-m-d\TH:i', 'required_if:maintenance_type,scheduled', 'after:start_time'],
            'reason' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:1000'],
            'scope' => ['required', 'in:all,accommodation,dayuse'],
            'line_official_account' => ['nullable', 'url', 'max:255'],
            'alert_level' => ['required', 'in:info,warning,error'],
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
            'line_official_account' => $request->input('line_official_account'),
            'alert_level' => $request->input('alert_level'),
        ]);

        return back()->with('message', 'メンテナンス設定を更新しました');
    }
}

