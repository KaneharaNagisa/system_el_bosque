<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Availability;
use App\Models\DayUseReservation;
use App\Models\DayUseSetting;
use App\Models\Reservation;
use App\Models\User;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DayUseReservationController extends Controller
{
    public function index(): Response
    {
        $reservations = DayUseReservation::with('user')
            ->orderByDesc('use_date')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (DayUseReservation $reservation) => [
                'id' => $reservation->id,
                'reservationCode' => $reservation->reservation_code,
                'memberId' => $reservation->user_id,
                'memberLabel' => $reservation->user?->nickname,
                'guestName' => $reservation->guest_name,
                'guestPhone' => $reservation->guest_phone,
                'useDate' => $reservation->use_date->format('Y-m-d'),
                'plan' => $reservation->plan,
                'status' => $reservation->status,
                'paymentStatus' => $reservation->payment_status,
                'note' => $reservation->note,
            ]);

        $members = User::orderBy('nickname')->get()->map(fn (User $user) => [
            'id' => $user->id,
            'nickname' => $user->nickname,
            'email' => $user->email,
            'phone' => $user->phone,
        ]);

        $availabilities = Availability::query()
            ->orderBy('date')
            ->get()
            ->mapWithKeys(fn (Availability $availability) => [
                $availability->date->toDateString() => $availability->status,
            ]);
        $bookedDates = Reservation::query()
            ->blocking()
            ->get()
            ->flatMap(fn (Reservation $reservation) => collect(range(
                0,
                $reservation->check_in->diffInDays($reservation->check_out),
            ))->map(fn (int $offset) => $reservation->check_in->copy()->addDays($offset)->toDateString()))
            ->merge(
                DayUseReservation::query()
                    ->where('status', 'confirmed')
                    ->pluck('use_date')
                    ->map(fn ($date) => date('Y-m-d', strtotime((string) $date)))
            )
            ->merge(Reservation::activeCleaningHoldDates())
            ->unique()
            ->values();
        $dayUseSetting = DayUseSetting::current()->toFrontend();

        return Inertia::render('Admin/DayUseReservations', compact(
            'reservations',
            'members',
            'availabilities',
            'bookedDates',
            'dayUseSetting',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateReservation($request);

        $reservation = DB::transaction(function () use ($validated) {
            Reservation::lockBooking();
            $this->assertAvailable(
                $validated['use_date'],
                $validated['plan'],
                $validated['status'],
            );

            return DayUseReservation::create([
                'reservation_code' => 'DAY-'.strtoupper(Str::random(8)),
                ...$this->reservationValues($validated),
            ]);
        });

        try {
            app(GoogleCalendarSyncService::class)->createDayUseReservationEvent($reservation);
        } catch (Throwable $exception) {
            report($exception);
        }

        return back()->with('message', '時間貸し予約を登録しました');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $validated = $this->validateReservation($request);
        $reservation = DayUseReservation::findOrFail($id);

        if ($validated['use_date'] !== $reservation->use_date->toDateString()) {
            throw ValidationException::withMessages([
                'use_date' => '既存予約の利用日は変更できません。',
            ]);
        }

        $previousEventId = $reservation->google_calendar_event_id;

        DB::transaction(function () use ($validated, $reservation) {
            Reservation::lockBooking();
            $this->assertAvailable(
                $validated['use_date'],
                $validated['plan'],
                $validated['status'],
                $reservation->id,
            );

            $reservation->update($this->reservationValues($validated));
        });

        try {
            if ($reservation->status === 'cancelled') {
                app(GoogleCalendarSyncService::class)->deleteDayUseReservationEvent($reservation);
            } elseif ($reservation->status === 'confirmed') {
                if ($previousEventId) {
                    app(GoogleCalendarSyncService::class)->deleteDayUseReservationEvent($reservation);
                }

                app(GoogleCalendarSyncService::class)->createDayUseReservationEvent($reservation);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return back()->with('message', '時間貸し予約を更新しました');
    }

    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:confirmed,cancelled,noshow'],
        ], [
            'status.required' => 'ステータスを選択してください。',
            'status.in' => 'ステータスの選択内容が正しくありません。',
        ]);

        $reservation = DayUseReservation::findOrFail($id);
        DB::transaction(function () use ($validated, $reservation) {
            Reservation::lockBooking();
            if ($validated['status'] !== 'cancelled') {
                $this->assertAvailable(
                    $reservation->use_date->toDateString(),
                    $reservation->plan,
                    $validated['status'],
                    $reservation->id,
                );
            }
            $reservation->update(['status' => $validated['status']]);
        });

        try {
            if ($validated['status'] === 'cancelled') {
                app(GoogleCalendarSyncService::class)->deleteDayUseReservationEvent($reservation);
            } elseif ($validated['status'] === 'confirmed') {
                app(GoogleCalendarSyncService::class)->createDayUseReservationEvent($reservation);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return back()->with('message', '時間貸し予約のステータスを更新しました');
    }

    public function updatePaymentStatus(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'payment_status' => ['required', 'in:unpaid,paid,refunded'],
        ], [
            'payment_status.required' => '支払い状況を選択してください。',
            'payment_status.in' => '支払い状況の選択内容が正しくありません。',
        ]);

        DayUseReservation::findOrFail($id)->update([
            'payment_status' => $validated['payment_status'],
        ]);

        return back()->with('message', '時間貸し予約の支払い状況を更新しました');
    }

    public function destroy(int $id): RedirectResponse
    {
        $reservation = DayUseReservation::findOrFail($id);

        try {
            app(GoogleCalendarSyncService::class)->deleteDayUseReservationEvent($reservation);
        } catch (Throwable $exception) {
            report($exception);
        }

        $reservation->delete();

        return back()->with('message', '時間貸し予約を削除しました');
    }

    private function validateReservation(Request $request): array
    {
        return $request->validate([
            'member_db_id' => ['required', 'integer', 'exists:users,id'],
            'guest_name' => ['nullable', 'string', 'max:100'],
            'guest_phone' => ['nullable', 'string', 'max:50'],
            'use_date' => ['required', 'date_format:Y-m-d'],
            'plan' => ['required', 'in:morning,afternoon,full_day'],
            'status' => ['required', 'in:confirmed,cancelled,noshow'],
            'payment_status' => ['sometimes', 'in:unpaid,paid,refunded'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'member_db_id.required' => '会員を選択してください。',
            'member_db_id.integer' => '会員を正しく選択してください。',
            'member_db_id.exists' => '選択した会員が見つかりません。',
            'guest_name.string' => '利用者名を正しく入力してください。',
            'guest_name.max' => '利用者名は100文字以内で入力してください。',
            'guest_phone.string' => '電話番号を正しく入力してください。',
            'guest_phone.max' => '電話番号は50文字以内で入力してください。',
            'use_date.required' => '利用日を選択してください。',
            'use_date.date_format' => '利用日を正しく選択してください。',
            'plan.required' => 'プランを選択してください。',
            'plan.in' => 'プランを正しく選択してください。',
            'status.required' => 'ステータスを選択してください。',
            'status.in' => 'ステータスを正しく選択してください。',
            'payment_status.in' => '支払い状況を正しく選択してください。',
            'note.string' => '備考を正しく入力してください。',
            'note.max' => '備考は1000文字以内で入力してください。',
        ]);
    }

    private function reservationValues(array $validated): array
    {
        $member = isset($validated['member_db_id'])
            ? User::find($validated['member_db_id'])
            : null;

        return [
            'user_id' => $member?->id,
            'guest_name' => $member?->nickname ?? $member?->email ?? $validated['guest_name'] ?? null,
            'guest_phone' => $validated['guest_phone'] ?? $member?->phone,
            'use_date' => $validated['use_date'],
            'plan' => $validated['plan'],
            'status' => $validated['status'],
            ...array_key_exists('payment_status', $validated)
                ? ['payment_status' => $validated['payment_status']]
                : [],
            'note' => $validated['note'] ?? null,
        ];
    }

    private function assertAvailable(
        string $useDate,
        string $plan,
        string $status,
        ?int $exceptId = null,
    ): void {
        if ($status === 'cancelled') {
            return;
        }

        $month = (int) substr($useDate, 5, 2);
        $setting = DayUseSetting::current();
        $availability = Availability::query()
            ->whereDate('date', $useDate)
            ->first();

        if ($availability && $availability->status !== 'available') {
            throw ValidationException::withMessages([
                'use_date' => '予約枠管理で選択された利用日は予約不可です。',
            ]);
        }

        if (! $availability && $setting->isWinterMonth($month)) {
            throw ValidationException::withMessages([
                'use_date' => "{$setting->winter_start_month}月〜{$setting->winter_end_month}月は冬季休業のため登録できません。",
            ]);
        }

        $hasLodgingReservation = Reservation::query()
            ->blocking()
            ->whereDate('check_in', '<=', $useDate)
            ->whereDate('check_out', '>=', $useDate)
            ->exists();

        if ($hasLodgingReservation || Reservation::hasCleaningHoldBetween(
            Carbon::parse($useDate),
            Carbon::parse($useDate),
        )) {
            throw ValidationException::withMessages([
                'use_date' => '宿泊予約が入っているため、時間貸しを登録できません。',
            ]);
        }

        $hasDayUseConflict = DayUseReservation::query()
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->whereDate('use_date', $useDate)
            ->where('status', 'confirmed')
            ->exists();

        if ($hasDayUseConflict) {
            throw ValidationException::withMessages([
                'plan' => '同日は1件までのため、既存の時間貸し予約と重複しています。',
            ]);
        }
    }
}
