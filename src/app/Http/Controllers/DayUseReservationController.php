<?php

namespace App\Http\Controllers;

use App\Models\DayUseReservation;
use App\Models\DayUseSetting;
use App\Models\Reservation;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class DayUseReservationController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'plan' => ['required', 'in:morning,afternoon,full_day'],
        ]);
        $useDate = today()->toDateString();
        $setting = DayUseSetting::current();

        if ($setting->isWinterMonth(today()->month)) {
            throw ValidationException::withMessages([
                'plan' => '冬季休業期間のため予約できません。',
            ]);
        }

        $reservation = DB::transaction(function () use ($request, $validated, $useDate) {
            DayUseReservation::query()->lockForUpdate()->get();
            Reservation::query()->lockForUpdate()->get();

            $existing = DayUseReservation::query()
                ->where('user_id', $request->user()->id)
                ->whereDate('use_date', $useDate)
                ->where('plan', $validated['plan'])
                ->whereIn('status', ['pending', 'confirmed'])
                ->first();

            if ($existing) {
                return $existing;
            }

            $hasLodgingReservation = Reservation::query()
                ->whereIn('status', ['pending', 'confirmed'])
                ->whereDate('check_in', '<=', $useDate)
                ->whereDate('check_out', '>', $useDate)
                ->exists();
            $hasDayUseReservation = DayUseReservation::query()
                ->whereDate('use_date', $useDate)
                ->whereIn('status', ['pending', 'confirmed'])
                ->exists();

            if ($hasLodgingReservation || $hasDayUseReservation) {
                throw ValidationException::withMessages([
                    'plan' => '本日は既に予約が入っているため、時間貸しを予約できません。',
                ]);
            }

            return DayUseReservation::create([
                'reservation_code' => 'DAY-'.strtoupper(Str::random(8)),
                'user_id' => $request->user()->id,
                'guest_name' => $request->user()->nickname ?: $request->user()->email,
                'guest_phone' => $request->user()->phone,
                'use_date' => $useDate,
                'plan' => $validated['plan'],
                'status' => 'pending',
            ]);
        });

        if (! $reservation->google_calendar_event_id) {
            try {
                app(GoogleCalendarSyncService::class)->createDayUseReservationEvent($reservation);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return redirect('/dayuse/mypage')
            ->with('message', "時間貸し予約を受け付けました。予約番号: {$reservation->reservation_code}");
    }
}
