<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Availability;
use App\Models\DayUseReservation;
use App\Models\Reservation;
use App\Services\GoogleCalendarSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AvailabilityController extends Controller
{
    public function index(GoogleCalendarSyncService $calendar): Response
    {
        $availabilities = Availability::orderBy('date')
            ->get()
            ->mapWithKeys(fn ($a) => [
                $a->date->format('Y-m-d') => $a->status,
            ]);

        Reservation::activeCleaningHoldDates()->each(function (string $date) use ($availabilities) {
            if (! isset($availabilities[$date]) || $availabilities[$date] === 'available') {
                $availabilities[$date] = 'cleaning';
            }
        });

        $bookedReservations = Reservation::with('user')
            ->blocking()
            ->get()
            ->flatMap(
                fn ($r) => collect(range(0, $r->check_in->diffInDays($r->check_out)))
                    ->map(fn ($i) => [
                        'date' => $r->check_in->copy()->addDays($i)->format('Y-m-d'),
                        'info' => [
                            'id' => 'RSV-'.str_pad($r->id, 3, '0', STR_PAD_LEFT),
                            'guestName' => $r->user->name,
                            'guestCount' => $r->guests,
                            'checkIn' => $r->check_in->format('Y-m-d'),
                            'checkOut' => $r->check_out->format('Y-m-d'),
                            'phone' => $r->user->phone,
                            'status' => $r->status,
                            'reservationType' => 'lodging',
                            'databaseId' => $r->id,
                        ],
                    ])
            )
            ->mapWithKeys(fn ($item) => [$item['date'] => $item['info']]);

        DayUseReservation::with('user')
            ->where('status', 'confirmed')
            ->get()
            ->each(function (DayUseReservation $reservation) use ($bookedReservations) {
                $bookedReservations[$reservation->use_date->toDateString()] = [
                    'id' => $reservation->reservation_code,
                    'guestName' => $reservation->guest_name,
                    'guestCount' => 0,
                    'checkIn' => $reservation->use_date->toDateString(),
                    'checkOut' => $reservation->use_date->toDateString(),
                    'phone' => $reservation->guest_phone,
                    'status' => $reservation->status,
                    'reservationType' => 'dayuse',
                    'databaseId' => $reservation->id,
                ];
            });

        [$start, $end] = $calendar->defaultSyncPeriod();

        return Inertia::render('Admin/Availability', [
            'availabilities' => $availabilities,
            'bookedReservations' => $bookedReservations,
            'syncPeriod' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'date' => ['required', 'date'],
            'status' => ['required', 'in:available,booked,cleaning,closed,offseason,manual_blocked'],
        ], [
            'date.required' => '日付を入力してください。',
            'date.date' => '日付は有効な日付を入力してください。',
            'status.required' => 'ステータスを選択してください。',
            'status.in' => 'ステータスの選択内容が正しくありません。',
        ]);

        DB::transaction(function () use ($request) {
            Reservation::lockBooking();
            Availability::updateOrCreate(
                ['date' => $request->date],
                [
                    'status' => $request->status,
                    'source' => null,
                    'google_cleaning_backup' => null,
                ]
            );
        });

        return back()->with('message', '予約枠を更新しました');
    }

    public function syncGoogleCalendar(Request $request, GoogleCalendarSyncService $calendar): RedirectResponse
    {
        $validated = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
        ], [
            'start.required' => '開始日を入力してください。',
            'start.date' => '開始日は有効な日付を入力してください。',
            'end.required' => '終了日を入力してください。',
            'end.date' => '終了日は有効な日付を入力してください。',
            'end.after_or_equal' => '終了日は開始日以降の日付を入力してください。',
        ]);

        $timezone = config('services.google_calendar.timezone') ?: 'Asia/Tokyo';
        try {
            $count = $calendar->sync(
                CarbonImmutable::parse($validated['start'], $timezone),
                CarbonImmutable::parse($validated['end'], $timezone),
            );

            $conflictedDates = $calendar->lastConflictDates();
            if (! empty($conflictedDates)) {
                return back()->with('warning', 'Googleカレンダーの予定が既存予約と重複しています: '.implode(', ', $conflictedDates).'。管理者へ通知しました。')->with('message', "Googleカレンダーを同期し、{$count}日を確認しました");
            }
        } catch (Throwable $exception) {
            Log::error('Google Calendar sync failed', ['exception' => $exception]);

            return back()->withErrors([
                'googleCalendar' => 'Googleカレンダーを同期できませんでした。連携設定と通信状況を確認してください。',
            ]);
        }

        return back()->with('message', "Googleカレンダーを同期し、{$count}日を確認しました");
    }
}
