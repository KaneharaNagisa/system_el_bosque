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
            'termsAccepted' => ['accepted'],
        ], [
            'termsAccepted.accepted' => '時間貸し利用規約に同意してください。',
        ]);
        $useDate = today()->toDateString();
        $setting = DayUseSetting::current();
        $japanNow = now('Asia/Tokyo');

        if ($setting->isWinterMonth(today()->month)) {
            throw ValidationException::withMessages([
                'plan' => '冬季休業期間のため予約できません。',
            ]);
        }

        if ($japanNow->gte(today('Asia/Tokyo')->setTime(13, 0))) {
            throw ValidationException::withMessages([
                'plan' => '午後13:00を過ぎているため、本日の時間貸し予約はできません。',
            ]);
        }

        if (in_array($validated['plan'], ['morning', 'full_day'], true)
            && $japanNow->gte(today('Asia/Tokyo')->setTime(9, 0))) {
            throw ValidationException::withMessages([
                'plan' => '午前9:00を過ぎているため、午前・1日プランは予約できません。',
            ]);
        }

        $reservation = DB::transaction(function () use ($request, $validated, $useDate) {
            Reservation::lockBooking();
            DayUseReservation::query()->lockForUpdate()->get();
            Reservation::query()->lockForUpdate()->get();

            $existing = DayUseReservation::query()
                ->where('user_id', $request->user()->id)
                ->whereDate('use_date', $useDate)
                ->where('plan', $validated['plan'])
                ->where('status', 'confirmed')
                ->first();

            if ($existing) {
                return $existing;
            }

            $hasLodgingReservation = Reservation::query()
                ->blocking()
                ->whereDate('check_in', '<=', $useDate)
                ->whereDate('check_out', '>=', $useDate)
                ->exists();
            $hasDayUseReservation = DayUseReservation::query()
                ->whereDate('use_date', $useDate)
                ->where('status', 'confirmed')
                ->exists();

            if ($hasLodgingReservation || Reservation::hasCleaningHoldBetween(today(), today()) || $hasDayUseReservation) {
                throw ValidationException::withMessages([
                    'plan' => '本日は既に予約が入っているため、時間貸しを予約できません。',
                ]);
            }

            $cancelledMorningToday = DayUseReservation::query()
                ->whereDate('use_date', $useDate)
                ->where('status', 'cancelled')
                ->where('plan', 'morning')
                ->exists();

            $hasCancelledToday = DayUseReservation::query()
                ->whereDate('use_date', $useDate)
                ->where('status', 'cancelled')
                ->exists();

            if ($hasCancelledToday && now('Asia/Tokyo')->gte(today('Asia/Tokyo')->setTime(13, 0))) {
                throw ValidationException::withMessages([
                    'plan' => '午後13:00を過ぎているため、本日の予約はできません。',
                ]);
            }

            if ($cancelledMorningToday && $validated['plan'] !== 'afternoon') {
                throw ValidationException::withMessages([
                    'plan' => '午前予約のキャンセル後は午後プランのみ予約できます。',
                ]);
            }

            return DayUseReservation::create([
                'reservation_code' => 'DAY-'.strtoupper(Str::random(8)),
                'user_id' => $request->user()->id,
                'guest_name' => $request->user()->nickname ?: $request->user()->email,
                'guest_phone' => $request->user()->phone,
                'use_date' => $useDate,
                'plan' => $validated['plan'],
                'status' => 'confirmed',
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
            ->with('message', "時間貸し予約を確定しました。予約番号: {$reservation->reservation_code}");
    }

    public function cancel(Request $request, DayUseReservation $reservation): RedirectResponse
    {
        abort_unless($reservation->user_id === $request->user()->id, 403);
        abort_unless($reservation->status === 'confirmed', 422, 'キャンセル対象の予約ではありません。');

        if (now()->gt($reservation->created_at->copy()->addHours(2))) {
            throw ValidationException::withMessages([
                'cancel' => '予約確定から2時間を超えているため、キャンセルできません。料金が発生します。',
            ]);
        }

        try {
            app(GoogleCalendarSyncService::class)->deleteDayUseReservationEvent($reservation);
        } catch (Throwable $exception) {
            report($exception);
        }

        $reservation->update(['status' => 'cancelled']);

        $message = match (true) {
            $reservation->plan === 'morning' && now()->lt(today()->setTime(13, 0)) => '予約をキャンセルしました。13:00前のため、午後枠を再度予約できます。',
            now()->gte(today()->setTime(13, 0)) => '予約をキャンセルしました。本日は13:00を過ぎているため、新規予約はできません。',
            default => '予約をキャンセルしました。時間貸しトップで最新の空き枠をご確認ください。',
        };

        return redirect('/dayuse/mypage')->with('message', $message);
    }
}
