<?php

namespace App\Http\Controllers;

use App\Models\Availability;
use App\Models\Billing;
use App\Models\DayUseReservation;
use App\Models\Experience;
use App\Models\PricingSetting;
use App\Models\Reservation;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use Yasumi\Yasumi;

class MemberReservationController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $period = Reservation::bookingPeriod();
        $validated = $request->validate([
            'checkin' => ['required', 'date', 'after_or_equal:'.$period['start'], 'before_or_equal:'.$period['end']],
            'checkout' => ['required', 'date', 'after:checkin', 'before_or_equal:'.$period['end']],
            'guests' => ['required', 'integer', 'min:1', 'max:10'],
            'pets' => ['required', 'in:none,small1,small2,large1,large2'],
            'petDetail' => ['nullable', 'string', 'max:100'],
            'supportPlan' => ['required', 'in:yes,no'],
            'experiences' => ['array'],
            'experiences.*' => ['string', 'max:255'],
            'message' => ['nullable', 'string', 'max:1000'],
        ], [
            'checkin.required' => 'チェックインの日付を入力してください。',
            'checkin.date' => 'チェックインは有効な日付を入力してください。',
            'checkin.after_or_equal' => 'チェックインは翌日以降を選択してください。',
            'checkin.before_or_equal' => 'チェックインは予約受付期間内の日付を選択してください。',
            'checkout.required' => 'チェックアウトの日付を入力してください。',
            'checkout.date' => 'チェックアウトは有効な日付を入力してください。',
            'checkout.after' => 'チェックアウトはチェックインより後の日付を入力してください。',
            'checkout.before_or_equal' => 'チェックアウトは予約受付期間内の日付を選択してください。',
            'guests.required' => 'ゲスト数を入力してください。',
            'guests.integer' => 'ゲスト数は整数で入力してください。',
            'guests.min' => 'ゲスト数は1人以上を入力してください。',
            'guests.max' => 'ゲスト数は10人以下で入力してください。',
            'pets.required' => 'ペット情報を選択してください。',
            'pets.in' => 'ペット情報の選択内容が正しくありません。',
            'petDetail.string' => 'ペット詳細は文字で入力してください。',
            'petDetail.max' => 'ペット詳細は100文字以内で入力してください。',
            'supportPlan.required' => 'サポートプランを選択してください。',
            'supportPlan.in' => 'サポートプランの選択内容が正しくありません。',
            'experiences.array' => '体験オプションは配列で入力してください。',
            'experiences.*.string' => '体験オプションは文字で入力してください。',
            'experiences.*.max' => '体験オプションは255文字以内で入力してください。',
            'message.string' => 'メッセージは文字で入力してください。',
            'message.max' => 'メッセージは1000文字以内で入力してください。',
        ]);

        $checkin = Carbon::parse($validated['checkin']);
        $checkout = Carbon::parse($validated['checkout']);
        $nights = (int) $checkin->diffInDays($checkout);
        $pricingSetting = PricingSetting::current();

        $availabilityByDate = Availability::query()
            ->whereDate('date', '>=', $checkin)
            ->whereDate('date', '<=', $checkout)
            ->get()
            ->keyBy(fn (Availability $availability) => $availability->date->toDateString());

        if (! $this->hasAvailableNights($checkin, $checkout, $availabilityByDate)) {
            throw ValidationException::withMessages([
                'checkin' => '選択された日程は現在予約できません。空き状況を再確認してください。',
            ]);
        }

        $petRates = ['none' => 0, 'small1' => 2500, 'small2' => 4000, 'large1' => 3500, 'large2' => 6000];
        $selectedExperiences = collect($validated['experiences'] ?? [])->unique()->values();
        $experienceRates = Experience::query()
            ->where('is_active', true)
            ->where('requires_reservation', true)
            ->whereIn('name', $selectedExperiences)
            ->get()
            ->keyBy('name');

        if ($experienceRates->count() !== $selectedExperiences->count()) {
            throw ValidationException::withMessages([
                'experiences' => '選択された体験オプションは現在予約できません。',
            ]);
        }

        $unavailableExperience = $experienceRates->first(
            fn (Experience $experience) => ! $this->isExperienceAvailableOn($experience, $checkin)
        );

        if ($unavailableExperience) {
            throw ValidationException::withMessages([
                'experiences' => "{$unavailableExperience->name}は選択された日程では実施していません。",
            ]);
        }

        $experiencesTotal = collect($validated['experiences'] ?? [])->sum(function (string $experience) use ($experienceRates, $validated) {
            $option = $experienceRates->get($experience);

            return $option->price * ($option->pricing_type === 'per_person' ? $validated['guests'] : 1);
        });
        $breakdown = [
            'baseAmount' => $pricingSetting->amountForStay($checkin, $nights),
            'guestExtra' => $pricingSetting->additionalGuestAmount($validated['guests'], $nights),
            'petFee' => $petRates[$validated['pets']] * $nights,
            'supportFee' => $validated['supportPlan'] === 'yes' ? 8000 : 0,
            'transferSurcharge' => $validated['supportPlan'] === 'yes' && $validated['guests'] >= 5 ? 5000 : 0,
            'experiencesTotal' => $experiencesTotal,
            'deposit' => 10000,
        ];
        $amount = array_sum($breakdown);

        $reservation = DB::transaction(function () use ($request, $validated, $amount, $breakdown) {
            Reservation::lockBooking();
            Availability::query()->lockForUpdate()->get();
            DayUseReservation::query()->lockForUpdate()->get();
            Reservation::query()->lockForUpdate()->get();

            $samePendingReservation = Reservation::query()
                ->where('status', 'pending')
                ->whereNotNull('hold_expires_at')
                ->where('hold_expires_at', '>', now())
                ->where('user_id', $request->user()->id)
                ->whereDate('check_in', $validated['checkin'])
                ->whereDate('check_out', $validated['checkout'])
                ->first();
            $checkin = Carbon::parse($validated['checkin']);
            $checkout = Carbon::parse($validated['checkout']);

            if ($this->hasConflictingReservation($checkin, $checkout, $samePendingReservation)
                || $this->hasConflictingCleaningDate(Reservation::cleaningDatesAfterCheckout($checkout), $samePendingReservation)) {
                throw ValidationException::withMessages([
                    'checkin' => '選択された日程は現在予約できません。空き状況を再確認してください。',
                ]);
            }

            $availabilityByDate = Availability::query()
                ->whereDate('date', '>=', $checkin)
                ->whereDate('date', '<=', $checkout)
                ->get()
                ->keyBy(fn (Availability $availability) => $availability->date->toDateString());
            if (! $this->hasAvailableNights($checkin, $checkout, $availabilityByDate)) {
                throw ValidationException::withMessages([
                    'checkin' => '選択された日程は現在予約できません。空き状況を再確認してください。',
                ]);
            }

            $values = [
                'user_id' => $request->user()->id,
                'check_in' => $validated['checkin'],
                'check_out' => $validated['checkout'],
                'guests' => $validated['guests'],
                'has_pet' => $validated['pets'],
                'pet_breed' => collect([$validated['petDetail'] ?? null, $request->input('petDetail2')])->filter()->join(' / ') ?: null,
                'support_fee' => $validated['supportPlan'] === 'yes',
                'experiences' => $validated['experiences'] ?? [],
                'status' => 'pending',
                'hold_token' => (string) Str::uuid(),
                'note' => $validated['message'] ?? null,
            ];
            if ($samePendingReservation) {
                $samePendingReservation->update($values);
                $reservation = $samePendingReservation;
            } else {
                $reservation = Reservation::create($values + [
                    'reservation_code' => 'RSV-'.Str::upper(Str::random(8)),
                    'hold_expires_at' => now()->addMinutes(30),
                ]);
            }

            Billing::updateOrCreate(['reservation_id' => $reservation->id], [
                'billing_code' => $reservation->billing?->billing_code ?? 'BIL-'.Str::upper(Str::random(8)),
                'amount' => $amount,
                'breakdown' => $breakdown,
                'status' => 'unpaid',
                'due_date' => now()->addDays(7)->toDateString(),
            ]);

            return $reservation;
        });

        return redirect('/reservation/confirm?reservation='.$reservation->id)
            ->with('reservationHoldId', $reservation->id);
    }

    public function cancel(Request $request, Reservation $reservation): RedirectResponse
    {
        abort_unless($reservation->user_id === $request->user()->id, 403);

        $cancelled = DB::transaction(function () use ($reservation) {
            Reservation::lockBooking();
            $reservation->refresh();
            if ($reservation->status === 'cancelled') {
                return false;
            }
            abort_unless(today()->diffInDays($reservation->check_in, false) >= 7, 422, 'キャンセル期限を過ぎています。');
            app(GoogleCalendarSyncService::class)->deleteReservationEvent($reservation);
            $reservation->update(['status' => 'cancelled', 'hold_expires_at' => null, 'hold_token' => null]);

            return true;
        });

        if (! $cancelled) {
            return back();
        }

        return back()->with('message', '予約をキャンセルしました。');
    }

    public function confirmation(Request $request, Reservation $reservation): JsonResponse
    {
        abort_unless($reservation->user_id === $request->user()->id
            && $reservation->status === 'pending'
            && $reservation->hold_expires_at
            && $reservation->hold_expires_at->isFuture()
            && $reservation->hold_token, 404);

        return response()->json([
            'form' => [
                'guests' => (string) $reservation->guests,
                'pets' => $reservation->has_pet,
                'petDetail' => $reservation->pet_breed ?? '',
                'petDetail2' => '',
                'supportPlan' => $reservation->support_fee ? 'yes' : 'no',
                'experiences' => $reservation->experiences ?? [],
                'message' => $reservation->note ?? '',
            ],
            'checkin' => $reservation->check_in->toDateString(),
            'checkout' => $reservation->check_out->toDateString(),
            'nights' => (int) $reservation->check_in->diffInDays($reservation->check_out),
            'reservationId' => $reservation->id,
            'holdToken' => $reservation->hold_token,
            'holdExpiresAt' => $reservation->hold_expires_at->toIso8601String(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function confirm(Request $request, Reservation $reservation): RedirectResponse
    {
        abort_unless($reservation->user_id === $request->user()->id, 403);
        $validated = $request->validate(['hold_token' => ['required', 'uuid']]);

        DB::transaction(function () use ($reservation, $validated) {
            Reservation::lockBooking();
            Availability::query()->lockForUpdate()->get();
            DayUseReservation::query()->lockForUpdate()->get();
            Reservation::query()->lockForUpdate()->get();
            $reservation->refresh();
            $availabilityByDate = Availability::query()
                ->whereDate('date', '>=', $reservation->check_in)
                ->whereDate('date', '<=', $reservation->check_out)
                ->get()
                ->keyBy(fn (Availability $availability) => $availability->date->toDateString());
            $cleaningDates = Reservation::cleaningDatesAfterCheckout($reservation->check_out);
            if ($reservation->status !== 'pending' || ! $reservation->hold_expires_at || $reservation->hold_expires_at->lte(now())
                || $reservation->hold_token !== $validated['hold_token']
                || ! $this->hasAvailableNights($reservation->check_in, $reservation->check_out, $availabilityByDate)
                || $this->hasConflictingReservation($reservation->check_in, $reservation->check_out, $reservation)
                || $this->hasConflictingCleaningDate($cleaningDates, $reservation)) {
                throw ValidationException::withMessages([
                    'reservation' => '保留期限が切れたか、予約できない日程です。日程選択からやり直してください。',
                ]);
            }
            $reservation->update(['status' => 'confirmed', 'hold_expires_at' => null, 'hold_token' => null]);
            foreach ($cleaningDates as $date) {
                Availability::markCleaning($date, $reservation->check_out->isMonday());
            }
            try {
                app(GoogleCalendarSyncService::class)->createReservationEvent($reservation);
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return $this->redirectToComplete($reservation, PricingSetting::current(), 0);
    }

    private function isExperienceAvailableOn(Experience $experience, Carbon $date): bool
    {
        if (! $experience->period_start || ! $experience->period_end) {
            return true;
        }

        $monthDay = $date->format('m-d');
        $periodStart = substr((string) $experience->period_start, -5);
        $periodEnd = substr((string) $experience->period_end, -5);

        return $periodStart <= $periodEnd
            ? $monthDay >= $periodStart && $monthDay <= $periodEnd
            : $monthDay >= $periodStart || $monthDay <= $periodEnd;
    }

    private function hasConflictingReservation(Carbon $checkin, Carbon $checkout, ?Reservation $allowedReservation = null): bool
    {
        $hasLodgingConflict = Reservation::query()
            ->blocking()
            ->when($allowedReservation, fn ($query) => $query->whereKeyNot($allowedReservation->id))
            ->whereDate('check_in', '<=', $checkout)
            ->whereDate('check_out', '>=', $checkin)
            ->exists();

        return $hasLodgingConflict
            || Reservation::hasCleaningHoldBetween($checkin, $checkout, $allowedReservation?->id)
            || DayUseReservation::query()
            ->where('status', 'confirmed')
            ->whereDate('use_date', '>=', $checkin)
            ->whereDate('use_date', '<=', $checkout)
            ->exists();
    }

    /**
     * @param  array<int, Carbon>  $dates
     */
    private function hasConflictingCleaningDate(array $dates, ?Reservation $allowedReservation): bool
    {
        foreach ($dates as $date) {
            $hasLodgingConflict = Reservation::query()
                ->blocking()
                ->when($allowedReservation, fn ($query) => $query->whereKeyNot($allowedReservation->id))
                ->whereDate('check_in', '<=', $date)
                ->whereDate('check_out', '>=', $date)
                ->exists();

            if ($hasLodgingConflict || DayUseReservation::query()
                ->where('status', 'confirmed')
                ->whereDate('use_date', $date)
                ->exists()) {
                return true;
            }
        }

        return false;
    }

    private function hasAvailableNights(Carbon $checkin, Carbon $checkout, $availabilityByDate): bool
    {
        for ($date = $checkin->copy(); $date->lte($checkout); $date->addDay()) {
            $availability = $availabilityByDate->get($date->toDateString());

            if ($availability) {
                if ($availability->status !== 'available') {
                    return false;
                }

                continue;
            }

            if ($date->lt(today()) || $date->month < 3 || $date->month > 12 || in_array($date->dayOfWeek, [2, 3, 4], true)) {
                return false;
            }
        }

        return true;
    }

    private function redirectToComplete(Reservation $reservation, PricingSetting $pricingSetting, int $fallbackAmount): RedirectResponse
    {
        $reservation->loadMissing('billing');
        $checkin = $reservation->check_in;
        $checkout = $reservation->check_out;
        $nights = (int) $checkin->diffInDays($checkout);

        return redirect('/reservation/complete')
            ->with('reservationCode', $reservation->reservation_code)
            ->with('reservationComplete', [
                'form' => [
                    'guests' => (string) $reservation->guests,
                    'pets' => $reservation->has_pet,
                    'petDetail' => $reservation->pet_breed ?? '',
                    'petDetail2' => '',
                    'supportPlan' => $reservation->support_fee ? 'yes' : 'no',
                    'experiences' => $reservation->experiences ?? [],
                    'message' => $reservation->note ?? '',
                ],
                'checkin' => $checkin->toDateString(),
                'checkout' => $checkout->toDateString(),
                'nights' => $nights,
                'dayType' => $this->dayTypeLabel($checkin, $pricingSetting),
                'grandTotal' => $reservation->billing?->amount ?? $fallbackAmount,
                'bookingRef' => $reservation->reservation_code,
            ]);
    }

    private function dayTypeLabel(Carbon $date, PricingSetting $pricingSetting): string
    {
        $monthDay = $date->format('m-d');

        foreach ($pricingSetting->period_rates ?? [] as $period) {
            $start = $period['start'] ?? '';
            $end = $period['end'] ?? '';
            $isInPeriod = $start <= $end
                ? $monthDay >= $start && $monthDay <= $end
                : $monthDay >= $start || $monthDay <= $end;

            if ($start && $end && $isInPeriod) {
                return $period['name'] ?? '特別料金期間';
            }
        }

        if ($date->isFriday() || $date->isWeekend() || Yasumi::create('Japan', $date->year, 'ja_JP')->isHoliday($date)) {
            return '休日（金〜日、祝日）';
        }

        return '平日（月〜木）';
    }
}
