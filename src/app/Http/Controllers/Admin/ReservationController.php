<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Availability;
use App\Models\Billing;
use App\Models\DayUseReservation;
use App\Models\Experience;
use App\Models\PriceAdjustment;
use App\Models\PricingSetting;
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

class ReservationController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'stay_from' => ['nullable', 'date_format:Y-m-d'],
            'stay_to' => ['nullable', 'date_format:Y-m-d'],
            'payment' => ['nullable', 'in:paid,unpaid,refunded'],
        ], [
            'stay_from.date_format' => '宿泊開始日はY-m-d形式で入力してください。',
            'stay_to.date_format' => '宿泊終了日はY-m-d形式で入力してください。',
            'payment.in' => '支払い状況の選択内容が正しくありません。',
        ]);

        $pricingSetting = PricingSetting::current();
        $reservations = Reservation::with(['user', 'billing'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($r) {
                $breakdown = $r->billing?->breakdown ?? [];

                return [
                    'id' => 'RSV-'.str_pad($r->id, 3, '0', STR_PAD_LEFT),
                    'dbId' => $r->id,
                    'memberId' => 'MBR-'.str_pad($r->user_id, 3, '0', STR_PAD_LEFT),
                    'memberName' => $r->user->nickname ?? '−',
                    'memberEmail' => $r->user->email ?? '−',
                    'memberPhone' => $r->user->phone ?? '−',
                    'checkIn' => $r->check_in->format('Y-m-d'),
                    'checkOut' => $r->check_out->format('Y-m-d'),
                    'nights' => $r->check_in->diffInDays($r->check_out),
                    'guests' => $r->guests,
                    'hasPet' => $r->has_pet,
                    'petBreed' => $r->pet_breed,
                    'supportFee' => $r->support_fee,
                    'experiences' => $r->experiences ?? [],
                    'breakdown' => $breakdown,
                    'status' => $r->status,
                    'payment' => $r->billing?->status ?? 'unpaid',
                    'totalAmount' => $r->billing?->amount ?? 0,
                    'note' => $r->note,
                    'createdAt' => $r->created_at->format('Y-m-d'),
                ];
            });

        $priceAdjustmentRules = PriceAdjustment::orderBy('created_at')
            ->get()
            ->map(fn ($r) => [
                'id' => 'ADJ-'.str_pad($r->id, 3, '0', STR_PAD_LEFT),
                'dbId' => $r->id,
                'name' => $r->name,
                'discountPercent' => $r->discount_percent,
                'hasPeriod' => $r->has_period,
                'periodStart' => $r->period_start?->format('Y-m-d') ?? '',
                'periodEnd' => $r->period_end?->format('Y-m-d') ?? '',
                'hasGuestRange' => $r->has_guest_range,
                'guestMin' => $r->guest_min,
                'guestMax' => $r->guest_max,
                'noExperienceOptions' => $r->no_experience_options,
                'noSupportPlan' => $r->no_support_plan,
                'status' => $r->status,
            ]);

        $members = User::orderBy('nickname')
            ->get()
            ->map(fn ($u) => [
                'id' => 'MBR-'.str_pad($u->id, 3, '0', STR_PAD_LEFT),
                'dbId' => $u->id,
                'nickname' => $u->nickname ?? '',
                'email' => $u->email,
                'phone' => $u->phone ?? '',
                'joinedAt' => $u->created_at->format('Y-m-d'),
                'totalStays' => $u->reservations()->count(),
            ]);

        $availabilities = Availability::orderBy('date')
            ->get()
            ->mapWithKeys(fn ($a) => [
                $a->date->format('Y-m-d') => $a->status,
            ]);

        $bookedDates = Reservation::blocking()
            ->get()
            ->flatMap(
                fn ($r) => collect(range(0, $r->check_in->diffInDays($r->check_out)))
                    ->map(fn ($i) => $r->check_in->copy()->addDays($i)->format('Y-m-d'))
            )
            ->unique()
            ->values()
            ->merge(
                DayUseReservation::query()
                    ->where('status', 'confirmed')
                    ->get()
                    ->map(fn (DayUseReservation $reservation) => $reservation->use_date->toDateString())
            )
            ->merge(Reservation::activeCleaningHoldDates())
            ->unique()
            ->values()
            ->all();

        $experiences = Experience::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($e) => [
                'label' => $e->name,
                'seasonTag' => $e->season_tag ?? '通年',
                'periodStart' => $e->period_start,
                'periodEnd' => $e->period_end,
                'price' => $e->price,
                'priceNote' => $e->price_note,
                'pricingType' => $e->pricing_type ?? 'per_group',
                'period' => $e->period,
            ]);

        $pricingSetting = $pricingSetting->toFrontend();

        return Inertia::render('Admin/Reservations', [
            'reservations' => $reservations,
            'priceAdjustmentRules' => $priceAdjustmentRules,
            'members' => $members,
            'availabilities' => $availabilities,
            'bookedDates' => $bookedDates,
            'experiences' => $experiences,
            'pricingSetting' => $pricingSetting,
            'filters' => [
                'stayFrom' => $filters['stay_from'] ?? '',
                'stayTo' => $filters['stay_to'] ?? '',
                'payment' => $filters['payment'] ?? '',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'member_db_id' => ['required', 'integer', 'exists:users,id'],
            'check_in' => ['required', 'date'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'guests' => ['required', 'integer', 'min:1', 'max:10'],
            'has_pet' => ['required', 'in:none,small1,small2,large1,large2'],
            'pet_breed' => ['nullable', 'string', 'max:100'],
            'support_fee' => ['required', 'boolean'],
            'experiences' => ['nullable', 'array'],
            'status' => ['required', 'in:confirmed,cancelled,noshow'],
            'payment' => ['required', 'in:paid,unpaid,refunded'],
            'note' => ['nullable', 'string', 'max:1000'],
            'adjustment' => ['nullable', 'integer'],
            'adjustment_note' => ['nullable', 'string', 'max:255'],
            'adjustment_rule_id' => ['nullable', 'string', 'max:20'],
            'pet_fee' => ['required', 'integer'],
            'support_fee_amount' => ['required', 'integer'],
            'transfer_surcharge' => ['required', 'integer'],
            'experiences_total' => ['required', 'integer'],
            'deposit' => ['required', 'integer'],
        ], [
            'member_db_id.required' => '会員を選択してください。',
            'member_db_id.integer' => '会員IDは整数で入力してください。',
            'member_db_id.exists' => '指定された会員は存在しません。',
            'check_in.required' => 'チェックイン日を入力してください。',
            'check_in.date' => 'チェックイン日は有効な日付を入力してください。',
            'check_out.required' => 'チェックアウト日を入力してください。',
            'check_out.date' => 'チェックアウト日は有効な日付を入力してください。',
            'check_out.after' => 'チェックアウト日はチェックイン日より後の日付を入力してください。',
            'guests.required' => 'ゲスト数を入力してください。',
            'guests.integer' => 'ゲスト数は整数で入力してください。',
            'guests.min' => 'ゲスト数は1人以上を入力してください。',
            'guests.max' => 'ゲスト数は10人以下で入力してください。',
            'has_pet.required' => 'ペット情報を選択してください。',
            'has_pet.in' => 'ペット情報の選択内容が正しくありません。',
            'pet_breed.string' => 'ペット種は文字で入力してください。',
            'pet_breed.max' => 'ペット種は100文字以内で入力してください。',
            'support_fee.required' => 'サポート料金を選択してください。',
            'support_fee.boolean' => 'サポート料金の値が正しくありません。',
            'experiences.array' => '体験オプションは配列で入力してください。',
            'status.required' => 'ステータスを選択してください。',
            'status.in' => 'ステータスの選択内容が正しくありません。',
            'payment.required' => '支払い状況を選択してください。',
            'payment.in' => '支払い状況の選択内容が正しくありません。',
            'note.string' => '備考は文字で入力してください。',
            'note.max' => '備考は1000文字以内で入力してください。',
            'adjustment.integer' => '調整額は整数で入力してください。',
            'adjustment_note.string' => '調整備考は文字で入力してください。',
            'adjustment_note.max' => '調整備考は255文字以内で入力してください。',
            'adjustment_rule_id.string' => '調整ルールIDは文字で入力してください。',
            'adjustment_rule_id.max' => '調整ルールIDは20文字以内で入力してください。',
            'pet_fee.required' => 'ペット料金を入力してください。',
            'pet_fee.integer' => 'ペット料金は整数で入力してください。',
            'support_fee_amount.required' => 'サポート料金を入力してください。',
            'support_fee_amount.integer' => 'サポート料金は整数で入力してください。',
            'transfer_surcharge.required' => '送迎料金を入力してください。',
            'transfer_surcharge.integer' => '送迎料金は整数で入力してください。',
            'experiences_total.required' => '体験オプション合計を入力してください。',
            'experiences_total.integer' => '体験オプション合計は整数で入力してください。',
            'deposit.required' => 'デポジット金額を入力してください。',
            'deposit.integer' => 'デポジット金額は整数で入力してください。',
        ]);

        $reservation = DB::transaction(function () use ($request) {
            Reservation::lockBooking();
            Availability::query()->lockForUpdate()->get();
            DayUseReservation::query()->lockForUpdate()->get();
            Reservation::query()->lockForUpdate()->get();

            $hasOverlap = Reservation::query()
                ->blocking()
                ->whereDate('check_in', '<=', $request->check_out)
                ->whereDate('check_out', '>=', $request->check_in)
                ->exists();

            if ($hasOverlap || Reservation::hasCleaningHoldBetween(
                Carbon::parse($request->check_in),
                Carbon::parse($request->check_out),
            )) {
                throw ValidationException::withMessages([
                    'check_in' => '選択された日程は現在予約できません。空き状況を再確認してください。',
                ]);
            }

            $hasCleaningDate = Availability::query()
                ->where('status', 'cleaning')
                ->whereDate('date', '>=', $request->check_in)
                ->whereDate('date', '<=', $request->check_out)
                ->exists();

            if ($hasCleaningDate) {
                throw ValidationException::withMessages([
                    'check_in' => '選択された日程に清掃準備中の日が含まれているため予約できません。',
                ]);
            }

            $hasDayUseOverlap = DayUseReservation::query()
                ->where('status', 'confirmed')
                ->whereDate('use_date', '>=', $request->check_in)
                ->whereDate('use_date', '<=', $request->check_out)
                ->exists();

            if ($hasDayUseOverlap) {
                throw ValidationException::withMessages([
                    'check_in' => '選択された日程に時間貸し予約が入っているため予約できません。',
                ]);
            }

            $checkout = Carbon::parse($request->check_out);
            $cleaningDate = $this->cleaningDate($checkout);
            if ($request->status === 'confirmed' && $this->hasCleaningDateConflict($cleaningDate)) {
                throw ValidationException::withMessages([
                    'check_out' => '清掃予定日に別の予約が入っているため、予約できません。',
                ]);
            }

            $reservation = Reservation::create([
                'reservation_code' => 'RSV-'.strtoupper(Str::random(8)),
                'user_id' => $request->member_db_id,
                'check_in' => $request->check_in,
                'check_out' => $request->check_out,
                'guests' => $request->guests,
                'has_pet' => $request->has_pet,
                'pet_breed' => $request->pet_breed,
                'support_fee' => $request->support_fee,
                'experiences' => $request->experiences ?? [],
                'status' => $request->status,
                'note' => $request->note,
            ]);

            if ($request->status === 'confirmed') {
                Availability::markCleaning($cleaningDate, $checkout->isMonday() || $checkout->isTuesday() || $checkout->isWednesday());
            }

            return $reservation;
        });

        $pricingSetting = PricingSetting::current();
        $breakdown = $pricingSetting->priceBreakdown($reservation, [
            'petFee' => $request->pet_fee,
            'supportFee' => $request->support_fee_amount,
            'transferSurcharge' => $request->transfer_surcharge,
            'experiencesTotal' => $request->experiences_total,
            'deposit' => $request->deposit,
        ]);
        if ($request->adjustment) {
            $breakdown['adjustment'] = $request->adjustment;
            $breakdown['adjustmentNote'] = $request->adjustment_note ?? null;
            $breakdown['adjustmentRuleId'] = $request->adjustment_rule_id ?? null;
        }

        $billing = Billing::create([
            'billing_code' => 'BIL-'.strtoupper(Str::random(8)),
            'reservation_id' => $reservation->id,
            'amount' => max(0, $pricingSetting->totalForBreakdown($breakdown)),
            'breakdown' => $breakdown,
            'status' => $request->payment,
            'due_date' => $request->check_in,
        ]);

        if ($request->payment === 'paid') {
            $billing->applyPaymentStatus('paid');
        }

        DB::transaction(function () use ($reservation) {
            Reservation::lockBooking();
            $reservation->refresh();
            try {
                app(GoogleCalendarSyncService::class)->createReservationEvent($reservation);
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return back()->with('message', '予約を登録しました');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'status' => ['required', 'in:pending,confirmed,cancelled,noshow'],
        ], [
            'status.required' => 'ステータスを選択してください。',
            'status.in' => 'ステータスの選択内容が正しくありません。',
        ]);

        $reservation = Reservation::findOrFail($id);

        DB::transaction(function () use ($request, $reservation) {
            Reservation::lockBooking();
            $reservation->refresh();
            if (in_array($request->status, ['pending', 'confirmed'], true)) {
                $hasOverlap = Reservation::query()
                    ->blocking()
                    ->whereKeyNot($reservation->id)
                    ->whereDate('check_in', '<=', $reservation->check_out)
                    ->whereDate('check_out', '>=', $reservation->check_in)
                    ->exists();
                $hasDayUseOverlap = DayUseReservation::query()
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->whereDate('use_date', '>=', $reservation->check_in)
                    ->whereDate('use_date', '<=', $reservation->check_out)
                    ->exists();
                if ($hasOverlap || $hasDayUseOverlap || Reservation::hasCleaningHoldBetween(
                    $reservation->check_in,
                    $reservation->check_out,
                    $reservation->id,
                )) {
                    throw ValidationException::withMessages([
                        'status' => '選択した日程に予約が入っているため、宿泊予約を有効にできません。',
                    ]);
                }
                $cleaningDate = $this->cleaningDate($reservation->check_out);
                if ($this->hasCleaningDateConflict($cleaningDate, $reservation->id)) {
                    throw ValidationException::withMessages([
                        'status' => '清掃予定日に別の予約が入っているため、宿泊予約を有効にできません。',
                    ]);
                }
                Availability::markCleaning(
                    $cleaningDate,
                    $reservation->check_out->isMonday() || $reservation->check_out->isTuesday() || $reservation->check_out->isWednesday(),
                );
            }
            $reservation->update(['status' => $request->status, 'hold_expires_at' => null, 'hold_token' => null]);
            if (in_array($request->status, ['cancelled', 'pending'], true)) {
                app(GoogleCalendarSyncService::class)->deleteReservationEvent($reservation);
            } else {
                try {
                    app(GoogleCalendarSyncService::class)->createReservationEvent($reservation);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        });

        return back()->with('message', '予約を更新しました');
    }

    private function cleaningDate(Carbon $checkout): Carbon
    {
        return $checkout->copy()->addDays(
            in_array($checkout->dayOfWeek, [Carbon::MONDAY, Carbon::TUESDAY, Carbon::WEDNESDAY], true)
                ? Carbon::THURSDAY - $checkout->dayOfWeek
                : 1,
        );
    }

    private function hasCleaningDateConflict(Carbon $date, ?int $exceptId = null): bool
    {
        return Reservation::query()
            ->blocking()
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->whereDate('check_in', '<=', $date)
            ->whereDate('check_out', '>=', $date)
            ->exists()
            || DayUseReservation::query()
                ->where('status', 'confirmed')
                ->whereDate('use_date', $date)
                ->exists();
    }

    public function updatePayment(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'payment' => ['required', 'in:paid,unpaid,refunded'],
        ]);

        $reservation = Reservation::with('billing')->findOrFail($id);
        if (! $reservation->billing) {
            return back()->with('error', '請求データが存在しません');
        }

        $reservation->billing->applyPaymentStatus($request->payment);

        return back()->with('message', '支払状況を更新しました');
    }

    public function updateExperiences(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'experiences' => ['nullable', 'array'],
        ]);

        Reservation::findOrFail($id)->update([
            'experiences' => $request->experiences ?? [],
        ]);

        return back()->with('message', '体験オプションを更新しました');
    }

    public function updateSupport(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'support_fee' => ['required', 'boolean'],
        ]);

        Reservation::findOrFail($id)->update([
            'support_fee' => $request->support_fee,
        ]);

        return back()->with('message', '滞在サポートを更新しました');
    }

    public function updateAdjustment(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'adjustment' => ['required', 'integer'],
            'adjustment_note' => ['nullable', 'string', 'max:255'],
            'adjustment_rule_id' => ['nullable', 'string', 'max:20'],
        ]);

        $reservation = Reservation::with('billing')->findOrFail($id);
        $billing = $reservation->billing;
        if (! $billing) {
            return back()->with('error', '請求データが存在しません');
        }

        $breakdown = $billing->breakdown ?? [];
        $prevAdj = $breakdown['adjustment'] ?? 0;
        $newAdj = (int) $request->adjustment;

        $breakdown['adjustment'] = $newAdj !== 0 ? $newAdj : null;
        $breakdown['adjustmentNote'] = ($newAdj !== 0 && $request->adjustment_note) ? $request->adjustment_note : null;
        $breakdown['adjustmentRuleId'] = ($newAdj !== 0 && $request->adjustment_rule_id) ? $request->adjustment_rule_id : null;

        $billing->update([
            'breakdown' => $breakdown,
            'amount' => max(0, $billing->amount - $prevAdj + $newAdj),
        ]);

        return back()->with('message', '料金調整を保存しました');
    }
}
