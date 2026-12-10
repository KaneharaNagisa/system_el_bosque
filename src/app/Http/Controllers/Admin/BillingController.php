<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\DayUseSetting;
use App\Models\PriceAdjustment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(): Response
    {
        $billings = Billing::with(['reservation.user', 'user'])
            ->when(
                ! config('app.dayuse_enabled'),
                fn ($query) => $query->where('billing_type', 'lodging'),
            )
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($b) {
                $member = $b->user ?? $b->reservation?->user;
                $isTicketPurchase = $b->billing_type === 'day_use_ticket';

                return [
                    'id'            => 'BIL-' . str_pad($b->id, 3, '0', STR_PAD_LEFT),
                    'dbId'          => $b->id,
                    'billingType'   => $b->billing_type,
                    'reservationId' => $b->reservation_id ? 'RSV-' . str_pad($b->reservation_id, 3, '0', STR_PAD_LEFT) : '時間貸し回数券',
                    'reservationStatus' => $b->reservation?->status ?? 'day_use_ticket',
                    'memberId'      => $member?->id,
                    'memberName'    => $isTicketPurchase
                        ? ($member?->nickname ?? '−')
                        : $this->fullName($member),
                    'memberEmail'   => $member?->email ?? '−',
                    'memberPhone'   => $member?->phone ?? '−',
                    'checkIn'       => $isTicketPurchase
                        ? $b->purchase_date?->format('Y-m-d')
                        : $b->reservation->check_in->format('Y-m-d'),
                    'checkOut'      => $isTicketPurchase ? '' : $b->reservation->check_out->format('Y-m-d'),
                    'nights'        => $isTicketPurchase ? 0 : $b->reservation->check_in->diffInDays($b->reservation->check_out),
                    'guests'        => $b->reservation?->guests ?? 0,
                    'hasPet'        => $b->reservation?->has_pet ?? 'none',
                    'petBreed'      => $b->reservation?->pet_breed,
                    'supportFee'    => $b->reservation?->support_fee ?? false,
                    'experiences'   => $b->reservation?->experiences ?? [],
                    'ticketCount'   => $b->ticket_count,
                    'purchaseDate'  => $b->purchase_date?->format('Y-m-d'),
                    'breakdown'     => $b->breakdown ?? [],
                    'amount'        => $b->amount,
                    'status'        => $b->status,
                    'paidAt'        => $b->paid_at?->format('Y-m-d'),
                    'dueDate'       => $isTicketPurchase ? '' : $b->due_date->format('Y-m-d'),
                    'note'          => $b->note,
                    'createdAt'     => $b->created_at->format('Y-m-d'),
                ];
            });

        $members = User::orderBy('nickname')->get()->map(fn (User $user) => [
            'id' => $user->id,
            'nickname' => $user->nickname,
            'email' => $user->email,
            'phone' => $user->phone,
        ]);
        $dayUseTicketUnitPrice = DayUseSetting::current()->ticket_unit_price;

        $priceAdjustmentRules = PriceAdjustment::where('status', 'active')
            ->orderBy('created_at')
            ->get()
            ->map(fn($r) => [
                'id'                  => 'ADJ-' . str_pad($r->id, 3, '0', STR_PAD_LEFT),
                'dbId'                => $r->id,
                'name'                => $r->name,
                'discountPercent'     => $r->discount_percent,
                'hasPeriod'           => $r->has_period,
                'periodStart'         => $r->period_start?->format('Y-m-d') ?? '',
                'periodEnd'           => $r->period_end?->format('Y-m-d') ?? '',
                'hasGuestRange'       => $r->has_guest_range,
                'guestMin'            => $r->guest_min,
                'guestMax'            => $r->guest_max,
                'noExperienceOptions' => $r->no_experience_options,
                'noSupportPlan'       => $r->no_support_plan,
                'status'              => $r->status,
            ]);

        return Inertia::render('Admin/Billing', compact(
            'billings',
            'priceAdjustmentRules',
            'members',
            'dayUseTicketUnitPrice',
        ));
    }

    public function storeDayUseTicket(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'member_db_id' => ['required', 'integer', 'exists:users,id'],
            'paid_at' => ['required', 'date'],
            'ticket_count' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'member_db_id.required' => '会員を選択してください。',
            'member_db_id.integer' => '会員IDは整数で入力してください。',
            'member_db_id.exists' => '指定された会員は存在しません。',
            'paid_at.required' => '支払い日を入力してください。',
            'paid_at.date' => '支払い日は有効な日付を入力してください。',
            'ticket_count.required' => '回数券枚数を入力してください。',
            'ticket_count.integer' => '回数券枚数は整数で入力してください。',
            'ticket_count.min' => '回数券枚数は1枚以上で入力してください。',
            'amount.required' => '金額を入力してください。',
            'amount.integer' => '金額は整数で入力してください。',
            'amount.min' => '金額は0以上で入力してください。',
            'note.string' => '備考は文字で入力してください。',
            'note.max' => '備考は1000文字以内で入力してください。',
        ]);

        Billing::create([
            'billing_code' => 'BIL-'.Str::upper(Str::random(8)),
            'billing_type' => 'day_use_ticket',
            'user_id' => $validated['member_db_id'],
            'reservation_id' => null,
            'amount' => $validated['amount'],
            'ticket_count' => $validated['ticket_count'],
            'purchase_date' => $validated['paid_at'],
            'breakdown' => [],
            'status' => 'paid',
            'due_date' => $validated['paid_at'],
            'paid_at' => $validated['paid_at'],
            'note' => $validated['note'] ?? null,
        ]);

        return back()->with('message', '時間貸し回数券の購入情報を登録しました');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'status' => ['required', 'in:paid,unpaid,refunded,partial'],
        ], [
            'status.required' => 'ステータスを選択してください。',
            'status.in' => 'ステータスの選択内容が正しくありません。',
        ]);

        $billing = Billing::findOrFail($id);
        $billing->applyPaymentStatus($request->status);

        return back()->with('message', '請求情報を更新しました');
    }

    public function updateAdjustment(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'adjustment'         => ['required', 'integer'],
            'adjustment_note'    => ['nullable', 'string', 'max:255'],
            'adjustment_rule_id' => ['nullable', 'string', 'max:20'],
        ], [
            'adjustment.required' => '調整額を入力してください。',
            'adjustment.integer' => '調整額は整数で入力してください。',
            'adjustment_note.string' => '調整備考は文字で入力してください。',
            'adjustment_note.max' => '調整備考は255文字以内で入力してください。',
            'adjustment_rule_id.string' => '調整ルールIDは文字で入力してください。',
            'adjustment_rule_id.max' => '調整ルールIDは20文字以内で入力してください。',
        ]);

        $billing = Billing::findOrFail($id);
        if ($billing->billing_type !== 'lodging') {
            throw ValidationException::withMessages([
                'adjustment' => '時間貸し回数券の購入情報には料金調整を設定できません。',
            ]);
        }

        $breakdown = $billing->breakdown ?? [];
        $previousAdjustment = (int) ($breakdown['adjustment'] ?? 0);
        $newAdj = (int) $request->adjustment;

        $breakdown['adjustment']       = $newAdj !== 0 ? $newAdj : null;
        $breakdown['adjustmentNote']   = ($newAdj !== 0 && $request->adjustment_note) ? $request->adjustment_note : null;
        $breakdown['adjustmentRuleId'] = ($newAdj !== 0 && $request->adjustment_rule_id) ? $request->adjustment_rule_id : null;

        $billing->update([
            'breakdown' => $breakdown,
            'amount'    => max(0, $billing->amount - $previousAdjustment + $newAdj),
        ]);

        return back()->with('message', '料金調整を保存しました');
    }

    private function fullName($user): string
    {
        if (!$user) return '−';
        $last  = $user->last_name ?? $user->name ?? '';
        $first = $user->first_name ?? '';
        return trim("$last $first") ?: '−';
    }
}
