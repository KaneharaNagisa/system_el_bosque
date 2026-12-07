<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DayUseReservation;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DayUseReservationController extends Controller
{
    public function index(): Response
    {
        $reservations = DayUseReservation::with('user')
            ->orderByDesc('use_date')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn(DayUseReservation $reservation) => [
                'id' => $reservation->id,
                'reservationCode' => $reservation->reservation_code,
                'memberId' => $reservation->user_id,
                'memberLabel' => $reservation->user?->nickname,
                'guestName' => $reservation->guest_name,
                'guestPhone' => $reservation->guest_phone,
                'useDate' => $reservation->use_date->format('Y-m-d'),
                'plan' => $reservation->plan,
                'status' => $reservation->status,
                'note' => $reservation->note,
            ]);

        $members = User::orderBy('nickname')->get()->map(fn(User $user) => [
            'id' => $user->id,
            'nickname' => $user->nickname,
            'phone' => $user->phone,
        ]);

        return Inertia::render('Admin/DayUseReservations', compact('reservations', 'members'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateReservation($request);

        DB::transaction(function () use ($validated) {
            $this->assertAvailable(
                $validated['use_date'],
                $validated['plan'],
                $validated['status'],
            );

            DayUseReservation::create([
                'reservation_code' => 'DAY-' . strtoupper(Str::random(8)),
                ...$this->reservationValues($validated),
            ]);
        });

        return back()->with('message', '時間貸し予約を登録しました');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $validated = $this->validateReservation($request);
        $reservation = DayUseReservation::findOrFail($id);

        DB::transaction(function () use ($validated, $reservation) {
            $this->assertAvailable(
                $validated['use_date'],
                $validated['plan'],
                $validated['status'],
                $reservation->id,
            );

            $reservation->update($this->reservationValues($validated));
        });

        return back()->with('message', '時間貸し予約を更新しました');
    }

    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,completed,cancelled,noshow'],
        ]);

        $reservation = DayUseReservation::findOrFail($id);
        if ($validated['status'] !== 'cancelled') {
            $this->assertAvailable(
                $reservation->use_date->toDateString(),
                $reservation->plan,
                $validated['status'],
                $reservation->id,
            );
        }

        $reservation->update(['status' => $validated['status']]);

        return back()->with('message', '時間貸し予約のステータスを更新しました');
    }

    private function validateReservation(Request $request): array
    {
        return $request->validate([
            'member_db_id' => ['nullable', 'integer', 'exists:users,id'],
            'guest_name' => ['nullable', 'string', 'max:100', 'required_without:member_db_id'],
            'guest_phone' => ['nullable', 'string', 'max:50'],
            'use_date' => ['required', 'date_format:Y-m-d'],
            'plan' => ['required', 'in:morning,afternoon,full_day'],
            'status' => ['required', 'in:pending,confirmed,completed,cancelled,noshow'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function reservationValues(array $validated): array
    {
        $member = isset($validated['member_db_id'])
            ? User::find($validated['member_db_id'])
            : null;

        return [
            'user_id' => $member?->id,
            'guest_name' => $member?->nickname ?? $validated['guest_name'],
            'guest_phone' => $validated['guest_phone'] ?? $member?->phone,
            'use_date' => $validated['use_date'],
            'plan' => $validated['plan'],
            'status' => $validated['status'],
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
        if ($month <= 3 || $month === 12) {
            throw ValidationException::withMessages([
                'use_date' => '12月〜3月は冬季休業のため登録できません。',
            ]);
        }

        $hasLodgingReservation = Reservation::query()
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereDate('check_in', '<=', $useDate)
            ->whereDate('check_out', '>', $useDate)
            ->exists();

        if ($hasLodgingReservation) {
            throw ValidationException::withMessages([
                'use_date' => '宿泊予約が入っているため、時間貸しを登録できません。',
            ]);
        }

        $hasDayUseConflict = DayUseReservation::query()
            ->when($exceptId, fn($query) => $query->whereKeyNot($exceptId))
            ->whereDate('use_date', $useDate)
            ->whereIn('status', ['pending', 'confirmed'])
            ->where(function ($query) use ($plan) {
                $query->where('plan', 'full_day');
                if ($plan === 'full_day') {
                    $query->orWhereIn('plan', ['morning', 'afternoon']);
                } else {
                    $query->orWhere('plan', $plan);
                }
            })
            ->exists();

        if ($hasDayUseConflict) {
            throw ValidationException::withMessages([
                'plan' => '選択した時間帯は既存の時間貸し予約と重複しています。',
            ]);
        }
    }
}
